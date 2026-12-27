<?php

namespace App\Services;

use App\Enums\RewardActivityType;
use App\Enums\SuggestionStatus;
use App\Enums\SuggestionType;
use App\Models\Bus;
use App\Models\Operator;
use App\Models\RouteNode;
use App\Models\Station;
use App\Models\Suggestion;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\User;
use App\Repositories\Interfaces\SuggestionRepositoryInterface;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\UnauthorizedException;
use Illuminate\Validation\ValidationException;

class SuggestionService
{
    public function __construct(
        protected SuggestionRepositoryInterface $suggestionRepository,
        protected RewardService $rewardService,
        protected TrustService $trustService
    ) {}

    /**
     * The only proposed_data keys kept per request type (the app form's fields).
     * Anything else a client sends (is_active, parent_id, nodes, …) is dropped.
     */
    public const ALLOWED_KEYS = [
        'Bus' => ['bus_name', 'bus_number', 'bus_color', 'bus_category', 'operator_type'],
        'Station' => ['state_id', 'district_id', 'city_id', 'name', 'local_name', 'type'],
        'Route' => ['origin_id', 'destination_id', 'path_signature', 'distance'],
        'Trip' => ['bus_id', 'route_id', 'departure_time', 'arrival_time', 'days_of_week'],
        'Stop' => ['route_id', 'before_node_id', 'station_id', 'distance_from_origin'],
    ];

    protected const INT_KEYS = ['state_id', 'district_id', 'city_id', 'origin_id', 'destination_id', 'bus_id', 'route_id', 'before_node_id', 'station_id'];

    /** Suggestions in these states block an identical new one (a rejected one does not). */
    protected const OPEN_STATUSES = ['Pending', 'Approved'];

    /**
     * Save a user's suggestion of a NEW entry as Pending. Input comes from StoreSuggestionRequest.
     * The type is always new_entry and no existing record can be targeted.
     */
    public function submitSuggestion(array $data): Suggestion
    {
        $user = User::find($data['user_id'] ?? null);
        if (! $user) {
            throw new UnauthorizedException('Unauthorized');
        }

        $requestType = $data['suggestable_type'];
        $proposed = $this->cleanProposedData($requestType, $data['proposed_data'] ?? []);

        $modelType = $requestType === 'Stop' ? 'RouteNode' : $requestType;
        $modelClass = $this->getModelClass($modelType);
        if (! $modelClass) {
            throw ValidationException::withMessages(['suggestable_type' => ['Unknown suggestion type.']]);
        }

        $proposedFor = match ($requestType) {
            'Stop' => 'Route Stop',
            'Station' => 'Stop',
            default => $requestType,
        };

        $duplicate = Suggestion::query()->where('proposed_for', $proposedFor)->whereIn('status', self::OPEN_STATUSES);

        switch ($requestType) {
            case 'Bus':
                $busService = app(BusService::class);
                $proposed['bus_number_code'] = $busService->normalizeBusNumber($proposed['bus_number']);
                $proposed['bus_number'] = $busService->formatBusNumber($proposed['bus_number']);
                $proposed['operator_id'] = Operator::where('type', $proposed['operator_type'])->where('is_active', true)->value('id');

                $duplicate->where('proposed_data->bus_number_code', $proposed['bus_number_code']);
                break;

            case 'Station':
                $proposed['name'] = ucwords(strtolower($proposed['name']));

                $duplicate->where('proposed_data->city_id', $proposed['city_id'])->where('proposed_data->name', $proposed['name']);
                break;

            case 'Route':
                $proposed['path_signature'] = app(TransitRouteService::class)->normalizeSignature($proposed['path_signature']);
                $proposed['origin_name'] = Station::whereKey($proposed['origin_id'])->value('name');
                $proposed['destination_name'] = Station::whereKey($proposed['destination_id'])->value('name');

                $duplicate->where('proposed_data->origin_id', $proposed['origin_id'])
                    ->where('proposed_data->destination_id', $proposed['destination_id'])
                    ->where('proposed_data->path_signature', $proposed['path_signature']);
                break;

            case 'Trip':
                $bus = Bus::find($proposed['bus_id']);
                $route = TransitRoute::with(['origin:id,name', 'destination:id,name'])->find($proposed['route_id']);

                $proposed['bus_name'] = "{$bus->bus_name} - {$bus->bus_number}";
                $proposed['route_name'] = "{$route->origin?->name} - {$route->destination?->name} ({$route->path_signature})";

                $duplicate->where('proposed_data->bus_id', $proposed['bus_id'])
                    ->where('proposed_data->route_id', $proposed['route_id'])
                    ->where('proposed_data->departure_time', $proposed['departure_time']);
                break;

            case 'Stop':
                $route = TransitRoute::with(['origin:id,name', 'destination:id,name'])->find($proposed['route_id']);
                $before = RouteNode::with('station:id,name')->find($proposed['before_node_id']);
                $station = Station::find($proposed['station_id']);

                $proposed['route_name'] = "{$route->origin?->name} - {$route->destination?->name} ({$route->path_signature})";
                $proposed['route_stop_name'] = "{$before->station?->name}, (Sequence: {$before->stop_sequence}), (Distance: {$before->distance_from_origin}Km)";
                $proposed['stop_name'] = "{$station->name} ({$proposed['distance_from_origin']}Km)";
                $proposed['stop_sequence'] = $before->stop_sequence + 1;

                // Check the new stop fits between its neighbours (same check as on approval).
                $this->buildNodesWithStop($route, $proposed);

                $duplicate->where('proposed_data->route_id', $proposed['route_id'])
                    ->where('proposed_data->station_id', $proposed['station_id']);
                break;
        }

        if ($duplicate->exists()) {
            throw ValidationException::withMessages(['proposed_data' => ['Someone has already suggested this. It is waiting for review or already added.']]);
        }

        return $this->suggestionRepository->create([
            'user_id' => $user->id,
            'suggestable_type' => $modelClass,
            'suggestable_id' => null,
            'type' => SuggestionType::NewEntry->value,
            'proposed_for' => $proposedFor,
            'proposed_data' => $proposed,
            'status' => SuggestionStatus::Pending->value,
        ]);
    }

    /** Keep only the allowed keys for the type and cast ids to int. */
    protected function cleanProposedData(string $requestType, array $data): array
    {
        $clean = array_intersect_key($data, array_flip(self::ALLOWED_KEYS[$requestType] ?? []));

        foreach (self::INT_KEYS as $key) {
            if (array_key_exists($key, $clean)) {
                $clean[$key] = (int) $clean[$key];
            }
        }

        foreach (['distance', 'distance_from_origin'] as $key) {
            if (array_key_exists($key, $clean)) {
                $clean[$key] = round((float) $clean[$key], 2);
            }
        }

        if (isset($clean['days_of_week'])) {
            $clean['days_of_week'] = array_map(fn ($d) => (int) (bool) $d, array_values($clean['days_of_week']));
        }

        return $clean;
    }

    /**
     * The route's current stops with the suggested stop inserted after `before_node_id`,
     * validated by TransitRouteService::validateNodePayload (throws a 422 if it doesn't fit).
     */
    protected function buildNodesWithStop(TransitRoute $route, array $proposed): array
    {
        $before = RouteNode::where('route_id', $route->id)->find($proposed['before_node_id']);
        if (! $before) {
            throw ValidationException::withMessages(['before_node_id' => ['The stop it comes after is no longer on this route.']]);
        }

        $sequence = $before->stop_sequence + 1;
        $nodes = [];

        foreach (RouteNode::where('route_id', $route->id)->orderBy('stop_sequence')->get() as $node) {
            $nodes[] = [
                'id' => $node->id,
                'station_id' => $node->station_id,
                'stop_sequence' => $node->stop_sequence >= $sequence ? $node->stop_sequence + 1 : $node->stop_sequence,
                'distance_from_origin' => $node->distance_from_origin,
                'is_active' => $node->is_active,
            ];
        }

        $nodes[] = [
            'station_id' => (int) $proposed['station_id'],
            'stop_sequence' => $sequence,
            'distance_from_origin' => $proposed['distance_from_origin'],
            'is_active' => true,
        ];

        app(TransitRouteService::class)->validateNodePayload($route->origin_id, $route->destination_id, $nodes);

        return $nodes;
    }

    public function reviewSuggestion(int $suggestionId, SuggestionStatus $status, int $adminId, ?string $reviewNote = null): Suggestion
    {
        if ($status === SuggestionStatus::Pending) {
            throw ValidationException::withMessages(['status' => ['Choose Approved, Rejected or Flagged.']]);
        }

        return DB::transaction(function () use ($suggestionId, $status, $adminId, $reviewNote) {
            // Lock the row so two reviewers can't process the same suggestion at once.
            $suggestion = Suggestion::whereKey($suggestionId)->lockForUpdate()->first();
            if (! $suggestion) {
                throw new Exception('Suggestion not found.');
            }

            if ($suggestion->status !== SuggestionStatus::Pending) {
                throw new Exception('Suggestion is already processed.');
            }

            $suggestion->update(['status' => $status->value, 'admin_id' => $adminId, 'review_note' => $reviewNote]);

            if ($status === SuggestionStatus::Approved) {
                $this->handleApproval($suggestion);
            } elseif ($status === SuggestionStatus::Rejected) {
                $this->trustService->onSuggestionRejected($suggestion->user);
            } elseif ($status === SuggestionStatus::Flagged) {
                $this->trustService->onSuggestionFlagged($suggestion->user);
            }

            return $suggestion->fresh(['user', 'reward']);
        });
    }

    /**
     * Create the suggested record from the stored, already-cleaned proposed_data.
     * Each type writes only explicit columns and goes through its service's checks.
     */
    protected function handleApproval(Suggestion $suggestion): void
    {
        $modelClass = $suggestion->suggestable_type;
        $data = $suggestion->proposed_data ?? [];

        if ($suggestion->type !== SuggestionType::NewEntry) {
            throw ValidationException::withMessages(['type' => ['Only suggestions of new entries can be approved.']]);
        }

        switch ($modelClass) {
            case Bus::class:
                $busService = app(BusService::class);
                $code = $busService->normalizeBusNumber($data['bus_number'] ?? '');
                if (Bus::withTrashed()->where('bus_number_code', $code)->exists()) {
                    throw ValidationException::withMessages(['bus_number' => ['A bus with this number already exists.']]);
                }

                $operatorId = Operator::whereKey($data['operator_id'] ?? 0)->where('is_active', true)->value('id')
                    ?? Operator::where('type', $data['operator_type'] ?? '')->where('is_active', true)->value('id');
                if (! $operatorId) {
                    throw ValidationException::withMessages(['operator_id' => ['No active operator for this bus type.']]);
                }

                $created = $busService->create([
                    'operator_id' => $operatorId,
                    'bus_name' => $data['bus_name'],
                    'bus_number' => $data['bus_number'],
                    'category' => $data['bus_category'] ?? 'Ordinary',
                    'bus_color' => $data['bus_color'] ?? 'Blue',
                    'total_seats' => 40,
                    'is_active' => true,
                ]);
                break;

            case Station::class:
                $exists = Station::where('city_id', (int) $data['city_id'])->whereNull('parent_id')->where('name', $data['name'])->exists();
                if ($exists) {
                    throw ValidationException::withMessages(['name' => ['A stop with this name is already in this city.']]);
                }

                $created = Station::create([
                    'city_id' => (int) $data['city_id'],
                    'name' => $data['name'],
                    'local_name' => $data['local_name'] ?? null,
                    'type' => $data['type'] ?? 'Stop',
                    'is_active' => true,
                ]);
                break;

            case TransitRoute::class:
                $created = app(TransitRouteService::class)->create([
                    'origin_id' => (int) $data['origin_id'],
                    'destination_id' => (int) $data['destination_id'],
                    'variant' => $data['path_signature'] ?? 'DIRECT',
                    'distance' => $data['distance'],
                    'is_active' => true,
                    'nodes' => [
                        ['station_id' => (int) $data['origin_id'], 'stop_sequence' => 1, 'distance_from_origin' => 0, 'is_active' => true],
                        ['station_id' => (int) $data['destination_id'], 'stop_sequence' => 2, 'distance_from_origin' => $data['distance'], 'is_active' => true],
                    ],
                ]);
                break;

            case RouteNode::class:
                $route = TransitRoute::find((int) $data['route_id']);
                if (! $route) {
                    throw ValidationException::withMessages(['route_id' => ['This route no longer exists.']]);
                }
                if (RouteNode::where('route_id', $route->id)->where('station_id', (int) $data['station_id'])->exists()) {
                    throw ValidationException::withMessages(['station_id' => ['This stop is already on the route.']]);
                }

                // Re-checked against the route as it is now, then written with the safe re-sequencing.
                $nodes = $this->buildNodesWithStop($route, $data);
                app(TransitRouteService::class)->syncNodes($route->id, $route->origin_id, $route->destination_id, $nodes);
                $created = RouteNode::where('route_id', $route->id)->where('station_id', (int) $data['station_id'])->first();
                break;

            case Trip::class:
                $created = app(TripService::class)->create([
                    'bus_id' => (int) $data['bus_id'],
                    'route_id' => (int) $data['route_id'],
                    'departure_time' => $data['departure_time'],
                    'arrival_time' => $data['arrival_time'],
                    'days_of_week' => $data['days_of_week'],
                    'status' => 'Active',
                    'is_active' => true,
                ]);
                break;

            default:
                throw ValidationException::withMessages(['type' => ['Invalid suggestion type.']]);
        }

        // Remember what the approval made, so the admin can open it later.
        if ($created?->getKey()) {
            $suggestion->forceFill(['suggestable_id' => $created->getKey()])->save();
        }

        $this->rewardService->rewardUser($suggestion->user_id, $suggestion->id, RewardActivityType::NewEntry);
        $this->trustService->onSuggestionApproved($suggestion->user, SuggestionType::NewEntry);
    }

    protected function getModelClass(string $type): ?string
    {
        $map = [
            'Trip' => Trip::class,
            'Route' => TransitRoute::class,
            'Station' => Station::class,
            'Bus' => Bus::class,
            'RouteNode' => RouteNode::class,
        ];

        return $map[$type] ?? null;
    }

    public function validateUser(Request $request)
    {
        $user = $request->user();
        if (! $user || ! ($user instanceof User)) {
            throw new UnauthorizedException('Unauthorized');
        }
    }
}

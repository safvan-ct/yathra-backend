<?php
namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Bus;
use App\Models\City;
use App\Models\CrewMember;
use App\Models\Depot;
use App\Models\District;
use App\Models\Operator;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\User;
use App\Services\SecurityEventService;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Everything the audit log shows in words: record names, record types, actions, sources and
 * field values (foreign keys resolved to names, flags as Yes/No, run days as "Mo Tu").
 */
class ActivityLogFormatter
{
    /** Friendly record type per model class (short class name → words). */
    public const TYPES = [
        'Staff'            => 'Staff',
        'User'             => 'App user',
        'Role'             => 'Role',
        'Permission'       => 'Permission',
        'State'            => 'State',
        'District'         => 'District',
        'City'             => 'City',
        'Station'          => 'Station',
        'Bus'              => 'Bus',
        'Operator'         => 'Operator',
        'Depot'            => 'Depot',
        'DepotSchedule'    => 'Depot schedule',
        'TransitRoute'     => 'Route',
        'RouteNode'        => 'Route stop',
        'Trip'             => 'Trip',
        'CrewMember'       => 'Crew',
        'TripSubstitution' => 'Replacement bus',
        'TripDayStatus'    => 'Trip day change',
        'FleetDocument'    => 'Document',
        'BusServiceRecord' => 'Service record',
        'FleetEntry'       => 'Money entry',
        'Suggestion'       => 'Suggestion',
    ];

    /** action => [label, Tabler icon, tone]. Unknown actions get a headline + neutral tone. */
    public const ACTIONS = [
        'created'            => ['Created', 'plus', 'good'],
        'updated'            => ['Updated', 'pencil', 'info'],
        'deleted'            => ['Removed', 'trash', 'bad'],
        'force_deleted'      => ['Deleted for good', 'trash', 'bad'],
        'restored'           => ['Restored', 'arrow-back-up', 'brand'],
        'signed_in'          => ['Signed in', 'login', 'info'],
        'signed_out'         => ['Signed out', 'logout', 'info'],
        'blocked'            => ['Blocked', 'ban', 'bad'],
        'unblocked'          => ['Unblocked', 'circle-check', 'good'],
        'cleared_login_lock' => ['Cleared login lock', 'lock-open', 'warn'],
        'viewed_phone'       => ['Viewed phone', 'eye', 'warn'],
        'owner_created'      => ['Created owner login', 'user-plus', 'brand'],
        'owner_linked'       => ['Linked owner login', 'link', 'brand'],
        'owner_unlinked'     => ['Unlinked owner login', 'unlink', 'warn'],
        'reset_pin'          => ['Reset PIN', 'key', 'warn'],
        'changed_pin'        => ['Changed own PIN', 'key', 'info'],
        'depot_staff_created' => ['Created depot staff login', 'user-plus', 'brand'],
        'depot_staff_linked'  => ['Linked depot staff', 'link', 'brand'],
        'depot_staff_removed' => ['Removed depot staff', 'unlink', 'warn'],
    ];

    /** source => [label, icon]. */
    public const SOURCES = [
        'panel'     => ['Admin panel', 'browser'],
        'app'       => ['Yathra app', 'device-mobile'],
        'fleet'     => ['Yathra Fleet', 'steering-wheel'],
        'staff_api' => ['Staff API', 'shield-lock'],
        'console'   => ['Server command', 'terminal'],
        'system'    => ['System', 'settings'],
    ];

    /** Foreign-key fields shown as the linked record's name. */
    protected const REFERENCES = [
        'operator_id'       => Operator::class,
        'bus_id'            => Bus::class,
        'substitute_bus_id' => Bus::class,
        'route_id'          => TransitRoute::class,
        'trip_id'           => Trip::class,
        'station_id'        => Station::class,
        'origin_id'         => Station::class,
        'destination_id'    => Station::class,
        'city_id'           => City::class,
        'district_id'       => District::class,
        'state_id'          => State::class,
        'depot_id'          => Depot::class,
        'crew_member_id'    => CrewMember::class,
        'admin_id'          => Staff::class,
        'user_id'           => User::class,
    ];

    protected const DAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

    /** Per-process lookups, so a seeder writing 50 trips of one bus asks for that bus once. */
    protected static array $cache = [];

    public static function type(?string $class): string
    {
        if (! $class) {
            return '—';
        }
        $base = class_basename($class);

        return self::TYPES[$base] ?? Str::headline($base);
    }

    /** @return array{0:string,1:string,2:string} label, icon, tone */
    public static function action(string $action): array
    {
        return self::ACTIONS[$action] ?? [Str::headline($action), 'history', 'info'];
    }

    public static function actionPill(string $action): string
    {
        [$label, $icon, $tone] = self::action($action);

        return '<span class="y-pill y-tone-' . $tone . '"><i class="ti ti-' . $icon . '" aria-hidden="true"></i>' . e($label) . '</span>';
    }

    /** @return array{0:string,1:string} label, icon */
    public static function source(?string $source): array
    {
        return self::SOURCES[$source] ?? ['Not recorded', 'help'];
    }

    // ---------------------------------------------------------------- names

    /** Readable name of a person (actor). Phone only masked, and only when there is no name. */
    public static function personLabel(?object $person): ?string
    {
        if (! $person) {
            return null;
        }
        if ($person instanceof Staff) {
            return Str::limit((string) $person->name, 120, '');
        }
        if ($person instanceof User) {
            return $person->name ?: 'User ' . SecurityEventService::mask((string) $person->phone);
        }

        return $person->name ?? null;
    }

    /**
     * Readable name of a record from its attributes (works for deleted records, using the
     * attributes stored in the log). Relations are looked up including removed rows.
     */
    public static function subjectLabel(?string $class, ?int $id, array $a): ?string
    {
        if (! $class) {
            return null;
        }

        $label = match (class_basename($class)) {
            'Bus'              => self::join([$a['bus_name'] ?? null, $a['bus_number'] ?? null]),
            'Trip'             => self::join([self::times($a), self::name(Bus::class, $a['bus_id'] ?? null)]),
            'TransitRoute'     => self::routeLabel($a),
            'User'             => ($a['name'] ?? null) ?: (isset($a['phone']) ? 'User ' . SecurityEventService::mask((string) $a['phone']) : null),
            'Role', 'Permission' => ($a['display_name'] ?? null) ?: ($a['name'] ?? null),
            'CrewMember'       => self::join([$a['name'] ?? null, $a['role'] ?? null]),
            'TripSubstitution' => self::join([self::name(Trip::class, $a['trip_id'] ?? null), isset($a['date']) ? 'on ' . substr((string) $a['date'], 0, 10) : null]),
            'TripDayStatus'    => self::join([self::name(Trip::class, $a['trip_id'] ?? null), $a['status'] ?? null, isset($a['date']) ? substr((string) $a['date'], 0, 10) : null]),
            'FleetDocument'    => self::join([$a['type'] ?? null, $a['number'] ?? null, self::name(Bus::class, $a['bus_id'] ?? null) ?? self::name(CrewMember::class, $a['crew_member_id'] ?? null)]),
            'BusServiceRecord' => self::join([$a['work'] ?? null, self::name(Bus::class, $a['bus_id'] ?? null), isset($a['date']) ? substr((string) $a['date'], 0, 10) : null]),
            'FleetEntry'       => self::join([$a['category'] ?? ($a['type'] ?? null), isset($a['amount']) ? '₹' . $a['amount'] : null, isset($a['date']) ? substr((string) $a['date'], 0, 10) : null]),
            'Suggestion'       => isset($a['type']) ? 'Suggestion #' . $id : null,
            default            => $a['name'] ?? $a['title'] ?? $a['email'] ?? null,
        };

        return $label !== null && $label !== '' ? Str::limit($label, 185, '…') : null;
    }

    /** Name of a record by id, including removed ones; null if it never existed or has no name. */
    public static function name(string $class, $id): ?string
    {
        if (! $id || ! is_numeric($id)) {
            return null;
        }
        $key = $class . '#' . $id;
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        $query = $class::query();
        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withTrashed();
        }
        $model = $query->find((int) $id);

        if (count(self::$cache) > 2000) {
            self::$cache = [];
        }

        return self::$cache[$key] = $model
            ? ($class === Staff::class || $class === User::class
                ? self::personLabel($model)
                : self::subjectLabel($class, (int) $id, $model->getAttributes()))
            : null;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    // ---------------------------------------------------------------- values

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'days_of_week' => 'Runs on',
            'is_active'    => 'Active',
            'is_public'    => 'Show contact details',
            default        => Str::of($field)->replaceEnd('_id', '')->headline()->toString(),
        };
    }

    /** A stored value in words, for the detail view (may look up names). */
    public static function value(string $field, $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (isset(self::REFERENCES[$field]) && is_numeric($value)) {
            $name = self::name(self::REFERENCES[$field], $value);

            return $name ? $name . ' (#' . $value . ')' : '#' . $value . ' (no longer exists)';
        }

        return self::plain($field, $value);
    }

    /** A value in words without lookups (list summaries). */
    public static function plain(string $field, $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if ($field === 'days_of_week' || $field === 'off_days') {
            $flags = is_string($value) ? json_decode($value, true) : $value;
            if (is_array($flags) && count($flags) === 7) {
                return count(array_filter($flags)) === 7 ? 'Every day'
                    : (collect(self::DAYS)->filter(fn ($d, $i) => ! empty($flags[$i]))->implode(' ') ?: 'No days');
            }
        }
        if (is_bool($value) || (str_starts_with($field, 'is_') && in_array($value, [0, 1, '0', '1'], true))) {
            return $value ? 'Yes' : 'No';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', (string) $value) && str_ends_with($field, '_time')) {
            return substr((string) $value, 0, 5);
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return (string) $value;
    }

    /**
     * Rows [field, label, before, after] from the three stored shapes:
     * created {new:{..}}, deleted {old:{..}}, updated {field:{old,new}}, or a flat custom array.
     */
    public static function rows(?array $changes, bool $resolve = true): array
    {
        if (! $changes) {
            return [];
        }
        $fmt  = fn ($f, $v) => $v === null ? null : ($resolve ? self::value($f, $v) : self::plain($f, $v));
        $rows = [];

        if (count($changes) === 1 && isset($changes['new']) && is_array($changes['new'])) {
            foreach ($changes['new'] as $f => $v) {
                $rows[] = [$f, self::fieldLabel($f), null, $fmt($f, $v)];
            }
        } elseif (count($changes) === 1 && isset($changes['old']) && is_array($changes['old'])) {
            foreach ($changes['old'] as $f => $v) {
                $rows[] = [$f, self::fieldLabel($f), $fmt($f, $v), null];
            }
        } else {
            foreach ($changes as $f => $v) {
                $f      = (string) $f;
                $rows[] = is_array($v) && (array_key_exists('old', $v) || array_key_exists('new', $v))
                    ? [$f, self::fieldLabel($f), $fmt($f, $v['old'] ?? null) ?? '—', $fmt($f, $v['new'] ?? null) ?? '—']
                    : [$f, self::fieldLabel($f), null, $fmt($f, $v) ?? '—'];
            }
        }

        return $rows;
    }

    /** One line for the list: "Status: Active → Cancelled · +2 more". No lookups. */
    public static function summary(ActivityLog $log): string
    {
        $c = $log->changes;
        if (! $c) {
            return '';
        }
        if (in_array($log->action, ['created', 'deleted', 'force_deleted'], true)) {
            $n = count($c['new'] ?? $c['old'] ?? []);

            return $n ? $n . ' ' . Str::plural('field', $n) . ' saved' : '';
        }

        $rows  = self::rows($c, false);
        $parts = [];
        foreach (array_slice($rows, 0, 2) as [$f, $label, $old, $new]) {
            $isRef   = isset(self::REFERENCES[$f]);
            $parts[] = $old === null
                ? $label . ': ' . Str::limit((string) $new, 30)
                : ($isRef || mb_strlen($old . $new) > 40 ? $label . ' changed' : $label . ': ' . $old . ' → ' . $new);
        }
        if (count($rows) > 2) {
            $parts[] = '+' . (count($rows) - 2) . ' more';
        }

        return implode(' · ', $parts);
    }

    // ---------------------------------------------------------------- helpers

    protected static function join(array $parts): ?string
    {
        $parts = array_filter(array_map(fn ($p) => $p === null ? null : trim((string) $p), $parts), fn ($p) => $p !== null && $p !== '');

        return $parts ? implode(' · ', $parts) : null;
    }

    protected static function times(array $a): ?string
    {
        if (empty($a['departure_time'])) {
            return null;
        }

        return substr((string) $a['departure_time'], 0, 5) . (empty($a['arrival_time']) ? '' : '–' . substr((string) $a['arrival_time'], 0, 5));
    }

    protected static function routeLabel(array $a): ?string
    {
        $from = self::name(Station::class, $a['origin_id'] ?? null);
        $to   = self::name(Station::class, $a['destination_id'] ?? null);
        if (! $from && ! $to) {
            return null;
        }
        $variant = ($a['path_signature'] ?? 'DIRECT') !== 'DIRECT' ? ' (via ' . $a['path_signature'] . ')' : '';

        return ($from ?? '?') . ' → ' . ($to ?? '?') . $variant;
    }
}

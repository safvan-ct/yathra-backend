<?php
namespace App\Providers;

use App\Models\Bus;
use App\Models\City;
use App\Models\CrewMember;
use App\Models\Depot;
use App\Models\DepotSchedule;
use App\Models\District;
use App\Models\Operator;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use App\Models\State;
use App\Models\Station;
use App\Models\TransitRoute;
use App\Models\Trip;
use App\Models\FleetDocument;
use App\Models\BusServiceRecord;
use App\Models\FleetEntry;
use App\Models\TripDayStatus;
use App\Models\TripSubstitution;
use App\Models\User;
use App\Observers\ActivityLogObserver;
use App\Repositories\Eloquent\BusRepository;
use App\Repositories\Eloquent\CityRepository;
use App\Repositories\Eloquent\CrewMemberRepository;
use App\Repositories\Eloquent\DistrictRepository;
use App\Repositories\Eloquent\OperatorRepository;
use App\Repositories\Eloquent\PermissionRepository;
use App\Repositories\Eloquent\RewardRepository;
use App\Repositories\Eloquent\RoleRepository;
use App\Repositories\Eloquent\RouteNodeRepository;
use App\Repositories\Eloquent\StaffRepository;
use App\Repositories\Eloquent\StateRepository;
use App\Repositories\Eloquent\StationRepository;
use App\Repositories\Eloquent\SuggestionRepository;
use App\Repositories\Eloquent\TransitRouteRepository;
use App\Repositories\Eloquent\TripRepository;
use App\Repositories\Eloquent\FleetDocumentRepository;
use App\Repositories\Eloquent\BusServiceRecordRepository;
use App\Repositories\Eloquent\FleetEntryRepository;
use App\Repositories\Eloquent\TripDayStatusRepository;
use App\Repositories\Eloquent\TripSubstitutionRepository;
use App\Repositories\Eloquent\UserRepository;
use App\Repositories\Interfaces\BusRepositoryInterface;
use App\Repositories\Interfaces\CityRepositoryInterface;
use App\Repositories\Interfaces\CrewMemberRepositoryInterface;
use App\Repositories\Interfaces\DistrictRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\PermissionRepositoryInterface;
use App\Repositories\Interfaces\RewardRepositoryInterface;
use App\Repositories\Interfaces\RoleRepositoryInterface;
use App\Repositories\Interfaces\RouteNodeRepositoryInterface;
use App\Repositories\Interfaces\StaffRepositoryInterface;
use App\Repositories\Interfaces\StateRepositoryInterface;
use App\Repositories\Interfaces\StationRepositoryInterface;
use App\Repositories\Interfaces\SuggestionRepositoryInterface;
use App\Repositories\Interfaces\TransitRouteRepositoryInterface;
use App\Repositories\Interfaces\TripRepositoryInterface;
use App\Repositories\Interfaces\FleetDocumentRepositoryInterface;
use App\Repositories\Interfaces\BusServiceRecordRepositoryInterface;
use App\Repositories\Interfaces\FleetEntryRepositoryInterface;
use App\Repositories\Interfaces\TripDayStatusRepositoryInterface;
use App\Repositories\Interfaces\TripSubstitutionRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Support\Monitoring\RequestMetrics;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One metrics collector per request (see RecordRequestMetrics middleware)
        $this->app->singleton(RequestMetrics::class);

        // Bind repository interfaces to implementations
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(StaffRepositoryInterface::class, StaffRepository::class);
        $this->app->bind(StateRepositoryInterface::class, StateRepository::class);
        $this->app->bind(DistrictRepositoryInterface::class, DistrictRepository::class);
        $this->app->bind(CityRepositoryInterface::class, CityRepository::class);
        $this->app->bind(StationRepositoryInterface::class, StationRepository::class);
        $this->app->bind(TransitRouteRepositoryInterface::class, TransitRouteRepository::class);
        $this->app->bind(RouteNodeRepositoryInterface::class, RouteNodeRepository::class);
        $this->app->bind(OperatorRepositoryInterface::class, OperatorRepository::class);
        $this->app->bind(BusRepositoryInterface::class, BusRepository::class);
        $this->app->bind(TripRepositoryInterface::class, TripRepository::class);
        $this->app->bind(SuggestionRepositoryInterface::class, SuggestionRepository::class);
        $this->app->bind(RewardRepositoryInterface::class, RewardRepository::class);
        $this->app->bind(PermissionRepositoryInterface::class, PermissionRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->bind(CrewMemberRepositoryInterface::class, CrewMemberRepository::class);
        $this->app->bind(TripSubstitutionRepositoryInterface::class, TripSubstitutionRepository::class);
        $this->app->bind(TripDayStatusRepositoryInterface::class, TripDayStatusRepository::class);
        $this->app->bind(FleetDocumentRepositoryInterface::class, FleetDocumentRepository::class);
        $this->app->bind(BusServiceRecordRepositoryInterface::class, BusServiceRecordRepository::class);
        $this->app->bind(FleetEntryRepositoryInterface::class, FleetEntryRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        $models = [
            Staff::class,
            User::class,
            Role::class,
            Permission::class,
            State::class,
            District::class,
            City::class,
            Station::class,
            Bus::class,
            Operator::class,
            Depot::class,
            DepotSchedule::class,
            TransitRoute::class,
            Trip::class,
            CrewMember::class,
            TripSubstitution::class,
            TripDayStatus::class,
            FleetDocument::class,
            BusServiceRecord::class,
            FleetEntry::class,
        ];

        foreach ($models as $model) {
            $model::observe(ActivityLogObserver::class);
        }

        if (config('security.force_https')) {
            URL::forceScheme('https');
        }

        $this->configureRateLimiting();

        // Sidebar badge: suggestions waiting for review (cached 60 s; one cheap COUNT).
        View::composer(['layouts.backend', 'backend.suggestions.index', 'backend.dashboard'], function ($view) {
            $view->with('pendingSuggestions', Cache::remember('backend:pending-suggestions', 60, fn () => \App\Models\Suggestion::where('status', \App\Enums\SuggestionStatus::Pending->value)->count()));
        });

        // $request->perPage(): ?per_page clamped to 1..security.max_per_page (default 15).
        Request::macro('perPage', function (int $default = 15): int {
            /** @var Request $this */
            return max(1, min((int) $this->input('per_page', $default), (int) config('security.max_per_page', 100)));
        });

        // Count queries and catch slow ones for the System Health dashboard.
        if (config('security.monitoring.enabled')) {
            DB::listen(fn ($query) => $this->app->make(RequestMetrics::class)->recordQuery($query));
        }
    }

    /**
     * Named limiters used in routes as ->middleware('throttle:<name>').
     * Signed-in callers are limited per account, guests per IP.
     */
    protected function configureRateLimiting(): void
    {
        $limit = fn (string $name) => (int) config("security.rate_limits.{$name}");
        $by    = fn (Request $request) => $request->user()
            ? class_basename($request->user()) . ':' . $request->user()->getKey()
            : 'ip:' . $request->ip();

        RateLimiter::for('api-public', fn (Request $request) => Limit::perMinute($limit('public'))->by('ip:' . $request->ip()));
        RateLimiter::for('api-read', fn (Request $request) => Limit::perMinute($limit('read'))->by($by($request)));
        RateLimiter::for('api-write', fn (Request $request) => Limit::perMinute($limit('write'))->by($by($request)));
        RateLimiter::for('api-suggestions', fn (Request $request) => Limit::perHour($limit('suggestions'))->by($by($request)));
        // Many phones share one address on mobile networks: strict per phone number, wider per address.
        RateLimiter::for('app-login', fn (Request $request) => [
            Limit::perMinute($limit('login'))->by($request->path() . '|' . json_encode($request->input('phone')) . '|' . $request->ip()),
            Limit::perMinute($limit('login_ip'))->by($request->path() . '|' . $request->ip()),
        ]);
        RateLimiter::for('api-register', fn (Request $request) => Limit::perMinute($limit('register'))->by('ip:' . $request->ip()));
        RateLimiter::for('panel-login', fn (Request $request) => Limit::perMinute($limit('panel_login'))
            ->by(strtolower((string) $request->input('email')) . '|' . $request->ip()));
    }
}

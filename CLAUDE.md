# Yathra Backend — CLAUDE.md

Kerala bus-transit backend. **Laravel 13 / PHP 8.3 / MySQL**, Sanctum 4, yajra DataTables 13, Pest 4.

Two surfaces share the same Services:
- **JSON API** `/api/v1/*` for the mobile app (`yathra-app`): `routes/api.php`, `app/Http/Controllers/Api/V1/*`
- **Blade admin panel** `/backend/*`: `routes/backend.php` (required from `routes/web.php`), `app/Http/Controllers/Backend/*`, views in `resources/views/backend/*`

## Commands
- `composer setup`: install, generate a key, migrate, build front-end assets
- `composer dev`: `artisan serve` + `queue:listen` + vite, run together
- `php artisan migrate --seed`: seeders in `database/seeders` (roles/permissions → states → districts → cities → stations → routes → operators → buses → trips)
- `composer test`: Pest. Only the example tests exist so far.
- `vendor/bin/pint`: code style
- API collection: `Yathra_API.json`

## Request → response flow (API)

```
routes/api.php  (prefix v1)
  → middleware: auth:sanctum, role:admin,staff (CheckRole) / permission:x (CheckPermission)
  → FormRequest  app/Http/Requests/{Store,Update}XRequest   (authorize() returns true; rules + withValidator)
  → Controller   app/Http/Controllers/Api/V1/XController     (plain class, constructor-injects XService)
  → Service      app/Services/XService                       (business rules, normalisation, transactions)
  → Repository   app/Repositories/Interfaces/XRepositoryInterface
                 → app/Repositories/Eloquent/XRepository     (binding in AppServiceProvider::register())
  → Model        app/Models/X                                (Observer → activity_logs)
  → Resource     app/Http/Resources/XResource
  → ApiResponse::success | error | paginated                 (app/Http/Resources/ApiResponse.php)
```

**Reference module: Bus.** Copy these files when building something new: `Api/V1/BusController`, `StoreBusRequest`/`UpdateBusRequest`, `BusService`, `BusRepositoryInterface`/`BusRepository`, `BusResource`, `Models/Bus`.

### Response envelope: always use `ApiResponse`
- Success: `{ "status": true, "message": "...", "data": ... }`
- Error: `{ "status": false, "message": "...", "errors": ... }`
- Paginated: `{ status, message, data: [...items], pagination: { total, count, per_page, current_page, total_pages } }`. Pass a `XResource::collection($paginator)`.
- Status codes: 201 on create, 404 for not found, 401 for unauthorized.

### Conventions in the layers
- Controllers stay thin. List filters come from `$request->only([...])`, and `per_page` from `$request->input('per_page', 15)`.
- **Not found**: the repository's `find/update` returns `null` and `delete` returns `false`. The controller maps that to `ApiResponse::error('X not found', null, 404)`. The code does not use `findOrFail`.
- **Business-rule errors**: the service throws `ValidationException::withMessages(['field' => ['msg']])`, which Laravel renders as 422.
- **Auth errors**: `Illuminate\Validation\UnauthorizedException` is rendered as a 401 JSON `ApiResponse::error` in `bootstrap/app.php`.
- Repositories own the query building (filters, `with()`, ordering, `paginate`). `update` returns `$model->fresh(relations)`.
- Services may read other models directly for cross-checks (e.g. `BusService::assertOperatorActive`) or resolve other services with `app(XService::class)`.
- Resources nest relations with `new XResource($this->whenLoaded('rel'))`.

### Route layout in `api.php`
1. Public: `stations.index`, `buses.index/show`, `trips`, `trips/{id}`, `trips/buses` (search), `routes/{route}/nodes`
2. `user/*`: phone + PIN auth. `staff/*`: email + password auth.
3. `auth:sanctum`: read endpoints for locations, operators and routes, `trips/active|today|day/{dayIndex}`, suggestions (user's own), rewards, trust
4. `auth:sanctum` + `role:admin,staff`: all writes (`apiResource ... ->except(['index','show'])`), route nodes, `admin/suggestions/*`

Put a static route segment (e.g. `trips/active`) before a `{id}` route.

## Admin panel flow (Blade + AJAX)
- `Backend\XController extends Controller` and reuses the **same Service** as the API.
- Validates inline with `$request->validate([...])`. These rules differ from the API FormRequests.
- Standard route set per module (`routes/backend.php`, `auth:staff` session guard, names `backend.x.*`):
  `index` (view), `datatable`, `form/{id?}` (modal HTML), `store`, `update/{id}` (PUT), `toggle-status/{id}` (PATCH), `destroy/{id}`, plus `search` (select2) and `import`, `import-preview`, `import-commit` for locations.
- `datatable` does `DataTables::of($service->list($filters, 1000)->getCollection())`, with `addColumn` HTML for the status switch and action buttons, then `rawColumns`.
- Writes return `response()->json(['message' => '...'])`. The front end calls `CRUD.open(id)`, `CRUD.delete(id)` and `toggleActive(url)` (defined in `resources/views/layouts/backend.blade.php`).

## Auth
| Actor | Model / table | Login | Guard |
|---|---|---|---|
| Mobile user | `User` / `users` | phone + 4-digit PIN (`pin` has a `hashed` cast) | Sanctum token (`auth:sanctum`) |
| Staff (API) | `Staff` / `staffs` | email + password | Sanctum token |
| Staff (panel) | `Staff` | email + password | session guard `staff` (`config/auth.php`) |

- Login throttle: 5 failed attempts lock the account for 15 minutes (`login_attempts`, `last_login_attempt`).
- Login and PIN reset routes also have a per-IP `throttle` with its own prefix per purpose.
- Staff accounts are created only in the admin panel. There is no public staff registration.
- PIN reset by OTP is **off** (`auth.pin_reset_otp_enabled`, 503 from `EnsurePinResetOtpEnabled`) until SMS sending exists. Never return the OTP in a response. Support resets PINs with `php artisan user:reset-pin {phone}` after a WhatsApp request from the registered number.
- OTP flow when enabled: `OtpService` → `otp_verifications` (`request-pin-reset-otp` → `verify-otp` → `reset-pin`). The OTP is required and works once.
- RBAC: `roles`, `permissions`, `role_permission`, `staff_role`. `Staff::hasRole()` and `hasPermission()` back the `role:` and `permission:` middleware aliases. **Only `Staff` has these methods.** A `User` token on a `role:` route will error.
- Suggestion endpoints call `SuggestionService::validateUser($request)` to make sure the caller is a `User`.

## Database handling

### Schema (migrations in `database/migrations`, all dated 2026_03_*)
- **Locations**: `states` → `districts` → `cities` → `stations` (`parent_id` self-FK, `type` Hub/Stop/Terminal, `lat`/`long`, unique `(city_id, parent_id, name)`)
- **Routes**: the `routes` table is used by the **`TransitRoute`** model (origin_id/destination_id → stations, `path_signature` variant, `distance`, unique `(origin, destination, path_signature)`).
  `route_nodes`: `route_id`, `station_id`, `stop_sequence`, `distance_from_origin`, unique `(route_id, stop_sequence)` and `(route_id, station_id)`.
- **Fleet**: `operators` (type Government/Private/Contract Carriage) → `buses` (`bus_number` + normalised `bus_number_code`, both unique) → `trips` (`bus_id`, `route_id`, `departure_time`, `arrival_time`, `days_of_week` JSON array of 7 flags, status Active/Cancelled/Delayed)
- **Crowdsourcing**: `suggestions` (polymorphic `suggestable_type/id`, `proposed_for`, JSON `proposed_data`, `status` enum class, `type`) → `user_rewards` (`source_id` unique FK to suggestions). Trust lives on `users.trust_score` / `trust_level` (low <50, medium 50–149, high ≥150).
- **System**: `activity_logs`, `otp_verifications`, `personal_access_tokens`, plus the `sessions`, `cache` and `jobs` tables (session, cache and queue all use the **database** driver).

### Model conventions
- `SoftDeletes` on most domain models, plus an `is_active` boolean toggled by `toggle-status`.
- Mass assignment uses either `$fillable` or the PHP attributes `#[Fillable([...])]` / `#[Hidden([...])]` (User, Staff).
- `public $dontLog = [...]` keeps fields out of the audit log (e.g. `is_active`, `pin`, `password`).
- Enums live in `app/Enums` (`SuggestionStatus`, `SuggestionType`, `RewardActivityType`). Models cast to them.
- `Schema::defaultStringLength(191)` is set in `AppServiceProvider::boot()`.
- Auto codes come from the global helper `generateUniqueCode($name, Model::class, 'code')` in `app/Helpers.php`, which applies the Kerala district overrides (TVM, EKM, CLT…). Bus numbers go through `BusService::normalizeBusNumber()` / `formatBusNumber()` (`INDIAN_BUS_NUMBER_REGEX`).

### Transactions
- Wrap multi-row or multi-table writes in `DB::transaction(function () { ... })` inside the **Service**, as in `TransitRouteService::create/update/delete` and `RouteNodeService::create/update/delete`.
- `SuggestionService::reviewSuggestion` uses a manual `DB::beginTransaction / commit / rollBack`.
- **Route nodes are always written through `TransitRouteService::syncNodes($routeId, $originId, $destinationId, $nodes)`**, which:
  1. runs `validateNodePayload`: at least 2 nodes, `stop_sequence` continuous from 1, no duplicate stations, distance strictly increasing, first node = origin, last node = destination
  2. calls `RouteNodeRepository::shiftAllsequence` (adds 1000 to every `stop_sequence` to dodge the unique index)
  3. deletes nodes that are no longer present, then `upsertBatch`es the rest.
  To insert or move a stop, rebuild the full node array, shift the sequences, and call `syncNodes`.

### Raw SQL
- Trip search and listing in `TripRepository` use `DB::table('trips as ts')` joins on `route_nodes` (from/to), with **MySQL-only** `JSON_EXTRACT(days_of_week, '$[i]')`, `DAYOFWEEK(CURDATE())` and `GREATEST`. These queries won't run on SQLite. Tests that touch them need MySQL.
- `RewardRepository::leaderboard` aggregates with `SUM(points)` in a subquery.

### Audit log
- `ActivityLogObserver` is registered in `AppServiceProvider::boot()` for Staff, User, Role, Permission, State, District, City, Station, Bus, Operator, TransitRoute and Trip. It logs created, updated (diff of changed attributes) and deleted events to `activity_logs`, with the actor, IP and user agent.
- Register any new model in that `$models` array. For events the observer doesn't cover (e.g. bulk node sync), call `ActivityLogService::log($action, Model::class, $id, $changes)` by hand.

## Suggestion → approval → reward lifecycle
1. `POST /api/v1/suggestions` → `StoreSuggestionRequest`, whose per-type `withValidator` checks `proposed_data`.
2. `SuggestionService::submitSuggestion`: maps `Stop` → `RouteNode`, enriches `proposed_data` with display names (bus number normalisation, operator id, route names, stop sequence), validates route-stop insertions with `validateNodePayload`, rejects duplicates by querying the JSON columns (`proposed_data->field`), then saves the suggestion as **Pending**. Auto-approve is currently disabled.
3. Admin review (`admin/suggestions/{id}/review` or `backend/suggestions/{id}/review`) → `reviewSuggestion` (transaction):
   - **Approved** → `handleApproval` creates or updates the target. Routes go through `TransitRouteService`, trips through `TripService`, route nodes by shifting sequences and creating the node, and everything else through `Model::create`. It then calls `RewardService::rewardUser` (new_entry 10, update 7, verification 5; one reward per suggestion) and `TrustService::onSuggestionApproved` (+10 / +5 / +3).
   - **Rejected** → trust −5. **Flagged** → trust −10.

## Adding a new module: checklist
1. Migration (soft deletes + `is_active` if it's a domain entity, with indexes on FKs and filters)
2. Model (`$fillable`, `$casts`, `$dontLog`, relations), and add it to the observer list in `AppServiceProvider::boot()`
3. `Repositories/Interfaces/XRepositoryInterface` + `Repositories/Eloquent/XRepository` (paginate/find/create/update/delete), and **bind it** in `AppServiceProvider::register()`
4. `Services/XService` (validation rules beyond the form, normalisation, transactions)
5. `Http/Requests/StoreXRequest` + `UpdateXRequest`
6. `Http/Resources/XResource`
7. `Api/V1/XController` + routes in `api.php` (reads in the public or `auth:sanctum` group, writes in the `role:admin,staff` group)
8. Optional admin panel: `Backend/XController`, `resources/views/backend/x/{index,form}.blade.php`, route block in `backend.php`
9. Seeder, if reference data is needed (register it in `DatabaseSeeder`)

## Known gotchas (current code, not yet fixed)
- `BusRepository::paginate` search uses an ungrouped `orWhere`, so a search ignores the other filters. Wrap it in `where(fn($q) => ...)`.
- `ActivityLogService` checks only the `staff` and `web` guards, so writes made through Sanctum API requests are logged with a null actor.
- The `suggestions.admin_id` FK references `users`, but `Suggestion::admin()` is `belongsTo(Staff)`.
- `SuggestionService::submitSuggestion` sets `$data['type ']` (trailing space), so `type` falls back to the DB default `new_entry`.
- The `user_rewards.activity_type` enum is `new_entry, verification` only, but `RewardActivityType::Update` writes `update`. Approving an *update* suggestion will fail the insert.
- `User::getTotalPointsAttribute` runs a query on every access, so avoid it in loops.
- Admin datatables load at most 1000 rows client-side (no server-side paging).
- API and backend validation rules for the same entity differ (e.g. bus_number `max:5` in the backend vs the regex in the API).

# Yathra Backend — CLAUDE.md

Kerala bus-transit backend. **Laravel 13 / PHP 8.3 / MySQL**, Sanctum 4, yajra DataTables 13, Pest 4.

Two surfaces share the same Services:
- **JSON API** `/api/v1/*` for the mobile app (`yathra-app`): `routes/api.php`, `app/Http/Controllers/Api/V1/*`
- **Blade admin panel** `/backend/*`: `routes/backend.php` (required from `routes/web.php`), `app/Http/Controllers/Backend/*`, views in `resources/views/backend/*`

## Commands
- `composer setup`: install, generate a key, migrate
- `composer dev`: `artisan serve` + `queue:listen`, run together (the panel's JS and CSS in `public/backend` need no build)
- `php artisan migrate --seed`: seeders in `database/seeders` (roles/permissions → states → districts → cities → stations → routes → operators → buses → trips). The `dev` panel login and the test app user are created only when `APP_ENV=local`
- `composer test`: Pest on in-memory SQLite (`tests/Feature/ApiSecurityTest.php`, `AuthSecurityTest.php`, `AdminPanelTest.php`, `ActivityLogTest.php`, `OperatorManageTest.php`, `DepotManageTest.php`, `ChangePinTest.php`, `LocationImportTest.php`, `LocationNameTest.php`, `SuggestionSecurityTest.php`, `TripManagementTest.php`). Trip search tests need MySQL. **Never run tests with a cached config** (`bootstrap/cache/config.php` from `config:cache` / `optimize`): it ignores phpunit.xml and `RefreshDatabase` wipes the real DB. `tests/TestCase.php` aborts unless the connection is SQLite `:memory:`. Run `php artisan config:clear` first, or set `APP_CONFIG_CACHE` to a missing file for the test run.
- `vendor/bin/pint`: code style
- API collection: `Yathra_API.json`

## Request → response flow (API)

```
routes/api.php  (prefix v1)
  → global: SecurityHeaders, RecordRequestMetrics · api group: RequireAppKey (optional), HandleCors
  → middleware: throttle:api-*, auth:sanctum, abilities:staff, role:admin,staff (CheckRole) / permission:x (CheckPermission)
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
- Status codes: 201 on create, 404 not found, 401 not logged in / token expired, 403 not allowed, 422 validation, 429 rate limited, 500 (generic message when `APP_DEBUG=false`). `bootstrap/app.php` renders every API exception in this envelope.

### Conventions in the layers
- Controllers stay thin. List filters come from `$request->only([...])`, and the page size from `$request->perPage()` (macro in AppServiceProvider, clamps `?per_page` to 1..100). Never read `per_page` raw.
- **Not found**: the repository's `find/update` returns `null` and `delete` returns `false`. The controller maps that to `ApiResponse::error('X not found', null, 404)`. The code does not use `findOrFail`.
- **Business-rule errors**: the service throws `ValidationException::withMessages(['field' => ['msg']])`, which Laravel renders as 422.
- **Auth errors**: `UnauthorizedException` and `AuthenticationException` → 401; role/permission failures throw `AuthorizationException` → 403. All rendered as `ApiResponse::error` in `bootstrap/app.php`.
- Repositories own the query building (filters, `with()`, ordering, `paginate`). `update` returns `$model->fresh(relations)`.
- Services may read other models directly for cross-checks (e.g. `BusService::assertOperatorActive`) or resolve other services with `app(XService::class)`.
- Resources nest relations with `new XResource($this->whenLoaded('rel'))`.

### Route layout in `api.php`
1. Public: `stations.index`, `stations.show` (the app needs stop names after a refresh), `buses.index/show`, `trips`, `trips/{id}`, `trips/buses` (search), `routes/{route}/nodes`
2. `user/*`: phone + PIN auth. `staff/*`: email + password auth.
3. `auth:sanctum`: read endpoints for locations, operators and routes, `trips/active|today|day/{dayIndex}`, suggestions (user's own), rewards, trust
4. `fleet/*`: bus owner app (see "Bus owner app"), `fleet/depot/*`: KSRTC depots
5. `auth:sanctum` + `role:admin,staff`: all writes (`apiResource ... ->except(['index','show'])`), route nodes, `admin/suggestions/*`

Every group has a named `throttle:` limiter (see Security). `{id}` params use `->whereNumber()` so `trips/active` is not caught by the public `trips/{id}`.

## Admin panel flow (Blade + AJAX)
- `Backend\XController extends Controller` and reuses the **same Service** as the API.
- Validates inline with `$request->validate([...])`. These rules differ from the API FormRequests.
- **Panel access by role** (`role:` middleware in `routes/backend.php`; the sidebar's `visible` flags in `layouts/backend.blade.php` and the dashboard's `canSeeActivity` must match): Staff / Roles / Permissions, Customers, Activity Logs and System Health = `admin,developer`; transit data and the Suggestion Hub = `admin,developer,staff`; dashboard and profile = any staff login. A staff member with no role sees only the dashboard and profile. Put a new module inside the matching group.
- Standard route set per module (`routes/backend.php`, `auth:staff` session guard, names `backend.x.*`):
  `index` (view), `datatable`, `form/{id?}` (modal HTML), `store`, `update/{id}` (PUT), `toggle-status/{id}` (PATCH), `destroy/{id}`, plus `search` (select2) and `import` (preview page) and `import-commit` for locations (both run `validateImport`, via `Services/Concerns/ChecksImportRows`; the save re-checks the posted rows and saves all or nothing; a name already used under the same parent is refused: city + parent stop for stations, district for cities, state for districts (`StationService` and `CityService` check the same on create and update); `readCsv` accepts Excel's "CSV UTF-8").
- `datatable` does `DataTables::of($service->list($filters, 1000)->getCollection())`, with `addColumn` HTML for the status switch and action buttons, then `rawColumns`.
- Writes return `response()->json(['message' => '...'])`. The front end calls `CRUD.open(id)`, `CRUD.delete(id)` and `toggleActive(url)` (defined in `resources/views/layouts/backend.blade.php`).

## Admin UI (Berry template + `public/backend/css/admin.css`)
- **Colours match yathra-app** (Bootstrap blue + slate). Brand `--y-brand: #0d6efd` (app primary / PWA theme-color) is for **fills** (buttons, badges, focus rings); blue **text** uses `--y-brand-ink: #1d4ed8` (`#0d6efd` as text on a tint is only 4.14:1). Neutrals: text `#0f172a`, muted `#64748b`, surface `#f8fafc`, border `#e2e8f0`. Font: the system stack the app renders (`--y-font`). Tokens and every override live in `admin.css` (loaded last in `layouts/backend` and `layouts/backend-auth`; bump `?v=` after edits). It remaps `--bs-primary`, `.btn-primary`, `.text-primary` and the sidebar active colour, so use the normal Bootstrap `primary` classes and never hard-code a colour. Tones `y-tone-good|warn|bad|info|brand` are contrast-checked (≥ 4.5:1). A status is always **icon + word**, never colour alone (`<span class="y-pill y-tone-good"><i class="ti ti-circle-check"></i>Active</span>`). If yathra-app's palette changes, change the tokens here to match. The template's colour presets are **off** (no `preset_change()` / `data-pc-preset`, which would override these tokens on `<body>`); Bootstrap *secondary* is remapped to slate (the template made it purple). Header height is `--y-header-h: 60px` (template default 80px).
- **Icons/logo** (2026-12-27): the same mark as yathra-app. `public/favicon.ico` plus `public/img/` (`favicon.svg`, `favicon-16x16|32x32.png`, `apple-touch-icon.png`, `android-chrome-192|512.png`, `site.webmanifest`), and `img/logo.png` = icon + YATHRA wordmark (544×160, used on the login page and in `window.logoPaths`). Both layouts share the same icon `<link>` block with `?v=2`; bump it when the icons change.
- **Page header**: every list page starts with `<x-admin.page-head icon="bus" title="Buses" subtitle="One plain sentence.">…action buttons / filter selects…</x-admin.page-head>` (`resources/views/components/admin/page-head.blade.php`). The `<title>` and breadcrumb come from `@section('title')` (optional `@section('crumb_section')`).
- **Sidebar**: the `$nav` array at the top of `layouts/backend.blade.php` (sections Transit data / Community / Administration). Each item has `route`, `match` patterns (`Str::is` on the route name, which drives the active state and open submenu), optional `badge`, `visible`. Add new pages there.
- **Alerts look like yathra-app**: confirms use `await YDialog.confirm({ title, message, confirmText, tone: 'bad'|'warn'|'brand', icon })` from `crud.js` (resolves true/false; focus starts on Cancel for `bad`; text set with `textContent`). Never use the browser's `confirm()`/`alert()`. Toasts stay `toastr.success|error|warning|info(...)`, restyled in `admin.css` ("Alerts" block) as the app's dark toast with a Tabler icon.
- **Third-party JS/CSS is self-hosted, never from a CDN**: `public/backend/vendor/<lib>-<version>/` (jQuery 3.6.0, jQuery UI 1.13.2 (route editor sortable), DataTables 1.13.6, toastr 2.1.4, Choices 11.2.4). To upgrade, download the pinned version into a new folder and change the path in `layouts/backend.blade.php`.
- **Icons: Tabler 1.41.1 only.** Many newer names (`api`, `layout-dashboard`, `*-filled`, `inbox-off`…) render blank. Check first: `grep "\.ti-NAME:before" public/backend/fonts/tabler-icons.min.css`.
- **Shared data**: a View composer in `AppServiceProvider` gives `$pendingSuggestions` (cached 60 s, key `backend:pending-suggestions`) to the layout, dashboard and Suggestion Hub.
- **Form modal**: one shared `#crudModal`. Default size is Bootstrap md (500px) with **one field per row** (`col-12`) in `form.blade.php`. Wide editors pass a size (`CRUD.setResource('trips', 'xl')`; activity-log details also open at xl). Operators open at `lg` with two columns: details on the left, the Yathra Fleet owner login in a `.y-form-panel` on the right. Modal titles use the singular label from `Y_RESOURCE_LABELS` in crud.js ("Edit operator", "Add bus"); add new resources there. **Transit routes use a full-page editor instead** (`transit-routes/create`, `transit-routes/{id}/edit` → `backend/routes/editor.blade.php`, sticky `.y-form-actions` save bar; store/update flash a message and return `redirect`). "Import stops" in the editor uses `transit-routes/search?q=&exclude=` (Choices `{value,label}`) and `transit-routes/{id}/stops`; the browser reverses/rebases distances, nothing is saved until Save. List edit links: `CRUD.columnActions("/backend/x/:id/edit")`.
- **Datatable cells**: `crud.js` `columnToggleStatus` (pill button) and `columnActions` (icon buttons). Controller-built action buttons use `btn-light-primary|danger|success` with `title` + `aria-label`.
- **Suggestion Hub** (`backend/suggestions`): a queue on the left, the detail on the right. `suggestions/list` returns JSON `{html, next_cursor, counts, total}`: rows from `partials/list_card` (rows only), cursor-paged 30 at a time (infinite scroll), filters `status`, `type`, `sort`, `search` (`#id`, user name/phone, or text in `proposed_data`; `SuggestionRepository::queue/statusCounts`). Pending is oldest first by default. Filters and the open item live in the URL. `review` returns `next_id` and the page opens the next item by itself. Keys: J/K or arrow keys to move, A/R/F to approve/reject/flag, X to select, / to search, ? for help. `suggestions/bulk-review` does **reject or flag only** (max 100 ids, each in its own locked transaction, processed ones reported as skipped); approve stays one at a time because it writes real data. Both clear the `backend:pending-suggestions` cache. No external avatar service (initials only). The detail card masks the phone (`SecurityEventService::mask`); "Show" calls `suggestions/{id}/phone`, which writes a `viewed_phone` activity-log row. Possible duplicates show only while Pending; a decided item shows who decided, when, the note, and (approved) a link to the record it created.
- **Customers** (`backend/customers`, `CustomerController`, admin + developer): app users. Server-side DataTables (`DataTables::eloquent`, filters `status` active/blocked/locked, `trust`, `owners`; search = name or phone digits) that sends only listed keys (`->only([...])`), phone always masked. Detail page `customers/{id}`: profile, suggestion counts by status, reward points, last seen (`MAX(personal_access_tokens.last_used_at)`), fleet operator, last 20 suggestions linking to the hub. `customers/{id}/phone` reveals and logs `viewed_phone`. `UserAdminService`: `block` = `is_active=false` + delete all tokens (app routes do not re-check `is_active`, so revoking is what signs them out), `unblock`, `clearLock` (`login_attempts=0`); each writes its own activity-log row because those columns are in `User::$dontLog`. PIN reset stays on `php artisan user:reset-pin`.
- **Operator page** (`backend/operators/{id}`, `OperatorPageController` reads + `OperatorManageController` writes, transit-data roles; owner-login routes also `role:admin,developer`): header with status/edit/switch-off, tabs (hash in the URL; panes load on first open): Overview (tiles + "Needs attention" from `Fleet\DashboardService::get`, depots for Government), Owner login, Buses (server-side DataTable, crew per bus, move out), Crew and Papers (add/edit/remove through `Fleet\CrewService` / `Fleet\DocumentService`, same rules as the Fleet requests, scoped to the operator so another operator's id = 404; crew phones masked, edit keeps the phone unless a new one is typed), Service log and Money (read-only). Forms are built in the page script (`FORMS`) inside `#opModal`; choices come from `operators/{id}/options`.
- **New operator page** (`backend/operators/create`, POST `operators/create`): details + owner login (later / new / link) + buses, in one transaction, then opens the operator page (PIN dialog first if a login was made). The list's Add button goes here; Edit still uses the lg modal.
- **Moving buses** (`OperatorBusService::move`): the bus keeps its trips; its home depot is cleared; the old operator's crew is taken off it and its upcoming replacement-bus days are deleted; its papers, services and money stay with the old operator. Refused for a switched-off target and for buses in depot planning (a schedule's usual bus, or depot trips). Bus picker: `operators/bus-candidates?q=&operator_id=` (Choices multi-select, warns about buses of operators that have an owner). Deleting an operator is refused while it still has buses.
- **Change bus** (bus timetable `backend/trips?bus_id=`, not for Government buses): "Change bus…" in the header or the row button moves picked weekly trips to another active bus of the **same operator** (`TripBusService::change`, `trips/bus/{busId}/other-buses`, `POST trips/change-bus`). Each trip goes through `TripService::update`, so a duplicate or overlap on the new bus skips that trip (listed in the answer; 422 when none moved). Depot/schedule trips are skipped. Upcoming replacement days where the new bus was the replacement are deleted; the Trip observer logs `bus_id` old → new.
- **Removed buses & trips** (`backend/removed`, `RemovedController` + `RestoreService`, transit-data roles, sidebar Fleet → Removed): the only way back for something a fleet owner or staff removed (soft delete). Two server-side DataTables over `onlyTrashed()` with an operator filter; "removed by" = actor of the latest `deleted` activity-log row. `restoreBus` refuses an inactive/missing operator, restores the bus plus the trips removed **with** it (trashed trips whose `deleted_at` is within ±`RestoreService::WINDOW_SECONDS` (10 s) of the bus's, since `FleetBusService::delete` runs in one transaction) and skips any that clash (`existsDuplicate` / `hasOverlap`, listed in the message). `restoreTrip` refuses while its bus is removed or when it clashes. Crew assignments and deleted substitutions are **not** restored. Each restore writes a `restored` activity-log row.
- **Dashboard** (`DashboardController`): work-to-do cards, network counts (one `COUNT/SUM(is_active)` query per table), last 8 activity-log rows (`ActivityLog::actor()` morphTo), all cached 60 s under `backend:dashboard`. Health card from `MonitoringService::report('24h')` only for admin/developer.
- Tests: `tests/Feature/AdminPanelTest.php` renders every list page and the dashboard. Add new pages to its dataset.

## Auth
| Actor | Model / table | Login | Guard |
|---|---|---|---|
| Mobile user | `User` / `users` | phone + 4-digit PIN (`pin` has a `hashed` cast) | Sanctum token (`auth:sanctum`) |
| KSRTC depot staff (yathra-fleat) | `User` with `depot_id` | phone + PIN at `fleet/login` | Sanctum token with the `fleet` ability |
| Bus owner (yathra-fleat) | `User` with `operator_id` | phone + PIN at `fleet/login` | Sanctum token with the `fleet` ability |
| Staff (API) | `Staff` / `staffs` | email + password | Sanctum token |
| Staff (panel) | `Staff` | email + password | session guard `staff` (`config/auth.php`) |

- Login throttle: 5 failed attempts lock the account for 15 minutes (`login_attempts`, `last_login_attempt`).
- Login and PIN reset routes also have a per-IP `throttle` with its own prefix per purpose.
- Staff accounts are created only in the admin panel. There is no public staff registration.
- PIN reset by OTP is **off** (`auth.pin_reset_otp_enabled`, 503 from `EnsurePinResetOtpEnabled`) until SMS sending exists. Never return the OTP in a response. Support resets PINs with `php artisan user:reset-pin {phone}` after a WhatsApp request from the registered number.
- OTP flow when enabled: `OtpService` → `otp_verifications` (`request-pin-reset-otp` → `verify-otp` → `reset-pin`). The OTP is required and works once.
- RBAC: `roles`, `permissions`, `role_permission`, `staff_role`. `Staff::hasRole()` and `hasPermission()` back the `role:` and `permission:` middleware aliases. **Only `Staff` has these methods.** The middleware refuses (403) anything that is not an active `Staff` whose token has the `staff` ability (session logins always pass).
- Suggestion endpoints call `SuggestionService::validateUser($request)` to make sure the caller is a `User`.

## Database handling

### Schema (migrations in `database/migrations`, all dated 2026_03_*)
- **Locations**: `states` → `districts` → `cities` → `stations` (`parent_id` self-FK, `type` Hub/Stop/Terminal, `lat`/`long`, unique `(city_id, parent_id, name)`)
- **Routes**: the `routes` table is used by the **`TransitRoute`** model (origin_id/destination_id → stations, `path_signature` variant, `distance`, unique `(origin, destination, path_signature)`).
  `route_nodes`: `route_id`, `station_id`, `stop_sequence`, `distance_from_origin`, unique `(route_id, stop_sequence)` and `(route_id, station_id)`.
- **Fleet**: `operators` (type Government/Private/Contract Carriage) → `buses` (`bus_number` + normalised `bus_number_code`, both unique) → `trips` (`bus_id`, `route_id`, `departure_time`, `arrival_time`, `days_of_week` JSON array of 7 flags, status Active/Cancelled/Delayed)
- **Bus owners** (2026_12_27): `users.operator_id` (not fillable), `crew_members` (`operator_id`, `role` Driver/Conductor/Cleaner, `bus_id`), `trip_substitutions` (`trip_id`, `substitute_bus_id`, `date`, unique `(trip_id, date)`). Also `trip_day_statuses` (Cancelled/Late for one trip on one date), `fleet_documents` (papers of a bus or licence of a driver), `bus_services` (model `BusServiceRecord`; `App\Services\BusService` already has the short name), `fleet_entries` (collection and expenses; a service cost is an entry too).
- **Crowdsourcing**: `suggestions` (polymorphic `suggestable_type/id`, `proposed_for`, JSON `proposed_data`, `status` enum class, `type`) → `user_rewards` (`source_id` unique FK to suggestions). Trust lives on `users.trust_score` / `trust_level` (low <50, medium 50–149, high ≥150).
- **System**: `activity_logs`, `otp_verifications` (+`attempts`), `personal_access_tokens`, monitoring `api_request_logs` / `security_events` / `slow_queries` (no updated_at, 30-day retention), plus the `sessions`, `cache` and `jobs` tables (session, cache and queue all use the **database** driver).

### Model conventions
- `SoftDeletes` on most domain models, plus an `is_active` boolean toggled by `toggle-status`.
- Mass assignment uses either `$fillable` or the PHP attributes `#[Fillable([...])]` / `#[Hidden([...])]` (User, Staff).
- `public $dontLog = [...]` keeps fields out of the audit log (e.g. `is_active`, `pin`, `password`).
- Enums live in `app/Enums` (`SuggestionStatus`, `SuggestionType`, `RewardActivityType`). Models cast to them.
- `Schema::defaultStringLength(191)` is set in `AppServiceProvider::boot()`.
- `getKeralaDistricts()` in `app/Helpers.php` lists the Kerala districts and their codes (TVM, EKM, CLT…), used by `DistrictSeeder`. Bus numbers go through `BusService::normalizeBusNumber()` / `formatBusNumber()` (`INDIAN_BUS_NUMBER_REGEX`).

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
- Register any new model in that `$models` array. For events the observer doesn't cover (e.g. bulk node sync), call `ActivityLogService::log($action, Model::class, $id, $changes)` by hand (optional named args `subject:` = the record, `actor:` = who, when nobody is authenticated yet, as at sign-in).
- **Each row also keeps** (2026-12-28): `actor_label` / `subject_label` = names at the time (they survive deletes; built by `App\Support\ActivityLogFormatter`; phones only masked), `source` (`panel` | `app` | `fleet` | `staff_api` | `console` | `system`, from the URL; no route = `console`), `request_id` (one uuid per request or artisan command, kept on the request object: a fleet bus removal and its trips share one), `method` + `route` (route pattern, or `artisan <command>`). Never put request bodies there.
- `is_active` / `is_public` changes **are** logged (removed from `$dontLog`), except on User, where block/unblock write their own rows. Sign-ins: `signed_in` / `signed_out` for panel staff, staff API and Yathra Fleet; passenger app sign-ins are not logged.
- Labels for a new model: add a case to `ActivityLogFormatter::subjectLabel` (default = `name`/`title`/`email`), its friendly type to `TYPES`, a custom action's words/icon/tone to `ACTIONS`, and a foreign key to `REFERENCES` so the detail view shows the name.
- Panel page `backend/activity-logs` (admin + developer, read-only): server-side DataTables with filters `from`/`to`, `actor` (`staff:ID` | `user:ID` | `none`), `source`, `action`, `type` (short class name) + `record` (id), `ip`, `request`; search = name text, an IP, or `#id`. Filters live in the URL so a link reproduces a view. Detail modal: one-sentence summary, fields before/after with ids resolved to names, "Done in the same action", and links to the record's history / everything by this person / this IP. Customers detail links to "Activity" and "Account history".
- Kept `security.activity_logs.retention_days` (365, `ACTIVITY_LOG_RETENTION_DAYS`), pruned by the 03:00 `model:prune`. Rows from before 2026-12-28 have no names or source: `php artisan activity-logs:backfill-labels` (`--dry-run` to count) names them from the record or the stored attributes.

## Suggestion → approval → reward lifecycle
Users can only suggest **new** entries (Bus, Station = "Stop", Route, Trip, Stop = "Route Stop"). Hardened 2026-12-27; tests in `tests/Feature/SuggestionSecurityTest.php`.
1. `POST /api/v1/suggestions` → `StoreSuggestionRequest`: accepts only `suggestable_type` + `proposed_data` (`type`/`suggestable_id` are ignored). Strict Laravel rules per type on `proposed_data.*` (integers + `exists` on active rows, string lengths, `date_format:H:i`, 7 days of 0/1, origin ≠ destination, positive distances, `before_node_id` must be on the chosen route, bus-number regex). "Already exists" checks run in `after()` only when the rules passed (bus by `bus_number_code`, so spacing doesn't matter; an active operator must exist for the bus type). Missing or array fields are a 422, never a 500.
2. `SuggestionService::submitSuggestion`: keeps only `ALLOWED_KEYS` per type (extra keys such as `is_active`, `parent_id`, `nodes` are dropped), casts ids to int, adds display names, checks a route stop fits (`buildNodesWithStop` → `validateNodePayload`), refuses a copy of a **Pending/Approved** suggestion (a rejected one doesn't block), and saves it as Pending with `type = new_entry`, `suggestable_id = null`. Auto-approve is off.
3. Admin review (`admin/suggestions/{id}/review` or `backend/suggestions/{id}/review`) → `reviewSuggestion`: one transaction with the suggestion row locked (`lockForUpdate`), so it can be processed once. `admin_id` = the staff id (FK → `staffs`).
   - **Approved** → `handleApproval` writes explicit columns only: Bus via `BusService::create` (category from `bus_category`, 40 seats, active operator), Station via `Station::create` (code left null), Route via `TransitRouteService::create`, Route Stop by rebuilding the node list and `syncNodes` (re-checked against the route as it is now), Trip via `TripService::create`. The new record's id is saved in the suggestion's `suggestable_id`. Any failure rolls everything back and the admin sees the message. Then `RewardService::rewardUser` (10 points, one reward per suggestion via unique `source_id`) and `TrustService::onSuggestionApproved` (+10). Non-new_entry suggestions are refused.
   - **Rejected** → trust −5. **Flagged** → trust −10. Trust never drops below 0.
4. Leaderboards (`rewards/leaderboard`, `trust/leaderboard`): `{ top: [...], me }`, rows `{ rank, name, score, is_me }`, `limit` clamped 1–50, active users only. **Never return phone numbers**; names are shortened ("Asha M.", `LeaderboardResource::displayName`).

## Security (all settings in `config/security.php` + `config/cors.php`, env names in `.env.example`)
- **Staff password change** (own or by an admin): `Staff::booted` deletes the API tokens, `auth.session` on every panel route signs out the other browsers. New panel route groups need `['auth:staff', 'auth.session']`.
- **Tokens**: user login → `createToken('user_app', ['user'], +30 days)`; owner login → `fleet_app` / `['fleet']`; login and logout touch **only that app's tokens**, PIN reset revokes all; staff API login → `['staff']`, +12 h. Old tokens are revoked **only after** the PIN/password is proven (a wrong guess must never log the real person out). Login checks: exists → not locked (5 fails / 15 min) → password → `is_active`. One generic error for all failures. Panel login (`sessionLogin`) uses the same checks.
- **Rate limits** (named limiters in `AppServiceProvider::configureRateLimiting`, read config per request): `api-public` 600/min per IP and `app-login` (user + fleet login) 10/min per phone + 30/min per IP (mobile networks share IPs), `api-read` 120/min, `api-write` 30/min, `api-suggestions` 10/hour (per user, else IP), `api-register` 5/min, `panel-login` 5/min per email+IP; plus the literal login/PIN-reset throttles. A new route **must** sit in a throttled group.
- **CORS**: only `CORS_ALLOWED_ORIGINS`; no credentials (Bearer tokens). **App key**: `RequireAppKey` checks `X-App-Key` against `API_APP_KEYS` only when `API_APP_KEY_REQUIRED=true` (403 otherwise; public in the web app, so a bot filter, not auth).
- **Headers**: `SecurityHeaders` (nosniff, frame options, referrer, permissions policy, API CSP `default-src 'none'`, `no-store` for token requests, HSTS when `FORCE_HTTPS`).
- **Data**: OTPs stored as HMAC-SHA256 (`OtpService`, plain code only on `$verification->plainOtp`), 5 wrong guesses destroy it; PIN-reset request answers the same for unknown phones. `ActivityLogService::sanitize()` drops `security.never_log` keys (password, pin, otp, token…) and masks `security.mask_in_logs` (phone) at any depth; actor = panel staff or the Sanctum user. `SecurityEventService::mask()` for any phone/email shown in admin. Suggestions keep only `SuggestionService::ALLOWED_KEYS`, and approvals write explicit columns. Search filters are grouped in `where(fn…)` and must accept only scalars. Operator contact details (phone, email, address) go to app users only when the operator's `is_public` ("Show contact details in the app") is on; `OperatorResource` returns `null` otherwise, also where buses/trips nest the operator. Staff always see them.

## Bus owner app (`/api/v1/fleet/*`, client: `../yathra-fleat`)
- Code: `Controllers/Api/V1/Fleet`, `Services/Fleet`, `Requests/Fleet`, `Resources/Fleet`. Tests: `tests/Feature/FleetApiTest.php`.
- **Access**: `login`, `logout` and `me` work for any active user (`me.operator` is null while waiting for approval). Everything else needs the `fleet` middleware (`EnsureFleetOwner`: active user, `fleet` ability, linked to an active operator; otherwise 403).
- **Scoping**: always query by the owner's `operator_id`, never take it from the request. Another operator's record answers 404.
- **Linking**: admin panel → Operators → open an operator → Owner login (or the edit modal's "Owner login phone"; both end in `OperatorService::setOwner`). Sign-up does not verify phones, so call the owner first. Government operators and the shared "Private" operator are refused (`OperatorService::ownerBlockedReason`); give each owner their own operator and move their buses to it. Unlinking revokes their fleet tokens.
- **Creating a login in the panel** (`OperatorAccountService`, admin + developer only): `createOwner` makes the `User` with a random 6-digit PIN, `resetPin` makes a new one and revokes all that user's tokens. The PIN is returned **once** in that JSON response (`Cache-Control: no-store`) and shown in a dialog; it is never stored in plain text, flashed to the session or logged. Actions log `owner_created`, `owner_linked`, `owner_unlinked`, `reset_pin`. Owners change it themselves in Yathra Fleet → More → Change PIN (`POST fleet/change-pin`, `UserAuthService::changePin`, `Fleet\ChangePinRequest`): current PIN required (a wrong one counts towards the 5-try sign-in lock), easy PINs refused, all other tokens of the account revoked, `throttle:5,1,fleet-change-pin`, logs `changed_pin`.
- **Changes for one day** (replacement, cancelled, late): the weekly trip itself stays unchanged. Refused once the trip is over, or when the replacement bus is busy then (`FleetDayService`). `GET day?date=` lists a day's trips; `PUT|DELETE trips/{id}/day-status`.
- **Passengers see them**: `TripDayService::apply()` adds `today` (null, or `{status, delay_minutes, replacement_bus}`) to the public trip endpoints. Never add the owner's reason or the crew there. Weekly status `Delayed` still counts as running in public queries.
- **Papers** `documents` (warning 30 days before the end), **service log** `services` (warning 7 days before `next_due_on`), **money** `money?month=` + `entries`. A service cost creates its own "Service" entry, which is changed only through the service log.
- **Dashboard**: today's numbers, `month` (income, expense, profit of this month) and `attention`: no_driver, papers_expired, papers_ending, service_due, collection_missing.
- Lists are paged (`per_page`, the app asks for 10) and need a unique last sort column (`id`), or rows repeat while scrolling. `buses?free_for_trip=ID&date=` lists only buses that can replace that trip's bus; `crew?driver=1|0&is_active=1` filters staff. `search` works on buses and crew; do not use `normalizeBusNumber` for it, it rejects partial numbers.
- **Removing a bus** also removes its trips and frees its crew; adding the same number again restores it for the same operator, but **not** its trips. To get the trips back too, an admin uses the panel's Removed page (see "Removed buses & trips").
- What passengers see is decided only by `Trip::scopeForPassengers()` (trip, route, bus, depot and operator switched on and not removed; season not over). The raw searches in `TripRepository` and the public `GET /trips` and `GET /trips/{id}` all use it; do not repeat its checks there. Public `GET /stations` and `GET /buses` list only active ones.
- Running days are filtered in PHP (`JSON_EXTRACT` does not run in the SQLite tests).

## KSRTC depots (`/api/v1/fleet/depot/*`, client: `../yathra-fleat`)
- **People manage schedules, passengers see trips.** A `DepotSchedule` = all trips one bus runs in a day + service type + when it runs + optional usual bus. Its trips (`trips.schedule_id`) hold a copy of all that, written only by `ScheduleService`; `TripService::update/delete` refuse them otherwise. A trip may have no bus (`bus_id` null, `depot_id` set; every trip has at least one of them), so always use left joins and null checks for `trip.bus`.
- **Schedule form** (`SaveScheduleRequest`, same for app and panel): the whole list of trips is sent each time (rows with `id` are updated, missing ones removed). `ScheduleService::draft` makes the up and down trips from first departure, length, wait and count. Trips of one schedule cannot overlap. `adopt` moves the trips a Government bus already has into a depot ("Move to a depot" on its trips page).
- **One day**: `DepotDayService` sets or removes the bus of a schedule (from one trip on after a breakdown) and cancels or restores its day; late and cancelled for a single trip go through `DayStatusService`.
- **When a trip runs**: only `Trip::runsOn($date)` decides (never the weekday alone): a day off in `trip_dates` (`runs=0`) → no; a picked date (`runs=1`) → yes; else inside `starts_on`–`ends_on` and on that weekday. `plan()` = `week` | `season` | `dates`; trips on picked dates have seven zero weekdays. Passengers get `is_running_today`, `season`, `starts_on`, `ends_on`, `only_on` from `TripDayService`.
- **Without a bus** the API fills `bus_name` ("KSRTC Fast Passenger", `Trip::serviceName`). Today's bus is a `trip_substitutions` row with the reason `DepotDayService::TODAYS_BUS`; a typed unknown number becomes a bus of the depot's operator.
- **Access**: `users.depot_id` (not fillable; such users have no `operator_id`), middleware `depot` (`EnsureDepotStaff`). `FleetScope::owner()/depot()` limits the shared Fleet services. Staff see every Government trip passing the depot's station or its child stops, and change only trips of their depot (404 for others). Owner endpoints refuse them.
- **Panel**: Fleet → Depots (`DepotController`, `DepotService`; staff phones one per line, taking one out signs that person out). Each depot has a page `backend/depots/{id}` (`DepotPageController` reads + `DepotManageController` writes): Overview, Staff logins (create with a generated 6-digit PIN shown once, link an existing account, Reset PIN, remove; admin + developer only, all through `DepotAccountService` → `DepotService::setStaff`; logs `depot_staff_created|linked|removed`, `reset_pin`), Buses (home buses), Schedules (read-only list + link). New depot page `backend/depots/create` (details + staff rows + buses, one transaction, PINs shown once). The list's Add goes there; Edit keeps the lg modal. Schedules at `backend/schedules?depot_id=` (`ScheduleController`). The trip form of a bus has no depot fields; trips that belong to a schedule only link to it there.
- **Home depot** `buses.depot_id` (nullable, 2026-12-28): set only by `DepotBusService` (assign: buses of the depot's own operator only, a bus at another depot moves; remove = null). `BusService::update` clears it when the operator changes. It does not limit anything: depot staff may still use any bus of the operator for a day, but `GET fleet/depot/buses` lists home buses first (`FleetBusService::list` filter `depot_first`, set only by `DepotDayService`), and a typed new number becomes a home bus of that depot (an existing bus keeps its depot). Not in `FleetBusResource`.
- Not built: night services (arrival after midnight), duty charts, tickets. Tests: `tests/Feature/DepotApiTest.php`, `DepotManageTest.php`; the passenger searches use MySQL time functions, which `mysqlTimeFunctions()` in `TripManagementTest.php` adds to SQLite.

## System Health dashboard (`/backend/monitoring`, `role:admin,developer`; sidebar link shown only to those roles)
- `RecordRequestMetrics` (global, `terminate()` = after the response is sent) writes one `api_request_logs` row per API call: **route pattern only** (`api/v1/buses/{bus}`), status, ms, query count/ms, actor, IP. `DB::listen` → `RequestMetrics` singleton; queries ≥ `MONITORING_SLOW_QUERY_MS` go to `slow_queries` (SQL with `?`, never bindings). Monitoring errors are logged, never thrown.
- `SecurityEventService::record($type, $identifier, $meta, $dedupeSeconds)` → `security_events` (failed_login, account_locked, rate_limited, unauthenticated, forbidden, invalid_app_key, otp_failed, inactive_account_login; labels in `LABELS`). Flood-prone types dedupe per IP via `Cache::add`.
- `MonitoringService::report($range)` (24h/7d/30d, cached 60 s) builds verdicts (thresholds as class constants), timeline, slowest/failing endpoints, security, DB (MySQL `information_schema` sizes) and usage; `bucketExpr()` handles mysql/sqlite/pgsql. View: `resources/views/backend/monitoring/index.blade.php` (ApexCharts from `public/backend/js/plugins`, status badges = icon + word).
- Retention: `ApiRequestLog`, `SecurityEvent`, `SlowQuery`, `OtpVerification` (30 days) and `ActivityLog` (365 days) are `MassPrunable`; `routes/console.php` schedules `model:prune` 03:00 and `sanctum:prune-expired` 03:15. **Needs the server cron** `* * * * * php artisan schedule:run`.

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
- `User::getTotalPointsAttribute` runs a query on every access, so avoid it in loops.
- Admin datatables load at most 1000 rows client-side (no server-side paging).
- API and backend validation rules for the same entity differ (e.g. bus_number `max:5` in the backend vs the regex in the API).

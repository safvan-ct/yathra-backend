<!doctype html>
<html lang="en">

<head>
    <title>@hasSection('title')@yield('title') · @endif{{ config('app.name') }} Admin</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="48x48">
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/favicon.svg') }}?v=2">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('img/favicon-32x32.png') }}?v=2">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('img/favicon-16x16.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png') }}?v=2">
    <link rel="manifest" href="{{ asset('img/site.webmanifest') }}?v=2">
    <meta name="theme-color" content="#0d6efd">
    <link rel="stylesheet" href="{{ asset('backend/fonts/phosphor/duotone/style.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/fonts/tabler-icons.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/fonts/feather.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/fonts/fontawesome.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/fonts/material.css') }}" />

    <link rel="stylesheet" href="{{ asset('backend/css/style.css') }}" id="main-style-link" />
    <link rel="stylesheet" href="{{ asset('backend/css/style-preset.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/css/custom.css') }}" />

    <link rel="stylesheet" href="{{ asset('backend/vendor/datatables-1.13.6/dataTables.bootstrap5.min.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/vendor/toastr-2.1.4/toastr.min.css') }}">
    <link rel="stylesheet" href="{{ asset('backend/vendor/choices-11.2.4/choices.min.css') }}">

    <style>
        .choices__list--dropdown,
        .choices__list[aria-expanded] {
            z-index: 9999 !important;
        }

        .choices.is-focused .choices__inner,
        .choices.is-open .choices__inner {
            box-shadow: none !important;
        }

        /* DataTable Control Alignment */
        .selectFilter {
            margin-bottom: 0 !important;
            vertical-align: middle;
        }

        .dataTables_filter {
            margin-bottom: 0 !important;
        }

        .dataTables_filter label {
            margin-bottom: 0 !important;
            display: flex !important;
            align-items: center;
            gap: 5px;
        }

        .choices {
            margin-bottom: 0 !important;
            min-width: 200px;
        }

        .choices__inner {
            min-height: 38px !important;
            padding: 4px 10px !important;
            background: #fff !important;
            border-radius: 8px !important;
            border: 1px solid #dee2e6 !important;
        }
    </style>

    {{-- Yathra admin theme: must stay after every other stylesheet --}}
    <link rel="stylesheet" href="{{ asset('backend/css/admin.css') }}?v=18" />

    @stack('styles')
</head>

<body>
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>

    @php
        // Sidebar defined once: drives active states, open submenus and the header breadcrumb.
        // Icons must exist in Tabler 1.41 (public/backend/fonts/tabler-icons.min.css).
        $staffUser  = auth('staff')->user();
        // Must match the role: middleware in routes/backend.php.
        $roleNames  = $staffUser?->roles->pluck('name') ?? collect();
        $canMonitor = $roleNames->intersect(['admin', 'developer'])->isNotEmpty();
        $canData    = $roleNames->intersect(['admin', 'developer', 'staff'])->isNotEmpty();
        $canManageStaff = $roleNames->intersect(['admin', 'developer'])->isNotEmpty();
        $current    = Route::currentRouteName();
        $is         = fn ($patterns) => collect((array) $patterns)->contains(fn ($p) => Str::is($p, $current));

        $nav = [
            ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'backend.dashboard', 'match' => 'backend.dashboard'],

            ['caption' => 'Transit data'],
            ['label' => 'Locations', 'icon' => 'map-pin', 'visible' => $canData, 'children' => [
                ['label' => 'States', 'route' => 'backend.states.index', 'match' => 'backend.states.*'],
                ['label' => 'Districts', 'route' => 'backend.districts.index', 'match' => 'backend.districts.*'],
                ['label' => 'Cities', 'route' => 'backend.cities.index', 'match' => 'backend.cities.*'],
                ['label' => 'Stations', 'route' => 'backend.stations.index', 'match' => 'backend.stations.*'],
            ]],
            ['label' => 'Transit Routes', 'icon' => 'route', 'route' => 'backend.transit-routes.index', 'match' => 'backend.transit-routes.*', 'visible' => $canData],
            ['label' => 'Fleet', 'icon' => 'bus', 'visible' => $canData, 'children' => [
                ['label' => 'Operators', 'route' => 'backend.operators.index', 'match' => 'backend.operators.*'],
                ['label' => 'Depots', 'route' => 'backend.depots.index', 'match' => ['backend.depots.*', 'backend.schedules.*']],
                ['label' => 'Buses & Trips', 'route' => 'backend.buses.index', 'match' => ['backend.buses.*', 'backend.trips.*']],
                ['label' => 'Removed', 'route' => 'backend.removed.index', 'match' => 'backend.removed.*'],
            ]],

            ['caption' => 'Community'],
            ['label' => 'Suggestion Hub', 'icon' => 'message-2', 'route' => 'backend.suggestions.index', 'match' => 'backend.suggestions.*',
                'badge' => $pendingSuggestions ?? 0, 'badge_title' => 'Suggestions waiting for review', 'visible' => $canData],
            ['label' => 'Customers', 'icon' => 'user', 'route' => 'backend.customers.index', 'match' => 'backend.customers.*', 'visible' => $canMonitor],

            ['caption' => 'Administration'],
            ['label' => 'Staff & Access', 'icon' => 'users', 'visible' => $canManageStaff, 'children' => [
                ['label' => 'Staff', 'route' => 'backend.staffs.index', 'match' => 'backend.staffs.*'],
                ['label' => 'Roles', 'route' => 'backend.roles.index', 'match' => 'backend.roles.*'],
                ['label' => 'Permissions', 'route' => 'backend.permissions.index', 'match' => 'backend.permissions.*'],
            ]],
            ['label' => 'Activity Logs', 'icon' => 'history', 'route' => 'backend.activity-logs.index', 'match' => 'backend.activity-logs.*', 'visible' => $canMonitor],
            ['label' => 'System Health', 'icon' => 'activity', 'route' => 'backend.monitoring.index', 'match' => 'backend.monitoring.*', 'visible' => $canMonitor],
        ];

        // Drop links this staff member cannot open, then captions left with no links under them.
        $nav = array_values(array_filter($nav, fn ($i) => $i['visible'] ?? true));
        $nav = array_values(array_filter($nav, fn ($i, $k) => ! isset($i['caption']) || (isset($nav[$k + 1]) && ! isset($nav[$k + 1]['caption'])), ARRAY_FILTER_USE_BOTH));

        // Breadcrumb: section caption + page label of the active item.
        $crumbSection = 'Overview';
        $crumbTitle   = 'Dashboard';
        $section      = 'Overview';
        foreach ($nav as $item) {
            if (isset($item['caption'])) { $section = $item['caption']; continue; }
            foreach ($item['children'] ?? [$item] as $leaf) {
                if (isset($leaf['match']) && $is($leaf['match'])) {
                    $crumbSection = isset($item['children']) ? $section . ' · ' . $item['label'] : $section;
                    $crumbTitle   = $leaf['label'];
                }
            }
        }
        if ($current === 'backend.profile.edit') { $crumbSection = 'Account'; $crumbTitle = 'Account settings'; }

        $initials = collect(explode(' ', trim($staffUser?->name ?? '?')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
        $roleText = $staffUser?->roles->map(fn ($r) => $r->display_name ?: $r->name)->join(', ') ?: 'No role assigned';
    @endphp

    <nav class="pc-sidebar" aria-label="Main navigation">
        <div class="navbar-wrapper">
            <div class="m-header d-flex align-items-center px-4">
                <a href="{{ route('backend.dashboard') }}" class="y-brand">
                    <span class="y-brand-mark" aria-hidden="true"><i class="ti ti-bus"></i></span>
                    <span class="y-brand-name">{{ config('app.name') }}</span>
                    <span class="y-brand-tag">Admin</span>
                </a>
            </div>

            <div class="navbar-content">
                <ul class="pc-navbar">
                    @foreach ($nav as $item)
                        @if (isset($item['caption']))
                            <li class="pc-item pc-caption"><label>{{ $item['caption'] }}</label></li>
                        @elseif (($item['visible'] ?? true) && isset($item['children']))
                            @php $open = collect($item['children'])->contains(fn ($c) => $is($c['match'])); @endphp
                            <li class="pc-item pc-hasmenu {{ $open ? 'active pc-trigger' : '' }}">
                                <a href="javascript:void(0)" class="pc-link" aria-expanded="{{ $open ? 'true' : 'false' }}">
                                    <span class="pc-micon"><i class="ti ti-{{ $item['icon'] }}"></i></span>
                                    <span class="pc-mtext">{{ $item['label'] }}</span>
                                    <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                                </a>
                                <ul class="pc-submenu" @if ($open) style="display:block" @endif>
                                    @foreach ($item['children'] as $child)
                                        <li class="pc-item {{ $is($child['match']) ? 'active' : '' }}">
                                            <a class="pc-link" href="{{ route($child['route']) }}"
                                                @if ($is($child['match'])) aria-current="page" @endif>{{ $child['label'] }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @elseif ($item['visible'] ?? true)
                            <li class="pc-item {{ $is($item['match']) ? 'active' : '' }}">
                                <a href="{{ route($item['route']) }}" class="pc-link"
                                    @if ($is($item['match'])) aria-current="page" @endif>
                                    <span class="pc-micon"><i class="ti ti-{{ $item['icon'] }}"></i></span>
                                    <span class="pc-mtext">{{ $item['label'] }}</span>
                                    @if (! empty($item['badge']))
                                        <span class="pc-badge" title="{{ $item['badge_title'] ?? '' }}">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                                    @endif
                                </a>
                            </li>
                        @endif
                    @endforeach
                </ul>
            </div>
        </div>
    </nav>

    <header class="pc-header">
        <div class="header-wrapper">
            <div class="me-auto pc-mob-drp d-flex align-items-center gap-2">
                <ul class="list-unstyled mb-0 d-flex align-items-center">
                    <li class="pc-h-item header-mobile-collapse">
                        <a href="#" class="pc-head-link head-link-secondary ms-0" id="sidebar-hide" aria-label="Toggle sidebar">
                            <i class="ti ti-menu-2"></i>
                        </a>
                    </li>
                    <li class="pc-h-item pc-sidebar-popup">
                        <a href="#" class="pc-head-link head-link-secondary ms-0" id="mobile-collapse" aria-label="Open menu">
                            <i class="ti ti-menu-2"></i>
                        </a>
                    </li>
                </ul>
                <div class="y-crumbs ms-1">
                    <span class="y-crumbs-section">@yield('crumb_section', $crumbSection)</span>
                    <span class="y-crumbs-title">@yield('title', $crumbTitle)</span>
                </div>
            </div>

            <div class="ms-auto">
                <ul class="list-unstyled mb-0">
                    <li class="dropdown pc-h-item header-user-profile">
                        <a class="y-user-btn dropdown-toggle arrow-none" data-bs-toggle="dropdown" href="#" role="button"
                            aria-haspopup="true" aria-expanded="false" aria-label="Account menu">
                            <span class="y-avatar" aria-hidden="true">{{ $initials }}</span>
                            <span class="y-user-meta">
                                <strong>{{ $staffUser?->name }}</strong>
                                <small>{{ $roleText }}</small>
                            </span>
                            <i class="ti ti-chevron-down y-muted"></i>
                        </a>

                        <div class="dropdown-menu dropdown-user-profile dropdown-menu-end pc-h-dropdown p-2">
                            <div class="px-2 pt-1 pb-2 border-bottom mb-1">
                                <div class="fw-semibold">{{ $staffUser?->name }}</div>
                                <div class="small y-muted text-truncate">{{ $staffUser?->email }}</div>
                                <span class="y-pill y-tone-brand mt-2"><i class="ti ti-shield-check"></i>{{ $roleText }}</span>
                            </div>
                            <a href="{{ route('backend.profile.edit') }}" class="dropdown-item">
                                <i class="ti ti-settings"></i><span>Account settings</span>
                            </a>
                            <form method="POST" action="{{ route('backend.logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="ti ti-logout"></i><span>Log out</span>
                                </button>
                            </form>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </header>

    <div class="pc-container">
        <div class="pc-content">
            @yield('content')
        </div>
    </div>

    <div id="backdrop-loader" class="backdrop-loader">
        <div class="spinner"></div>
    </div>

    {{-- Global CRUD Modal --}}
    <div class="modal fade" id="crudModal">
        <div class="modal-dialog"> {{-- size set per page by CRUD.setResource(name, size) --}}
            <div class="modal-content">

                <div class="modal-header">
                    <h5 id="crudTitle"></h5>
                    <button class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form id="crudForm">
                    <div class="modal-body" id="crudBody"></div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    <!-- Required Js -->
    <script src="{{ asset('backend/js/plugins/popper.min.js') }}"></script>
    <script src="{{ asset('backend/js/plugins/simplebar.min.js') }}"></script>
    <script src="{{ asset('backend/js/plugins/bootstrap.min.js') }}"></script>
    {{-- <script src="{{ asset('backend/js/fonts/custom-font.js') }}"></script> --}}
    <script src="{{ asset('backend/js/script.js') }}"></script>
    <script src="{{ asset('backend/js/theme.js') }}"></script>
    <script src="{{ asset('backend/js/plugins/feather.min.js') }}"></script>


    <script src="{{ asset('backend/vendor/jquery-3.6.0/jquery.min.js') }}"></script>
    <script src="{{ asset('backend/vendor/datatables-1.13.6/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('backend/vendor/datatables-1.13.6/dataTables.bootstrap5.min.js') }}"></script>

    <script src="{{ asset('backend/vendor/toastr-2.1.4/toastr.min.js') }}"></script>
    <script src="{{ asset('backend/vendor/choices-11.2.4/choices.min.js') }}"></script>

    <script src="{{ asset('backend/vendor/jquery-ui-1.13.2/jquery-ui.min.js') }}"></script>
    <script src="{{ asset('backend/js/custom.js') }}"></script>
    <script src="{{ asset('backend/js/crud.js') }}?v=8"></script>

    <script>
        window.logoPaths = {
            dark: "{{ asset('img/logo.png') }}",
            light: "{{ asset('img/logo.png') }}"
        };

        window.APP_URL = "{{ url('/') }}";

        // No template colour preset: colours come from public/backend/css/admin.css (yathra-app palette).
    </script>

    @stack('scripts')

    <script>
        $(document).ready(function() {
            const dataTableWrapper = $('#dataTable_wrapper .dataTables_filter');
            $('.selectFilter').insertBefore(dataTableWrapper).css('display', 'inline-block');
            if ($('.add-btn').length) {
                $('.add-btn').insertAfter(dataTableWrapper).css('display', 'inline-block');
            }

            $('#dataTable_wrapper .dataTables_filter').parent().css({
                display: 'flex',
                justifyContent: 'flex-end',
                gap: '15px',
                alignItems: 'center',
                flexWrap: 'wrap'
            });
        });

        function toggleActive(url) {
            const token = "{{ csrf_token() }}";

            updateStatus(url, token);
        }

        @if (session('success'))
            toastr.success("{{ session('success') }}");
        @endif

        @if (session('error'))
            toastr.error("{{ session('error') }}");
        @endif
    </script>
</body>

</html>

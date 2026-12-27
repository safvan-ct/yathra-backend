<!doctype html>
<html lang="en">

<head>
    <title>Sign in · {{ config('app.name') }} Admin</title>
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
    <link rel="stylesheet" href="{{ asset('backend/css/style.css') }}" id="main-style-link" />
    <link rel="stylesheet" href="{{ asset('backend/css/style-preset.css') }}" />
    <link rel="stylesheet" href="{{ asset('backend/css/admin.css') }}?v=11" />
</head>

<body>
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>

    <div class="auth-main">
        <div class="auth-wrapper v3">
            <div class="auth-form">
                <div class="card mt-5">
                    <div class="card-body">
                        <a href="#" class="d-flex justify-content-center mt-3">
                            {{-- <div class="fw-bold fs-2">
                                <span class="text-success">AL</span>-<span class="text-danger">AQSA</span>
                            </div> --}}
                            <img src="{{ asset('img/logo.png') }}" alt="{{ config('app.name') }}" class="img-fluid brand-logo" width="190" height="56" style="height: 56px; width: auto" />
                        </a>

                        @yield('content')
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Required Js -->
    <script src="{{ asset('backend/js/script.js') }}"></script>
    <script src="{{ asset('backend/js/plugins/feather.min.js') }}"></script>
</body>

</html>

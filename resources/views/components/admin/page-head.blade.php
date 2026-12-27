{{--
    Admin page header: icon, title, one-line plain-language description, actions.
    <x-admin.page-head icon="bus" title="Buses" subtitle="...">
        <button class="btn btn-primary">...</button>   (optional actions / filters)
    </x-admin.page-head>
    Icons: Tabler 1.41 only (check public/backend/fonts/tabler-icons.min.css).
--}}
@props(['icon' => null, 'title', 'subtitle' => null])

<div {{ $attributes->merge(['class' => 'y-page-head']) }}>
    <div class="y-page-head-main">
        @if ($icon)
            <span class="y-page-icon" aria-hidden="true"><i class="ti ti-{{ $icon }}"></i></span>
        @endif
        <div class="min-w-0">
            <h1 class="y-page-title">{{ $title }}</h1>
            @if ($subtitle)
                <p class="y-page-sub">{{ $subtitle }}</p>
            @endif
        </div>
    </div>

    @if (trim($slot))
        <div class="y-page-actions">{{ $slot }}</div>
    @endif
</div>

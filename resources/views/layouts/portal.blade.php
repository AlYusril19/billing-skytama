@php
    $portalAccount = auth('customer')->user();
    $portalCompany = app(\App\Services\Notification\NotificationSettings::class)->company('company_short_name')
        ?: app(\App\Services\Notification\NotificationSettings::class)->company('company_name', config('app.name'));
    $portalNav = [
        ['portal.dashboard', 'bx-home', 'Beranda', 'portal.dashboard'],
        ['portal.billings.index', 'bx-receipt', 'Tagihan', 'portal.billings.*'],
        ['portal.payments', 'bx-wallet', 'Pembayaran', 'portal.payments'],
        ['portal.profile', 'bx-user', 'Profil', 'portal.profile'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id" class="light-style" dir="ltr">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>@yield('title', 'Portal Pelanggan') | {{ $portalCompany }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon/favicon.ico') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}" />
    <style>
        body { background: #f5f5f9; }
        .portal-main { max-width: 820px; margin: 0 auto; padding: 1rem 1rem 6rem; }
        .portal-topbar { background: #fff; box-shadow: 0 1px 4px rgba(67, 89, 113, .1); }
        .portal-topbar .inner { max-width: 820px; margin: 0 auto; padding: .75rem 1rem; }
        .portal-bottom-nav { position: fixed; bottom: 0; left: 0; right: 0; background: #fff; box-shadow: 0 -1px 6px rgba(67, 89, 113, .12); z-index: 1030; }
        .portal-bottom-nav a { flex: 1; text-align: center; padding: .5rem 0 .6rem; font-size: .75rem; color: #697a8d; text-decoration: none; }
        .portal-bottom-nav a i { display: block; font-size: 1.4rem; }
        .portal-bottom-nav a[aria-current="page"] { color: #696cff; font-weight: 600; }
        .portal-top-links a[aria-current="page"] { color: #696cff; font-weight: 600; }
        .money-lg { font-size: 1.6rem; font-weight: 700; }
        @media (min-width: 768px) { .portal-bottom-nav { display: none !important; } .portal-main { padding-bottom: 2rem; } }
        @media print { .no-print, .portal-topbar, .portal-bottom-nav { display: none !important; } body { background: #fff; } .portal-main { padding: 0; max-width: none; } }
    </style>
    @stack('head')
    @include('layouts.partials.theme-head')
</head>
<body>
    <a href="#portal-content" class="visually-hidden-focusable btn btn-primary position-absolute m-2">Lewati ke konten</a>

    <header class="portal-topbar no-print">
        <div class="inner d-flex align-items-center justify-content-between gap-2">
            <a href="{{ $portalAccount ? route('portal.dashboard') : route('portal.login') }}" class="h5 fw-bold text-primary mb-0 text-decoration-none">
                {{ $portalCompany }}
            </a>
            @if($portalAccount)
                <nav class="portal-top-links d-none d-md-flex gap-3" aria-label="Menu portal">
                    @foreach($portalNav as [$route, $icon, $label, $pattern])
                        <a href="{{ route($route) }}" class="text-body" @if(request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <form action="{{ route('portal.logout') }}" method="POST" class="mb-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                        <i class="bx bx-log-out" aria-hidden="true"></i><span class="ms-1">Keluar</span>
                    </button>
                </form>
            @endif
        </div>
    </header>

    <main id="portal-content" class="portal-main">
        @foreach(['success' => 'success', 'error' => 'danger', 'status' => 'info'] as $key => $color)
            @if(session($key))
                <div class="alert alert-{{ $color }}" role="{{ $color === 'danger' ? 'alert' : 'status' }}">{{ session($key) }}</div>
            @endif
        @endforeach

        @yield('content')
    </main>

    @if($portalAccount)
        <nav class="portal-bottom-nav d-flex no-print" aria-label="Menu portal">
            @foreach($portalNav as [$route, $icon, $label, $pattern])
                <a href="{{ route($route) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif>
                    <i class="bx {{ $icon }}" aria-hidden="true"></i>{{ $label }}
                </a>
            @endforeach
        </nav>
    @endif

    <script src="{{ asset('assets/js/no-wheel-input.js') }}?v={{ @filemtime(public_path('assets/js/no-wheel-input.js')) }}"></script>
    @stack('scripts')
</body>
</html>

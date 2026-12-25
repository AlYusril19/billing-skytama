<!DOCTYPE html>
<html lang="id" class="light-style" dir="ltr">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <title>@yield('title', 'Pembayaran') | {{ $companyName ?? config('app.name') }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon/favicon.ico') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}" />
    <style>
        body { background: #f5f5f9; }
        .pay-wrapper { max-width: 520px; margin: 0 auto; padding: 2rem 1rem; }
    </style>
    @include('layouts.partials.theme-head')
</head>
<body>
    <main class="pay-wrapper">
        <div class="text-center mb-4">
            <span class="h4 fw-bold text-primary">{{ $companyName ?? config('app.name') }}</span>
        </div>

        @yield('content')

        <p class="text-center text-muted small mt-4 mb-0">
            Pembayaran diproses aman oleh Duitku. Jangan bagikan link ini kepada orang lain.
        </p>
    </main>
</body>
</html>

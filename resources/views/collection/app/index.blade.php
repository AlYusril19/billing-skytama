@php($v = \App\Http\Controllers\Collection\OfflineAppController::class)
<!DOCTYPE html>
<html lang="id" class="light-style" dir="ltr" data-theme="theme-default">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#696cff">
    <meta name="robots" content="noindex">
    <title>Kolektif Offline — Skytama Billing</title>
    <link rel="manifest" href="{{ route('collection.app.manifest') }}">
    <link rel="icon" type="image/x-icon" href="{{ $v::assetUrl('assets/img/favicon/favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ $v::assetUrl('assets/img/pwa/kolektif-any-192.png') }}">
    <link rel="stylesheet" href="{{ $v::assetUrl('assets/vendor/fonts/boxicons.css') }}">
    <link rel="stylesheet" href="{{ $v::assetUrl('assets/vendor/css/core.css') }}">
    <link rel="stylesheet" href="{{ $v::assetUrl('assets/vendor/css/theme-default.css') }}">
    <link rel="stylesheet" href="{{ $v::assetUrl('assets/css/kolektif-app.css') }}">
</head>
<body>
    {{-- Konfigurasi app. Identitas di sini hanya petunjuk; app memakai data unduhan di IndexedDB. --}}
    <div id="kolektif-app"
         data-version="{{ $version }}"
         data-user-id="{{ auth()->id() }}"
         data-user-name="{{ auth()->user()->name }}"
         data-is-collector="{{ $isCollector ? 1 : 0 }}"
         data-csrf="{{ csrf_token() }}"
         data-sw="{{ route('collection.app.sw') }}"
         data-scope="{{ $v::shellPath() }}"
         data-url-session="{{ route('collection.app.session') }}"
         data-url-snapshot="{{ route('collection.app.snapshot') }}"
         data-url-sync="{{ route('collection.app.sync') }}"
         data-url-items="{{ route('collection.app.items') }}"
         data-url-heartbeat="{{ route('collection.app.heartbeat') }}"
         data-url-logout="{{ route('logout') }}"
         data-url-login="{{ route('login') }}"
         data-url-web="{{ route('collection.my.index') }}">

        <header class="ka-header">
            <a href="#/" class="ka-brand"><i class="bx bx-receipt" aria-hidden="true"></i> Kolektif</a>
            <span id="ka-net" class="badge rounded-pill bg-secondary" role="status" aria-live="polite">…</span>
            <button type="button" class="btn btn-sm btn-icon btn-outline-light ms-1" id="ka-menu-btn" aria-label="Menu" aria-expanded="false" aria-controls="ka-menu"><i class="bx bx-dots-vertical-rounded" aria-hidden="true"></i></button>
            <div id="ka-menu" class="ka-menu card shadow" hidden>
                <div class="list-group list-group-flush">
                    <a class="list-group-item list-group-item-action" href="#/antrean"><i class="bx bx-sync me-2" aria-hidden="true"></i>Antrean</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('collection.my.index') }}" data-online-only><i class="bx bx-globe me-2" aria-hidden="true"></i>Versi web</a>
                    <button type="button" class="list-group-item list-group-item-action text-danger" id="ka-logout"><i class="bx bx-log-out me-2" aria-hidden="true"></i>Keluar</button>
                </div>
            </div>
        </header>

        <main id="ka-main" class="ka-main" tabindex="-1">
            <div class="text-center text-muted py-5" id="ka-loading">
                <div class="spinner-border text-primary mb-2" role="status"></div>
                <div>Menyiapkan app…</div>
            </div>
            <noscript><div class="alert alert-danger m-3">App ini membutuhkan JavaScript.</div></noscript>
        </main>

        <div id="ka-toast" class="ka-toast" role="status" aria-live="polite" title="Ketuk untuk menutup" hidden></div>
    </div>

    <script src="{{ $v::assetUrl('assets/vendor/libs/dexie/dexie.min.js') }}"></script>
    <script src="{{ $v::assetUrl('assets/js/kolektif/app.js') }}"></script>
</body>
</html>

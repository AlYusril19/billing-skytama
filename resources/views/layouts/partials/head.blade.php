<head>
  <meta charset="utf-8" />
  <meta
    name="viewport"
    content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0"
  />
  <title>@yield('title', 'Dashboard') | {{ str_replace('_', ' ', config('app.name', 'Skytama Billing')) }}</title>
  <meta name="description" content="" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  @if(auth('web')->check() && (int) config('session.idle_timeout') > 0)
  {{-- Logout otomatis saat tidak aktif: dibaca assets/js/idle.js. --}}
  <meta name="idle-timeout" content="{{ (int) config('session.idle_timeout') * 60 }}"
        data-warning="{{ (int) config('session.idle_warning', 60) }}"
        data-ping="{{ route('session.ping') }}" data-logout="{{ route('logout') }}" data-login="{{ route('login') }}" />
  @endif
  <!-- Favicon -->
  {{-- asset(): path absolut, agar halaman bertingkat (mis. /customers/1/edit) tidak memicu request 404 ke Laravel. --}}
  <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon/favicon.ico') }}" />
  <!-- Fonts: dimuat tanpa menahan tampilan; bila internet lambat, halaman tetap tampil dengan font sistem. -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap"
    rel="stylesheet" media="print" onload="this.media='all'"
  />
  <noscript>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
  </noscript>
  <!-- Icons. Uncomment required icon fonts -->
  <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}" />
  <!-- Core CSS -->
  <link rel="stylesheet" href="{{ asset('assets/vendor/css/core.css') }}" class="template-customizer-core-css" />
  <link rel="stylesheet" href="{{ asset('assets/vendor/css/theme-default.css') }}" class="template-customizer-theme-css" />
  <link rel="stylesheet" href="{{ asset('assets/css/demo.css') }}" />
  <!-- Vendors CSS -->
  <link rel="stylesheet" href="{{ asset('assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css') }}" />
  <!-- Page CSS -->
  <style>
    /* Cetak laporan: hanya konten utama. */
    @media print {
      #layout-menu, #layout-navbar, .content-footer, .layout-overlay, .alert-dismissible { display: none !important; }
      .layout-page, .layout-wrapper, .layout-container { padding: 0 !important; margin: 0 !important; }
      .content-wrapper .container-xxl { max-width: 100% !important; padding: 0 !important; }
      .card { box-shadow: none !important; border: 1px solid #ddd !important; break-inside: avoid; }
      a { color: inherit !important; text-decoration: none !important; }
    }
  </style>
  <link rel="stylesheet" href="{{ asset('assets/css/live.css') }}?v={{ @filemtime(public_path('assets/css/live.css')) }}" />
  @stack('styles')
  @include('layouts.partials.theme-head')
  <script>try { if (localStorage.getItem('sidebarCollapsed') === '1') document.documentElement.setAttribute('data-collapsed', ''); } catch (e) {}</script>
  <!-- Helpers -->
  <script src="{{ asset('assets/vendor/js/helpers.js') }}"></script>
  <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->
  <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
</head>
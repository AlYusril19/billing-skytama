{{-- Tampilan dasar lalu CSS tema pengguna. Harus paling akhir di <head>. media="screen": cetakan selalu memakai warna asli.
     theme.css hanya dimuat bila pengguna memilih tema selain bawaan (App\Services\Appearance\ThemeService). --}}
<link rel="stylesheet" href="{{ asset('assets/css/appearance.css') }}?v={{ @filemtime(public_path('assets/css/appearance.css')) }}" media="screen" />
@if($themed ?? false)
<link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}?v={{ @filemtime(public_path('assets/css/theme.css')) }}" media="screen" id="theme-css" />
@endif

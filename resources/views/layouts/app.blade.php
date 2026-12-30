{{-- Permintaan pemantauan langsung (assets/js/live.js): cukup isi konten, tanpa menu/aset. --}}
@if(request()->headers->has('X-Live-Refresh'))
<!DOCTYPE html><html lang="id"><body>@yield('content')</body></html>
@else
@inject('themes', 'App\Services\Appearance\ThemeService')
<!DOCTYPE html>
<html
    lang="id"
    class="light-style layout-menu-fixed"
    dir="ltr"
    @if($themes->isCustom(auth()->user()))
    @foreach($themes->attributes($themes->for(auth()->user())) as $name => $value) {{ $name }}="{{ $value }}"@endforeach

    @endif
>

@include('layouts.partials.head', ['themed' => $themes->isCustom(auth()->user())])

<body>

<div class="layout-wrapper layout-content-navbar">

    <div class="layout-container">

        {{-- Sidebar --}}
        @include('layouts.partials.sidebar')

        <div class="layout-page">

            {{-- Navbar --}}
            @include('layouts.partials.navbar')

            <div class="content-wrapper">

                <div class="container-xxl flex-grow-1 container-p-y" data-live-content>

                    <x-alert />

                    @yield('content')

                    {{-- Halaman bawaan Breeze (<x-app-layout>), mis. profil --}}
                    {{ $slot ?? '' }}

                </div>

                {{-- Footer --}}
                @include('layouts.partials.footer')

                <div class="content-backdrop fade"></div>

            </div>

        </div>

    </div>

</div>

@auth
@include('layouts.partials.theme-panel')
@endauth
@include('layouts.partials.profil-rekan')
<x-proof-viewer />
@include('layouts.partials.scripts')

</body>
</html>
@endif

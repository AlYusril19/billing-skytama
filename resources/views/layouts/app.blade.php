<!DOCTYPE html>
<html
    lang="id"
    class="light-style layout-menu-fixed"
    dir="ltr"
>

@include('layouts.partials.head')

<body>

<div class="layout-wrapper layout-content-navbar">

    <div class="layout-container">

        {{-- Sidebar --}}
        @include('layouts.partials.sidebar')

        <div class="layout-page">

            {{-- Navbar --}}
            @include('layouts.partials.navbar')

            <div class="content-wrapper">

                <div class="container-xxl flex-grow-1 container-p-y">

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

@include('layouts.partials.scripts')

</body>
</html>
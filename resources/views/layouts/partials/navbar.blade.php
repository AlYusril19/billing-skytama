<!-- Navbar -->
@php($authUser = auth()->user())

<nav
  class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center bg-navbar-theme"
  id="layout-navbar"
  aria-label="Navigasi atas"
>
  <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
    <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)" aria-label="Buka menu">
      <i class="bx bx-menu bx-sm" aria-hidden="true"></i>
    </a>
  </div>

  <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">

    {{-- Pencarian cepat customer --}}
    <form class="navbar-nav align-items-center flex-grow-1" action="{{ route('customers.index') }}" method="GET" role="search">
      <div class="nav-item d-flex align-items-center w-100">
        <label for="navbar-search" class="visually-hidden">Cari customer</label>
        <i class="bx bx-search fs-4 lh-0" aria-hidden="true"></i>
        <input
          id="navbar-search"
          type="search"
          name="search"
          value="{{ request()->routeIs('customers.index') ? request('search') : '' }}"
          class="form-control border-0 shadow-none"
          placeholder="Cari customer (kode, nama, no. HP)…"
        />
      </div>
    </form>

    <ul class="navbar-nav flex-row align-items-center ms-auto">
      <li class="nav-item navbar-dropdown dropdown-user dropdown">
        <a
          class="nav-link dropdown-toggle hide-arrow d-flex align-items-center gap-2"
          href="javascript:void(0);"
          data-bs-toggle="dropdown"
          aria-expanded="false"
          aria-label="Menu akun {{ $authUser?->name }}"
        >
          <span class="avatar avatar-online">
            <span class="avatar-initial rounded-circle bg-label-primary">
              {{ \Illuminate\Support\Str::of($authUser?->name ?? '?')->substr(0, 1)->upper() }}
            </span>
          </span>
          <span class="d-none d-md-inline fw-semibold">{{ $authUser?->name }}</span>
        </a>

        <ul class="dropdown-menu dropdown-menu-end">
          <li class="px-3 py-2">
            <span class="fw-semibold d-block">{{ $authUser?->name }}</span>
            <small class="text-muted">{{ $authUser?->email }}</small>
            @if($authUser?->role)
              <small class="d-block text-muted text-capitalize">{{ $authUser->role }}</small>
            @endif
          </li>
          <li><div class="dropdown-divider"></div></li>
          <li>
            <a class="dropdown-item" href="{{ route('profile.edit') }}">
              <i class="bx bx-user me-2" aria-hidden="true"></i>
              <span class="align-middle">Profil & Password</span>
            </a>
          </li>
          @can('configurations.manage')
          <li>
            <a class="dropdown-item" href="{{ route('configurations.index') }}">
              <i class="bx bx-cog me-2" aria-hidden="true"></i>
              <span class="align-middle">Konfigurasi</span>
            </a>
          </li>
          @endcan
          <li><div class="dropdown-divider"></div></li>
          <li>
            <form method="POST" action="{{ route('logout') }}">
              @csrf
              <button type="submit" class="dropdown-item">
                <i class="bx bx-power-off me-2" aria-hidden="true"></i>
                <span class="align-middle">Log Out</span>
              </button>
            </form>
          </li>
        </ul>
      </li>
    </ul>
  </div>
</nav>
<!-- / Navbar -->

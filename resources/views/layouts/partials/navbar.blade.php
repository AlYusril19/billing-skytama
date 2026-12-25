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

    {{-- Pencarian menyeluruh: menu dicari di browser, data & panduan di GlobalSearchService. JS: public/assets/js/search.js --}}
    @if($authUser)
    <form class="navbar-nav align-items-center flex-grow-1 global-search" action="{{ route('search') }}" method="GET" role="search" data-global-search>
      <div class="nav-item d-flex align-items-center w-100">
        <label for="navbar-search" class="visually-hidden">Cari menu, pelanggan, tagihan, dan lainnya</label>
        <i class="bx bx-search fs-4 lh-0" aria-hidden="true"></i>
        <input
          id="navbar-search"
          type="search"
          name="q"
          value="{{ request()->routeIs('search') ? request('q') : '' }}"
          class="form-control border-0 shadow-none"
          placeholder="Cari menu, pelanggan, tagihan…"
          maxlength="100"
          autocomplete="off"
          role="combobox"
          aria-expanded="false"
          aria-autocomplete="list"
          aria-controls="search-results"
        />
        <kbd class="search-hint d-none d-lg-block" aria-hidden="true">Ctrl K</kbd>
      </div>
      <div class="search-results" id="search-results" role="listbox" aria-label="Hasil pencarian" hidden></div>
      <span class="visually-hidden" role="status" data-search-status></span>
    </form>
    @else
    <div class="flex-grow-1"></div>
    @endif

    <ul class="navbar-nav flex-row align-items-center ms-auto">
      {{-- Pesan privat: badge = pesan masuk belum dibaca (diperbarui lewat polling /live/summary). --}}
      @if($authUser?->isMitraAccount())
      {{-- Akun mitra: ikon pesan = pertanyaan tagihan; badge = tanggapan belum dibaca. --}}
      @php($discussUnread = $authUser->inboxNotifications()->whereNull('read_at')->whereNull('archived_at')
          ->whereIn('category', [\App\Models\UserNotification::CATEGORY_COMMENT, \App\Models\UserNotification::CATEGORY_MENTION])->count())
      <li class="nav-item me-1">
        <a class="nav-link position-relative px-1" href="{{ route('mitra-portal.discussions') }}"
           aria-label="Pertanyaan tagihan{{ $discussUnread ? ", {$discussUnread} belum dibaca" : '' }}" title="Pertanyaan tagihan">
          <i class="bx bx-chat bx-sm" aria-hidden="true"></i>
          <span class="badge rounded-pill bg-danger inbox-badge" @if(! $discussUnread) hidden @endif>{{ $discussUnread > 99 ? '99+' : $discussUnread }}</span>
        </a>
      </li>
      @elseif($authUser)
      @php($chatUnread = app(\App\Services\Chat\ChatService::class)->unreadCount($authUser))
      <li class="nav-item me-1 chat-nav" data-chat-nav>
        <a class="nav-link position-relative px-1" href="{{ route('chat.index') }}"
           aria-label="Pesan{{ $chatUnread ? ", {$chatUnread} belum dibaca" : '' }}" title="Pesan" data-chat-link>
          <i class="bx bx-chat bx-sm" aria-hidden="true"></i>
          <span class="badge rounded-pill bg-danger inbox-badge" data-chat-count @if(! $chatUnread) hidden @endif>{{ $chatUnread > 99 ? '99+' : $chatUnread }}</span>
        </a>
      </li>
      @endif
      {{-- Notification Center: badge = notifikasi belum dibaca milik user ini (diperbarui lewat polling /live/summary). --}}
      @if($authUser)
      @php($inboxUnread = app(\App\Services\NotificationCenter\InboxService::class)->unreadCount($authUser))
      <li class="nav-item dropdown me-2 me-xl-3 inbox-bell" data-inbox-bell data-url="{{ route('inbox.dropdown') }}" data-summary="{{ route('live.summary') }}">
        <a
          class="nav-link dropdown-toggle hide-arrow position-relative px-1"
          href="{{ route('inbox.index') }}"
          data-bs-toggle="dropdown"
          data-bs-display="static"
          data-bs-auto-close="outside"
          aria-expanded="false"
          aria-label="Notifikasi{{ $inboxUnread ? ", {$inboxUnread} belum dibaca" : '' }}"
          data-inbox-toggle
        >
          <i class="bx bx-bell bx-sm" aria-hidden="true"></i>
          <span class="badge rounded-pill bg-danger inbox-badge" data-inbox-count @if(! $inboxUnread) hidden @endif>{{ $inboxUnread > 99 ? '99+' : $inboxUnread }}</span>
        </a>
        <div class="dropdown-menu dropdown-menu-end p-0 inbox-dropdown" data-inbox-menu>
          <div class="text-center py-4" data-inbox-loading>
            <span class="spinner-border spinner-border-sm text-primary" role="status"><span class="visually-hidden">Memuat notifikasi…</span></span>
          </div>
        </div>
      </li>
      @endif

      <li class="nav-item navbar-dropdown dropdown-user dropdown">
        <a
          class="nav-link dropdown-toggle hide-arrow d-flex align-items-center gap-2"
          href="javascript:void(0);"
          data-bs-toggle="dropdown"
          aria-expanded="false"
          aria-label="Menu akun {{ $authUser?->name }}"
        >
          <x-user-avatar :user="$authUser" online />
          <span class="d-none d-md-inline fw-semibold">{{ $authUser?->name }}</span>
        </a>

        <ul class="dropdown-menu dropdown-menu-end">
          <li class="px-3 py-2 d-flex align-items-center gap-2">
            <x-user-avatar :user="$authUser" />
            <div>
              <span class="fw-semibold d-block">{{ $authUser?->name }}</span>
              <small class="text-muted">{{ $authUser?->email }}</small>
              @if($authUser)
                <small class="d-block text-muted text-capitalize">{{ implode(', ', $authUser->billingRoleNames()) ?: ($authUser->role ?? '') }}</small>
              @endif
            </div>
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
<button type="button" class="sidebar-toggle d-print-none" id="sidebar-toggle" aria-controls="layout-menu" aria-label="Ciutkan menu samping"><i class="bx bx-chevron-left" aria-hidden="true"></i></button>
<!-- / Navbar -->

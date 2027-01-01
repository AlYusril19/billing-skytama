<!-- Menu -->

<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme" aria-label="Menu utama">
  <div class="app-brand demo">
    <a href="{{ route('dashboard') }}" class="app-brand-link" aria-label="Skytama Billing - ke dashboard">
      <span class="app-brand-logo demo">
        <svg
          width="25"
          viewBox="0 0 25 42"
          version="1.1"
          xmlns="http://www.w3.org/2000/svg"
          xmlns:xlink="http://www.w3.org/1999/xlink"
        >
          <defs>
            <path
              d="M13.7918663,0.358365126 L3.39788168,7.44174259 C0.566865006,9.69408886 -0.379795268,12.4788597 0.557900856,15.7960551 C0.68998853,16.2305145 1.09562888,17.7872135 3.12357076,19.2293357 C3.8146334,19.7207684 5.32369333,20.3834223 7.65075054,21.2172976 L7.59773219,21.2525164 L2.63468769,24.5493413 C0.445452254,26.3002124 0.0884951797,28.5083815 1.56381646,31.1738486 C2.83770406,32.8170431 5.20850219,33.2640127 7.09180128,32.5391577 C8.347334,32.0559211 11.4559176,30.0011079 16.4175519,26.3747182 C18.0338572,24.4997857 18.6973423,22.4544883 18.4080071,20.2388261 C17.963753,17.5346866 16.1776345,15.5799961 13.0496516,14.3747546 L10.9194936,13.4715819 L18.6192054,7.984237 L13.7918663,0.358365126 Z"
              id="path-1"
            ></path>
            <path
              d="M5.47320593,6.00457225 C4.05321814,8.216144 4.36334763,10.0722806 6.40359441,11.5729822 C8.61520715,12.571656 10.0999176,13.2171421 10.8577257,13.5094407 L15.5088241,14.433041 L18.6192054,7.984237 C15.5364148,3.11535317 13.9273018,0.573395879 13.7918663,0.358365126 C13.5790555,0.511491653 10.8061687,2.3935607 5.47320593,6.00457225 Z"
              id="path-3"
            ></path>
            <path
              d="M7.50063644,21.2294429 L12.3234468,23.3159332 C14.1688022,24.7579751 14.397098,26.4880487 13.008334,28.506154 C11.6195701,30.5242593 10.3099883,31.790241 9.07958868,32.3040991 C5.78142938,33.4346997 4.13234973,34 4.13234973,34 C4.13234973,34 2.75489982,33.0538207 2.37032616e-14,31.1614621 C-0.55822714,27.8186216 -0.55822714,26.0572515 -4.05231404e-15,25.8773518 C0.83734071,25.6075023 2.77988457,22.8248993 3.3049379,22.52991 C3.65497346,22.3332504 5.05353963,21.8997614 7.50063644,21.2294429 Z"
              id="path-4"
            ></path>
            <path
              d="M20.6,7.13333333 L25.6,13.8 C26.2627417,14.6836556 26.0836556,15.9372583 25.2,16.6 C24.8538077,16.8596443 24.4327404,17 24,17 L14,17 C12.8954305,17 12,16.1045695 12,15 C12,14.5672596 12.1403557,14.1461923 12.4,13.8 L17.4,7.13333333 C18.0627417,6.24967773 19.3163444,6.07059163 20.2,6.73333333 C20.3516113,6.84704183 20.4862915,6.981722 20.6,7.13333333 Z"
              id="path-5"
            ></path>
          </defs>
          <g id="g-app-brand" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
            <g id="Brand-Logo" transform="translate(-27.000000, -15.000000)">
              <g id="Icon" transform="translate(27.000000, 15.000000)">
                <g id="Mask" transform="translate(0.000000, 8.000000)">
                  <mask id="mask-2" fill="white">
                    <use xlink:href="#path-1"></use>
                  </mask>
                  <use fill="#696cff" xlink:href="#path-1"></use>
                  <g id="Path-3" mask="url(#mask-2)">
                    <use fill="#696cff" xlink:href="#path-3"></use>
                    <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-3"></use>
                  </g>
                  <g id="Path-4" mask="url(#mask-2)">
                    <use fill="#696cff" xlink:href="#path-4"></use>
                    <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-4"></use>
                  </g>
                </g>
                <g
                  id="Triangle"
                  transform="translate(19.000000, 11.000000) rotate(-300.000000) translate(-19.000000, -11.000000) "
                >
                  <use fill="#696cff" xlink:href="#path-5"></use>
                  <use fill-opacity="0.2" fill="#FFFFFF" xlink:href="#path-5"></use>
                </g>
              </g>
            </g>
          </g>
        </svg>
      </span>
      <span class="app-brand-text demo menu-text fw-bolder ms-2 text-capitalize">Skytama</span>
    </a>
    <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none" aria-label="Tutup menu">
      <i class="bx bx-chevron-left bx-sm align-middle"></i>
    </a>
  </div>
  <div class="menu-inner-shadow"></div>
  <ul class="menu-inner py-1" data-live-badges="{{ route('live.summary') }}">
    @php
      // Menu ringkas: tiap grup jadi dropdown Sneat (menu-toggle + menu-sub).
      // Grup yang memuat halaman aktif otomatis terbuka.
      $menu = [
        ['label' => 'Dashboard', 'icon' => 'bx-home-circle', 'route' => 'billings.dashboard', 'active' => 'billings.dashboard'],

        // Judul bagian; yang tidak diikuti menu apa pun (untuk role tertentu) otomatis disembunyikan.
        ['header' => 'Pelanggan & Penagihan'],

        ['label' => 'Pelanggan', 'icon' => 'bx-user', 'children' => [
          ['label' => 'Customer', 'can' => 'customers.view', 'route' => 'customers.index', 'active' => ['customers.index', 'customers.create', 'customers.edit', 'customers.show', 'customers.services.*', 'customers.billing-history', 'customers.outstanding']],
          ['label' => 'Layanan Pelanggan', 'can' => 'services.view', 'route' => 'services.index', 'active' => 'services.*'],
          ['label' => 'Portal Pelanggan', 'badge' => 'portal_requests', 'can' => 'portal.view', 'route' => 'portal-admin.index', 'active' => 'portal-admin.*'],
          ['label' => 'Arsip Customer', 'can' => 'customers.archive', 'route' => 'customers.archived', 'active' => 'customers.archived'],
        ]],

        // Transaksi penagihan: buat tagihan → lihat tagihan → terima pembayaran.
        ['label' => 'Penagihan', 'icon' => 'bx-receipt', 'children' => [
          ['label' => 'Periode & Generate', 'can' => 'billing-periods.view|billing-periods.manage', 'route' => 'billing-periods.index', 'active' => 'billing-periods.*'],
          ['label' => 'Daftar Billing', 'can' => 'billings.view', 'route' => 'billings.index', 'active' => ['billings.index', 'billings.show', 'billings.invoice', 'billings.payments.*']],
          ['label' => 'Pengajuan Take Down', 'badge' => 'billing_takedowns', 'can' => 'billings.takedown|billings.takedown-request', 'route' => 'billing-takedowns.index', 'active' => 'billing-takedowns.*'],
          ['label' => 'Terima Tunai', 'can' => 'payments.verify|payments.create|deposits.create|collection.approve-payment|cashier.operate', 'route' => 'cash-handover.index', 'active' => 'cash-handover.*'],
          ['label' => 'Pembatalan Transaksi', 'badge' => 'payment_cancellations', 'can' => 'payments.manage|payments.cancel-approve', 'route' => 'payment-cancellations.index', 'active' => ['payment-cancellations.*', 'payments.cancel', 'cancellations.*']],
          ['label' => 'Pembayaran Online', 'badge' => 'online_pending', 'can' => 'payments.online', 'route' => 'online-payments.index', 'active' => 'online-payments.*'],
          ['label' => 'Deposit Pelanggan', 'can' => 'deposits.view', 'route' => 'deposits.index', 'active' => ['deposits.*', 'customers.deposits']],
          ['label' => 'Refund Pelanggan', 'can' => 'deposits.view', 'route' => 'refunds.index', 'active' => ['refunds.*']],
          ['label' => 'Kompensasi', 'can' => 'compensations.view', 'route' => 'compensations.index', 'active' => 'compensations.*'],
          ['label' => 'Tagihan Manual (Migrasi)', 'badge' => 'manual_billings', 'can' => 'billings.manual-request|billings.manual-approve', 'route' => 'manual-billings.index', 'active' => 'manual-billings.*'],
          ['label' => 'Saldo Awal (Migrasi)', 'can' => 'billing.opening-balance', 'route' => 'opening-balances.index', 'active' => 'opening-balances.*'],
        ]],

        // Loket tunai kantor.
        ['label' => 'Kasir', 'icon' => 'bx-wallet', 'children' => [
          ['label' => 'Layani Pembayaran', 'can' => 'cashier.operate', 'route' => 'cashier.index', 'active' => ['cashier.index', 'cashier.receipt']],
          ['label' => 'Laporan Kas', 'can' => 'cashier.operate|cashier.report', 'route' => 'cashier.report', 'active' => 'cashier.report'],
          ['label' => 'Izin Cetak Ulang', 'badge' => 'reprint_requests', 'can' => 'receipts.reprint', 'route' => 'receipts.reprint-requests.index', 'active' => 'receipts.reprint-requests.*'],
        ]],

        // Mitra reseller: terpisah dari layanan pelanggan biasa (invoice per mitra tiap bulan + cashback).
        ['label' => 'Mitra Reseller', 'icon' => 'bx-buildings', 'children' => [
          ['label' => 'Daftar Mitra', 'badge' => 'mitra_takedowns', 'can' => 'mitras.view', 'route' => 'mitras.index', 'active' => 'mitras.*'],
          ['label' => 'Revenue Share', 'can' => 'revenue-shares.view', 'route' => 'revenue-shares.index', 'active' => 'revenue-shares.*'],
        ]],

        // Penagihan kolektif: tugas petugas lapangan & pengelolaannya.
        ['label' => 'Penagihan Kolektif', 'icon' => 'bx-walk', 'children' => [
          // Hanya untuk petugas kolektif aktif (bukan admin / superadmin yang kebetulan punya semua permission).
          ['label' => 'Tugas Saya', 'can' => 'collection.tasks', 'collector' => true, 'route' => 'collection.my.index', 'active' => 'collection.my.*'],
          ['label' => 'App Offline', 'can' => 'collection.tasks', 'collector' => true, 'route' => 'collection.app', 'active' => 'collection.app*'],
          ['label' => 'Penugasan', 'can' => 'collection.view', 'route' => 'collection.assignments.index', 'active' => 'collection.assignments.*'],
          ['label' => 'PIC Desa', 'can' => 'collection.view', 'route' => 'collection.villages.index', 'active' => 'collection.villages.*'],
          ['label' => 'Petugas & Tim', 'can' => 'collection.view|collection.collectors', 'route' => 'collection.collectors.index', 'active' => 'collection.collectors.*'],
          ['label' => 'Pengesahan Setoran', 'badge' => 'receipts_pending', 'can' => 'collection.view|collection.approve-payment', 'route' => 'collection.receipts.index', 'active' => 'collection.receipts.*'],
          ['label' => 'Sinkronisasi Offline', 'badge' => 'sync_conflicts', 'can' => 'collection.view|collection.approve-payment', 'route' => 'collection.sync.index', 'active' => 'collection.sync.*'],
          ['label' => 'Peta Petugas', 'can' => 'collection.location', 'route' => 'collection.locations.index', 'active' => 'collection.locations.*'],
          ['label' => 'Laporan & Target', 'can' => 'collection.report', 'route' => 'collection.reports.index', 'active' => 'collection.reports.*'],
        ]],

        // Keputusan isolir & pemulihan (selalu lewat persetujuan admin).
        ['label' => 'Suspend & Restore', 'icon' => 'bx-block', 'children' => [
          ['label' => 'Review Suspend', 'can' => 'billings.suspension', 'route' => 'billings.suspension-review', 'active' => 'billings.suspension-review*'],
          ['label' => 'Review Restore', 'can' => 'network.actions.request', 'route' => 'network.restore-review', 'active' => 'network.restore-review*'],
        ]],

        // Infrastruktur MikroTik / PPPoE.
        ['header' => 'Jaringan & Laporan'],

        ['label' => 'Jaringan', 'icon' => 'bx-network-chart', 'children' => [
          ['label' => 'Dashboard Jaringan', 'badge' => 'routers_offline', 'can' => 'network.view', 'route' => 'network.dashboard', 'active' => 'network.dashboard'],
          ['label' => 'Monitoring Client', 'badge' => 'clients_down', 'can' => 'network.view|network.monitoring.view', 'route' => 'network.monitoring.index', 'active' => 'network.monitoring.*'],
          ['label' => 'Router MikroTik', 'can' => 'network.view', 'route' => 'network.routers.index', 'active' => 'network.routers.*'],
          ['label' => 'Pemetaan PPPoE', 'can' => 'network.view', 'route' => 'network.mappings.index', 'active' => 'network.mappings.*'],
          ['label' => 'Tindakan Jaringan', 'badge' => 'network_approval,network_failed', 'can' => 'network.view', 'route' => 'network.actions.index', 'active' => 'network.actions.*'],
        ]],

        // Halaman baca-saja (permission reports.view).
        ['label' => 'Laporan', 'icon' => 'bx-bar-chart-alt-2', 'children' => [
          ['label' => 'Laporan Billing', 'can' => 'reports.view', 'route' => 'billings.report', 'active' => 'billings.report'],
          // Juga untuk kolektif: petugas hanya melihat pelanggan tugasnya.
          ['label' => 'Rekap Bayar Tahunan', 'can' => 'reports.view|collection.view|collection.report|collection.tasks', 'route' => 'billings.payment-matrix', 'active' => 'billings.payment-matrix*'],
          ['label' => 'Laporan Pembayaran', 'can' => 'reports.view|payments.view', 'route' => 'payments.report', 'active' => ['payments.report', 'payments.edit']],
          ['label' => 'Pendapatan Bersih', 'can' => 'payments.reconcile', 'route' => 'reports.net-revenue', 'active' => 'reports.net-revenue'],
          ['label' => 'Piutang', 'can' => 'reports.view', 'route' => 'billings.receivables', 'active' => 'billings.receivables'],
          ['label' => 'Umur Piutang', 'can' => 'reports.view', 'route' => 'billings.receivable-aging', 'active' => 'billings.receivable-aging'],
          ['label' => 'Target Penagihan', 'can' => 'collection-target.view', 'route' => 'collection-targets.index', 'active' => 'collection-targets.*'],
        ]],

        // Data acuan produk yang dipakai saat membuat layanan.
        ['header' => 'Pengaturan'],

        ['label' => 'Master Data', 'icon' => 'bx-package', 'children' => [
          ['label' => 'Katalog Layanan', 'can' => 'catalog.view|catalog.manage', 'route' => 'service-catalogs.index', 'active' => 'service-catalogs.*'],
          ['label' => 'Paket Layanan', 'can' => 'catalog.view|catalog.manage', 'route' => 'service-packages.index', 'active' => 'service-packages.*'],
          ['label' => 'Rekening Perusahaan', 'can' => 'bank-accounts.manage', 'route' => 'bank-accounts.index', 'active' => 'bank-accounts.*'],
        ]],

        // Pengaturan aplikasi & saluran notifikasi.
        ['label' => 'Sistem', 'icon' => 'bx-cog', 'children' => [
          ['label' => 'Konfigurasi', 'can' => 'configurations.manage', 'route' => 'configurations.index', 'active' => 'configurations.index'],
          ['label' => 'Desain Struk 58mm', 'can' => 'configurations.manage', 'route' => 'configurations.receipt', 'active' => 'configurations.receipt*'],
          ['label' => 'Aplikasi Kolektif (APK)', 'can' => 'configurations.manage', 'route' => 'configurations.kolektif-app', 'active' => 'configurations.kolektif-app*'],
          ['label' => 'Kantor Kasir', 'can' => 'configurations.manage', 'route' => 'configurations.cashier-offices', 'active' => 'configurations.cashier-offices*'],
          ['label' => 'Notifikasi', 'can' => 'notifications.view', 'route' => 'notifications.index', 'active' => 'notifications.*'],
          ['label' => 'Kesehatan Server', 'superadmin' => true, 'route' => 'system.server-health', 'active' => 'system.server-health'],
          ['label' => 'Koneksi API', 'superadmin' => true, 'route' => 'system.integrations.index', 'active' => 'system.integrations.*'],
          ['label' => 'Klien API', 'superadmin' => true, 'route' => 'system.api-clients.index', 'active' => 'system.api-clients.*'],
        ]],

        // Phase 13: konten website publik (modul landing/).
        ['label' => 'Landing Page', 'icon' => 'bx-globe', 'children' => [
          ['label' => 'Ringkasan & Pengaturan', 'can' => 'landing.view', 'route' => 'landing.admin.index', 'active' => ['landing.admin.index', 'landing.admin.settings.*']],
          ['label' => 'Slider / Banner', 'can' => 'landing.view', 'route' => 'landing.admin.banners.index', 'active' => 'landing.admin.banners.*'],
          ['label' => 'Tampilan Paket', 'can' => 'landing.view', 'route' => 'landing.admin.packages.index', 'active' => 'landing.admin.packages.*'],
          ['label' => 'Promo', 'can' => 'landing.view', 'route' => 'landing.admin.promos.index', 'active' => 'landing.admin.promos.*'],
          ['label' => 'Layanan Tambahan', 'can' => 'landing.view', 'route' => 'landing.admin.services.index', 'active' => 'landing.admin.services.*'],
          ['label' => 'Berita & Acara', 'can' => 'landing.view', 'route' => 'landing.admin.posts.index', 'active' => 'landing.admin.posts.*'],
          ['label' => 'Galeri', 'can' => 'landing.view', 'route' => 'landing.admin.gallery.index', 'active' => 'landing.admin.gallery.*'],
        ]],

        ['label' => 'Hak Akses & Audit', 'icon' => 'bx-shield-quarter', 'children' => [
          ['label' => 'Role & Permission', 'can' => 'access.roles', 'route' => 'roles.index', 'active' => 'roles.*'],
          ['label' => 'Akses User', 'can' => 'access.users', 'route' => 'users.index', 'active' => ['users.*']],
          ['label' => 'Riwayat Aktivitas', 'can' => 'audit.view', 'route' => 'audit-logs.index', 'active' => ['audit-logs.index', 'audit-logs.show']],
          ['label' => 'Riwayat Login', 'can' => 'audit.view', 'route' => 'audit-logs.logins', 'active' => 'audit-logs.logins'],
        ]],
      ];

      // Phase 10: tampilkan hanya menu yang boleh diakses; grup tanpa
      // submenu yang terlihat ikut disembunyikan.
      $authUser = auth()->user();
      // Akun mitra (role Gudang "mitra") hanya melihat halaman mitranya sendiri.
      if ($authUser?->isMitraAccount()) {
          $menu = [
              ['label' => 'Dashboard', 'icon' => 'bx-home-circle', 'route' => 'mitra-portal.index', 'active' => 'mitra-portal.index'],
              ['label' => 'Tagihan', 'icon' => 'bx-receipt', 'route' => 'mitra-portal.billings.index', 'active' => ['mitra-portal.billings.*', 'mitra-portal.invoice']],
              ['label' => 'Pertanyaan Tagihan', 'icon' => 'bx-support', 'route' => 'mitra-portal.discussions', 'active' => 'mitra-portal.discussions'],
              ['label' => 'Cashback', 'icon' => 'bx-wallet', 'route' => 'mitra-portal.shares', 'active' => 'mitra-portal.shares'],
              ['label' => 'Panduan', 'icon' => 'bx-book-open', 'route' => 'mitra-portal.guide', 'active' => 'mitra-portal.guide'],
          ];
      }
      $isCollector = $authUser && \App\Models\Collector::where('user_id', $authUser->id)->where('is_active', true)->exists();

      // Menu kerja utama per role tampil paling atas (setelah Dashboard), diambil dari grupnya.
      // Admin / operator / superadmin memakai urutan grup biasa (Pelanggan → Penagihan → Kasir → ...).
      $roleNames = $authUser ? $authUser->getRoleNames() : collect();
      $isStaff = $authUser && ($authUser->isSuperAdmin() || $roleNames->intersect([\App\Support\Permissions::ADMIN, \App\Support\Permissions::OPERATOR])->isNotEmpty());
      $workMenu = match (true) {
          ! $authUser || $isStaff || $authUser->isMitraAccount() => [],
          $isCollector || $roleNames->contains(\App\Support\Permissions::COLLECTOR) => [
              'collection.my.index' => 'bx-task', 'collection.app' => 'bx-mobile', 'billings.payment-matrix' => 'bx-table',
          ],
          $roleNames->contains(\App\Support\Permissions::CASHIER) => [
              'cashier.index' => 'bx-store-alt', 'cashier.report' => 'bx-spreadsheet', 'receipts.reprint-requests.index' => 'bx-printer',
          ],
          default => [],
      };
      if ($workMenu !== []) {
          $pinned = [];
          foreach ($menu as $i => $group) {
              foreach ($group['children'] ?? [] as $j => $child) {
                  if (isset($workMenu[$child['route']])) {
                      $pinned[$child['route']] = $child + ['icon' => $workMenu[$child['route']]];
                      unset($menu[$i]['children'][$j]);
                  }
              }
          }
          $pinned = array_values(array_filter(array_map(fn ($route) => $pinned[$route] ?? null, array_keys($workMenu))));
          if ($pinned !== []) {
              $menu = array_merge(
                  [array_shift($menu), ['header' => 'Menu Kerja']],
                  $pinned,
                  [['header' => 'Menu Lainnya']],
                  $menu,
              );
          }
      }
      $allowed = fn (array $item) => (! isset($item['can']) || ($authUser && $authUser->canAny(explode('|', $item['can']))))
          && (empty($item['collector']) || $isCollector)
          && (empty($item['superadmin']) || ($authUser && $authUser->isSuperAdmin()));
      $isActive = fn (array $item) => request()->routeIs(...(array) $item['active']);
      $visible = [];
      foreach ($menu as $item) {
          if (isset($item['header'])) {
              $visible[] = $item;
              continue;
          }
          if (isset($item['children'])) {
              $item['children'] = array_values(array_filter($item['children'], $allowed));
              if ($item['children'] === []) {
                  continue;
              }
              if (count($item['children']) === 1) {
                  $item = $item['children'][0] + ['icon' => $item['icon']];
                  $item['isActive'] = $isActive($item);
                  $visible[] = $item;
                  continue;
              }
              $item['isActive'] = collect($item['children'])->contains(fn ($child) => $isActive($child));
          } elseif (! $allowed($item)) {
              continue;
          } else {
              $item['isActive'] = $isActive($item);
          }
          $visible[] = $item;
      }
      // Judul bagian yang tidak diikuti menu apa pun ikut disembunyikan.
      $visible = array_values(array_filter($visible, fn ($item, $i) => ! isset($item['header'])
          || (isset($visible[$i + 1]) && ! isset($visible[$i + 1]['header'])), ARRAY_FILTER_USE_BOTH));
    @endphp

    @foreach($visible as $item)
      @if(isset($item['header']))
        <li class="menu-header small text-uppercase"><span class="menu-header-text">{{ $item['header'] }}</span></li>
      @elseif(isset($item['children']))
        <li class="menu-item {{ $item['isActive'] ? 'active open' : '' }}" data-badge-group>
          <a href="javascript:void(0);" class="menu-link menu-toggle">
            <i class="menu-icon tf-icons bx {{ $item['icon'] }}" aria-hidden="true"></i>
            <div>{{ $item['label'] }}</div>
          </a>
          <ul class="menu-sub">
            @foreach($item['children'] as $child)
              @php($childActive = $isActive($child))
              <li class="menu-item {{ $childActive ? 'active' : '' }}">
                <a href="{{ route($child['route']) }}" class="menu-link" @if($childActive) aria-current="page" @endif @isset($child['badge']) data-badge-key="{{ $child['badge'] }}" @endisset>
                  <div>{{ $child['label'] }}</div>
                </a>
              </li>
            @endforeach
          </ul>
        </li>
      @else
        <li class="menu-item {{ $item['isActive'] ? 'active' : '' }}">
          <a href="{{ route($item['route']) }}" class="menu-link" @if($item['isActive']) aria-current="page" @endif @isset($item['badge']) data-badge-key="{{ $item['badge'] }}" @endisset>
            <i class="menu-icon tf-icons bx {{ $item['icon'] }}" aria-hidden="true"></i>
            <div>{{ $item['label'] }}</div>
          </a>
        </li>
      @endif
    @endforeach

    {{-- Panduan selalu ada: isinya menyesuaikan hak akses user. Akun mitra memakai menu Panduan portalnya. --}}
    @unless($authUser?->isMitraAccount())
    <li class="menu-header small text-uppercase"><span class="menu-header-text">Bantuan</span></li>
    <li class="menu-item {{ request()->routeIs('guide.*') ? 'active' : '' }}">
      <a href="{{ route('guide.index') }}" class="menu-link" @if(request()->routeIs('guide.*')) aria-current="page" @endif>
        <i class="menu-icon tf-icons bx bx-book-open" aria-hidden="true"></i>
        <div>Panduan Pengguna</div>
      </a>
    </li>
    @endunless
  </ul>
</aside>
<!-- / Menu -->

@extends('layouts.app')

@section('title', 'Notifikasi')

@section('content')

<x-page-header title="Notifikasi" subtitle="Antrian & riwayat pesan WhatsApp (pelanggan) dan Telegram (admin)">
    <x-slot:actions>
        <x-live-indicator interval="20" />
        @can('configurations.manage')
        <a href="{{ route('configurations.index') }}#notifikasi" class="btn btn-outline-secondary">
            <i class="bx bx-cog me-1" aria-hidden="true"></i>Pengaturan
        </a>
        @endcan
        @can('notifications.manage')
        <form action="{{ route('notifications.dispatch') }}" method="POST" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-primary" @disabled($statusCounts['pending'] === 0)>
                <i class="bx bx-send me-1" aria-hidden="true"></i>Kirim Antrian Sekarang
                @if($statusCounts['pending'] > 0)
                    <span class="badge bg-white text-primary ms-1">{{ $statusCounts['pending'] }}</span>
                @endif
            </button>
        </form>
        @endcan
    </x-slot:actions>
</x-page-header>

{{-- Status channel --}}
<div class="row g-3 mb-4">
    @foreach($channels as $channel => $info)
        @php($driverName = $info['driver']->name())
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-body d-flex gap-3 align-items-start">
                    <span class="avatar flex-shrink-0">
                        <span class="avatar-initial rounded bg-label-{{ $info['enabled'] ? 'success' : 'secondary' }}">
                            <i class="bx {{ $channel === 'whatsapp' ? 'bxl-whatsapp' : 'bxl-telegram' }}" aria-hidden="true"></i>
                        </span>
                    </span>
                    <div>
                        <h2 class="h6 mb-1">
                            {{ \App\Models\NotificationLog::CHANNELS[$channel] }}
                            <span class="badge bg-label-{{ $info['enabled'] ? 'success' : 'secondary' }} ms-1">{{ $info['enabled'] ? 'Aktif' : 'Nonaktif' }}</span>
                        </h2>
                        <p class="small text-muted mb-0">
                            {{ $channel === 'whatsapp' ? 'Tagihan baru, pengingat, dan bukti bayar ke pelanggan.' : 'Info pembayaran masuk & generate billing ke admin.' }}
                            Driver: <strong>{{ $driverName }}</strong>.
                            @if($driverName === 'log')
                                <span class="text-warning">Mode uji — pesan hanya dicatat ke log, tidak benar-benar dikirim.</span>
                            @elseif(! $info['driver']->isConfigured())
                                <span class="text-danger">Token belum diatur di .env.</span>
                            @endif
                        </p>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    @foreach(['pending' => ['bx-time', 'warning'], 'sent' => ['bx-check-circle', 'success'], 'failed' => ['bx-error', 'danger']] as $status => [$icon, $color])
        <div class="col-sm-4">
            <x-stat :label="\App\Models\NotificationLog::STATUSES[$status]" :value="$statusCounts[$status]" :icon="$icon" :color="$color"
                    :href="route('notifications.index', ['status' => $status])" />
        </div>
    @endforeach
</div>

<x-filter :action="route('notifications.index')">
    <div class="col-md-2">
        <label for="filter-status" class="form-label">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\NotificationLog::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label for="filter-channel" class="form-label">Channel</label>
        <select id="filter-channel" name="channel" class="form-select">
            <option value="">Semua</option>
            @foreach(\App\Models\NotificationLog::CHANNELS as $value => $label)
                <option value="{{ $value }}" @selected(request('channel') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label for="filter-type" class="form-label">Jenis</label>
        <select id="filter-type" name="type" class="form-select">
            <option value="">Semua jenis</option>
            @foreach(\App\Models\NotificationLog::TYPES as $value => $label)
                <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <x-form.search label="Cari" placeholder="Nama, nomor, atau invoice" col="col-md-3" />
</x-filter>

<div data-live-region="logs">
<x-table>
    <caption class="visually-hidden">Riwayat notifikasi, terbaru di atas</caption>
    <thead>
        <tr>
            <th scope="col">Waktu</th>
            <th scope="col">Penerima</th>
            <th scope="col">Jenis</th>
            <th scope="col">Pesan</th>
            <th scope="col">Status</th>
            <th scope="col" class="text-end">Aksi</th>
        </tr>
    </thead>
    <tbody>
        @forelse($logs as $log)
            <tr>
                <td class="text-nowrap small">
                    {{ $log->created_at->format('d/m/Y H:i') }}
                    @if($log->sent_at)
                        <span class="text-muted d-block">kirim {{ $log->sent_at->format('H:i') }}</span>
                    @endif
                </td>
                <td>
                    <span class="fw-semibold">{{ $log->recipient_name ?: '-' }}</span>
                    <small class="text-muted d-block">
                        <i class="bx {{ $log->channel === 'whatsapp' ? 'bxl-whatsapp' : 'bxl-telegram' }}" aria-hidden="true"></i>
                        <span class="visually-hidden">{{ $log->channelLabel() }}:</span>
                        {{ $log->recipient }}
                    </small>
                </td>
                <td>
                    {{ $log->typeLabel() }}
                    @if($log->billing)
                        <a href="{{ route('billings.show', $log->billing_id) }}" class="small d-block">{{ $log->billing->invoice_number }}</a>
                    @endif
                </td>
                <td style="min-width: 220px; max-width: 360px;">
                    <details>
                        <summary class="small">{{ \Illuminate\Support\Str::limit(strtok($log->message, "\n"), 50) }}</summary>
                        <pre class="small mb-0 mt-2 text-wrap" style="white-space: pre-wrap; font-family: inherit;">{{ $log->message }}</pre>
                    </details>
                </td>
                <td>
                    <x-status-badge type="notification" :status="$log->status" />
                    @if($log->attempts > 1)
                        <small class="text-muted d-block">{{ $log->attempts }}× percobaan</small>
                    @endif
                    @if($log->status === 'failed' && $log->last_error)
                        <small class="text-danger d-block">{{ \Illuminate\Support\Str::limit($log->last_error, 80) }}</small>
                    @endif
                </td>
                <td class="text-end">
                    @can('notifications.manage')
                    @if($log->canResend())
                        <form action="{{ route('notifications.resend', $log) }}" method="POST" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                {{ $log->status === 'failed' ? 'Kirim Ulang' : 'Kirim' }}<span class="visually-hidden"> pesan ke {{ $log->recipient }}</span>
                            </button>
                        </form>
                    @endif
                    @endcan
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6">
                    <x-empty text="Belum ada notifikasi." />
                </td>
            </tr>
        @endforelse
    </tbody>
</x-table>

<div class="mt-3">
    {{ $logs->links() }}
</div>
</div>

{{-- Pesan uji untuk memastikan provider berjalan --}}
@can('notifications.manage')
<x-card title="Kirim Pesan Uji" subtitle="Pastikan nomor/bot sudah benar sebelum notifikasi diaktifkan." class="mt-4">
    <form action="{{ route('notifications.test') }}" method="POST" novalidate>
        @csrf
        <div class="row">
            <div class="col-md-3">
                <x-form.select name="channel" label="Channel" :options="\App\Models\NotificationLog::CHANNELS" selected="whatsapp" :placeholder="null" required />
            </div>
            <div class="col-md-4">
                <x-form.input name="recipient" label="Penerima" required placeholder="081234567890 / chat id"
                              help="WhatsApp: nomor HP. Telegram: chat ID." />
            </div>
            <div class="col-md-5">
                <x-form.textarea name="message" label="Pesan" rows="2" required>Tes notifikasi dari Skytama Billing.</x-form.textarea>
            </div>
        </div>
        <div class="text-end">
            <button type="submit" class="btn btn-outline-primary">
                <i class="bx bx-paper-plane me-1" aria-hidden="true"></i>Kirim Pesan Uji
            </button>
        </div>
    </form>
</x-card>
@endcan

@endsection

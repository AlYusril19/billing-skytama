@extends('layouts.app')

@section('title', 'Portal Pelanggan')

@section('content')

<x-page-header title="Portal Pelanggan" subtitle="Akun login pelanggan, permintaan aktivasi, dan permintaan ubah data" />

@if(session('portal_link'))
    <div class="alert alert-warning" role="status">
        <label for="portal-link" class="form-label fw-semibold">Link aktivasi (sekali pakai, 24 jam). Kirim manual ke pelanggan:</label>
        <div class="input-group">
            <input type="text" id="portal-link" class="form-control" value="{{ session('portal_link') }}" readonly>
            <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('portal-link').value); this.textContent='Tersalin'">Salin</button>
        </div>
    </div>
@endif

{{-- Permintaan aktivasi mandiri --}}
<x-card title="Permintaan aktivasi ({{ $requests->count() }})" subtitle="No. Pelanggan, NIK, dan No. HP sudah cocok dengan data customer. Setujui untuk mengirim link aktivasi ke WhatsApp terdaftar." class="mb-4">
    @forelse($requests as $account)
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-bottom">
            <div>
                <a href="{{ route('customers.show', $account->customer_id) }}" class="fw-semibold"><x-customer-name :customer="$account->customer" /></a>
                <small class="text-muted d-block">{{ $account->customer?->customer_code }} · {{ $account->customer?->phone }} · diajukan {{ $account->requested_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</small>
            </div>
            @can('portal.manage')
                <div class="d-flex flex-wrap gap-2">
                    <form action="{{ route('portal-admin.invite', $account->customer_id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-primary">Setujui & Kirim Link</button>
                    </form>
                    <form action="{{ route('portal-admin.reject', $account) }}" method="POST" class="d-flex gap-1">
                        @csrf
                        <label for="reject-{{ $account->id }}" class="visually-hidden">Alasan penolakan</label>
                        <input type="text" id="reject-{{ $account->id }}" name="reason" class="form-control form-control-sm" placeholder="Alasan tolak" required maxlength="255">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Tolak</button>
                    </form>
                </div>
            @endcan
        </div>
    @empty
        <x-empty text="Tidak ada permintaan aktivasi." />
    @endforelse
</x-card>

{{-- Permintaan ubah data --}}
<x-card title="Permintaan ubah data ({{ $changes->count() }})" class="mb-4">
    @forelse($changes as $change)
        <div class="py-2 border-bottom">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <a href="{{ route('customers.show', $change->customer_id) }}" class="fw-semibold"><x-customer-name :customer="$change->customer" /></a>
                    <small class="text-muted">{{ $change->customer?->customer_code }} · {{ $change->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</small>
                    @foreach($change->new_values as $field => $value)
                        <div class="small">
                            <span class="text-muted">{{ $fields[$field] ?? $field }}:</span>
                            <del class="text-muted">{{ $change->old_values[$field] ?? '-' }}</del> → <strong>{{ $value }}</strong>
                        </div>
                    @endforeach
                    @if($change->reason)<div class="small text-muted">Keterangan: {{ $change->reason }}</div>@endif
                </div>
                @can('portal.manage')
                    <div class="d-flex flex-column gap-1">
                        <form action="{{ route('portal-admin.changes.approve', $change) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success w-100">Setujui</button>
                        </form>
                        <form action="{{ route('portal-admin.changes.reject', $change) }}" method="POST" class="d-flex gap-1">
                            @csrf
                            <label for="change-note-{{ $change->id }}" class="visually-hidden">Alasan penolakan</label>
                            <input type="text" id="change-note-{{ $change->id }}" name="review_note" class="form-control form-control-sm" placeholder="Alasan tolak" required maxlength="255">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Tolak</button>
                        </form>
                    </div>
                @endcan
            </div>
        </div>
    @empty
        <x-empty text="Tidak ada permintaan ubah data." />
    @endforelse
</x-card>

{{-- Akun --}}
<x-card title="Akun portal">
    <form method="GET" class="row g-2 mb-3" role="search" data-live-filter>
        <div class="col-md-7">
            <label for="search" class="visually-hidden">Cari customer</label>
            <input type="search" id="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Cari nama / kode / HP">
        </div>
        <div class="col-md-5">
            <label for="status" class="visually-hidden">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">Semua status</option>
                @foreach($statuses as $value => $label)
                    @continue($value === 'requested')
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="visually-hidden">Terapkan filter</button>
    </form>

    <x-table>
        <caption class="visually-hidden">Akun portal pelanggan</caption>
        <thead>
            <tr>
                <th scope="col">Customer</th>
                <th scope="col">Status</th>
                <th scope="col">Login terakhir</th>
            </tr>
        </thead>
        <tbody>
            @forelse($accounts as $account)
                <tr>
                    <td>
                        <a href="{{ route('customers.show', $account->customer_id) }}" class="fw-semibold"><x-customer-name :customer="$account->customer" /></a>
                        <small class="text-muted d-block">{{ $account->customer?->customer_code }}</small>
                    </td>
                    <td>{{ $account->statusLabel() }}</td>
                    <td class="small">{{ $account->last_login_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="3"><x-empty text="Belum ada akun portal. Undang customer dari halaman detail customer." /></td></tr>
            @endforelse
        </tbody>
    </x-table>
    <div class="mt-3">{{ $accounts->links() }}</div>
</x-card>

@endsection

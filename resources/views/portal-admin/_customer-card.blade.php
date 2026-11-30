{{-- Kartu akun portal di detail customer (Phase 12). --}}
@php($portalAccount = $customer->portalAccount)
<x-card title="Portal Pelanggan" class="mt-4">
    @if(session('portal_link'))
        <div class="alert alert-warning small" role="status">
            <label for="portal-link" class="form-label fw-semibold mb-1">Link aktivasi (sekali pakai, 24 jam). Kirim manual ke pelanggan:</label>
            <div class="input-group input-group-sm">
                <input type="text" id="portal-link" class="form-control" value="{{ session('portal_link') }}" readonly>
                <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('portal-link').value); this.textContent='Tersalin'">Salin</button>
            </div>
        </div>
    @endif

    @if(! $portalAccount)
        <p class="small text-muted">Customer belum punya akun portal.</p>
    @else
        <dl class="row small mb-2">
            <dt class="col-5 text-muted fw-normal">Status</dt>
            <dd class="col-7 mb-1">{{ $portalAccount->statusLabel() }}</dd>
            @if($portalAccount->last_login_at)
                <dt class="col-5 text-muted fw-normal">Login terakhir</dt>
                <dd class="col-7 mb-1">{{ $portalAccount->last_login_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</dd>
            @endif
            @if($portalAccount->disabled_reason)
                <dt class="col-5 text-muted fw-normal">Alasan nonaktif</dt>
                <dd class="col-7 mb-1">{{ $portalAccount->disabled_reason }}</dd>
            @endif
        </dl>
    @endif

    @can('portal.manage')
        @if(! $customer->trashed())
            @if(! $portalAccount || in_array($portalAccount->status, ['requested', 'invited'], true))
                <form action="{{ route('portal-admin.invite', $customer) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="bx bxl-whatsapp me-1" aria-hidden="true"></i>{{ ! $portalAccount ? 'Undang ke Portal' : ($portalAccount->status === 'requested' ? 'Setujui & Kirim Link' : 'Kirim Ulang Undangan') }}
                    </button>
                </form>
            @endif
            @if($portalAccount && $portalAccount->status === 'disabled')
                <form action="{{ route('portal-admin.enable', $portalAccount) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-success">Aktifkan Kembali</button>
                </form>
            @elseif($portalAccount && $portalAccount->status !== 'requested')
                <form action="{{ route('portal-admin.disable', $portalAccount) }}" method="POST" class="d-flex gap-2 mt-2">
                    @csrf
                    <label for="disable-reason" class="visually-hidden">Alasan menonaktifkan</label>
                    <input type="text" id="disable-reason" name="reason" class="form-control form-control-sm" placeholder="Alasan menonaktifkan" required maxlength="255">
                    <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">Nonaktifkan</button>
                </form>
            @endif
        @endif
    @endcan
</x-card>

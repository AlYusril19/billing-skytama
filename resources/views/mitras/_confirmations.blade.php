{{-- Konfirmasi pembayaran manual dari portal mitra. $confirmations, $showMitra (bool), $canDecide (bool) --}}
<x-table>
    <caption class="visually-hidden">Konfirmasi pembayaran mitra</caption>
    <thead>
        <tr>
            @if($showMitra)<th scope="col">Mitra</th>@endif
            <th scope="col">Invoice</th>
            <th scope="col" class="text-end">Nominal</th>
            <th scope="col">Dari bank</th>
            <th scope="col">Ke rekening</th>
            <th scope="col">Bukti</th>
            <th scope="col">Status</th>
        </tr>
    </thead>
    <tbody>
        @foreach($confirmations as $c)
            <tr>
                @if($showMitra)<td><a href="{{ route('mitras.show', $c->customer_service_id) }}#konfirmasi-bayar">{{ $c->customerService?->customer?->name }}</a></td>@endif
                <td>
                    @can('billings.view')
                        <a href="{{ route('billings.show', $c->billing_id) }}">{{ $c->billing?->invoice_number }}</a>
                    @else
                        {{ $c->billing?->invoice_number }}
                    @endcan
                    <small class="d-block text-muted">sisa @rupiah($c->billing?->outstandingAmount() ?? 0)</small>
                </td>
                <td class="text-end">@rupiah($c->amount)<small class="d-block text-muted">transfer {{ $c->transfer_date->format('d/m/Y') }}</small></td>
                <td class="small">{{ $c->senderLabel() }}@if($c->reference_number)<small class="d-block text-muted">ref {{ $c->reference_number }}</small>@endif
                    @if($c->notes)<small class="d-block text-muted">{{ $c->notes }}</small>@endif</td>
                <td class="small">{{ $c->destinationLabel() ?? '-' }}</td>
                <td><a href="{{ route('mitras.confirmations.proof', $c) }}" class="btn btn-sm btn-outline-secondary" data-proof-viewer
                       data-proof-type="{{ $c->proofIsImage() ? 'image' : 'pdf' }}" data-proof-title="Bukti transfer {{ $c->billing?->invoice_number }} · Rp {{ number_format((float) $c->amount, 0, ',', '.') }}">
                    <i class="bx {{ $c->proofIsImage() ? 'bx-image' : 'bx-file' }} me-1" aria-hidden="true"></i>Lihat</a></td>
                <td style="min-width: 220px">
                    <span class="badge bg-label-{{ $c->statusColor() }}">{{ $c->statusLabel() }}</span>
                    <small class="d-block text-muted">{{ $c->submitter?->name ?? '-' }}, {{ $c->created_at->format('d/m/Y H:i') }}</small>
                    @if($c->decision_note)<small class="d-block">{{ $c->decision_note }}</small>@endif
                    @if($c->status === 'approved' && $c->payment_id && \App\Services\Payment\PaymentCancellationService::canRequest(auth()->user()))
                        <a href="{{ route('payments.cancel', $c->payment_id) }}" class="btn btn-sm btn-outline-danger mt-1"><i class="bx bx-x-circle me-1" aria-hidden="true"></i>Batalkan pembayaran</a>
                    @endif
                    @if($c->isPending() && $canDecide)
                        <div class="d-flex flex-wrap gap-1 mt-2">
                            <form action="{{ route('mitras.confirmations.approve', $c) }}" method="POST"
                                  onsubmit="return confirm('Catat pembayaran Rp {{ number_format((float) $c->amount, 0, ',', '.') }} untuk {{ $c->billing?->invoice_number }}? Pastikan dana sudah masuk di mutasi.')">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-success">Terima</button>
                            </form>
                            <details>
                                <summary class="btn btn-sm btn-outline-danger">Tolak</summary>
                                <form action="{{ route('mitras.confirmations.reject', $c) }}" method="POST" class="mt-2">
                                    @csrf
                                    <label class="form-label small" for="reject-{{ $c->id }}">Alasan (dikirim ke mitra)</label>
                                    <textarea id="reject-{{ $c->id }}" name="decision_note" rows="2" maxlength="500" required class="form-control form-control-sm mb-2"></textarea>
                                    <button type="submit" class="btn btn-sm btn-danger">Tolak konfirmasi</button>
                                </form>
                            </details>
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</x-table>
<x-proof-viewer />

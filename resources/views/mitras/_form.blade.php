{{-- Form mitra reseller (daftar & ubah). Variabel: $service (relasi customer = data mitra), $creating. --}}
@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<x-card title="Data mitra" subtitle="Diisi langsung di sini; mitra tidak tercampur dengan pelanggan di menu Pelanggan. Pelanggan milik mitra dikelola di sistem mitra sendiri." class="mb-4">
    @php($customer = $service->customer)
    @php($linkedAccount = $customer?->mitra_user_id ? \App\Models\User::find($customer->mitra_user_id) : null)
    <div class="row">
        @if($linkedAccount)
            {{-- Sudah tertaut: akun & email terkunci (tidak bisa diganti dari sini). --}}
            <div class="col-12 mb-3">
                <p class="form-label mb-1">Akun Gudang (role mitra)</p>
                <p class="mb-0"><i class="bx bx-lock-alt me-1" aria-hidden="true"></i>{{ $linkedAccount->name }} — {{ $linkedAccount->email }}</p>
                <p class="form-text mb-0">Akun login sudah ditautkan dan terkunci (tidak bisa diganti). Data kontak di bawah tetap bisa diubah.</p>
            </div>
        @else
        <div class="col-12">
            <x-form.select name="mitra_user_id" label="Akun Gudang (role mitra)" id="mitra-account" placeholder="-- Tanpa akun login --"
                           help="Akun mitra di web gudang. Akun ini login ke Billing dan hanya melihat halaman mitranya sendiri (invoice, cashback, status koneksi). Data di bawah terisi dari akun Gudang; boleh diubah.">
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" data-name="{{ $account->name }}" data-email="{{ $account->email }}"
                            data-phone="{{ $account->nohp }}" data-address="{{ $account->alamat }}"
                            @selected((string) old('mitra_user_id', $selectedAccount) === (string) $account->id)>
                        {{ $account->name }} — {{ $account->email }}
                    </option>
                @endforeach
            </x-form.select>
            @if($accounts->isEmpty())
                <p class="form-text mt-n2">Belum ada akun Gudang ber-role mitra yang bisa ditautkan (akun muncul setelah login pertama ke Billing).</p>
            @endif
        </div>
        @endif
        <div class="col-md-6">
            <x-form.input name="name" label="Nama Mitra" :value="$customer?->name" required maxlength="255" placeholder="mis. CV Net Sukamaju" />
        </div>
        <div class="col-md-6">
            <x-form.input name="pic" label="Penanggung Jawab (PIC)" :value="$customer?->pic" maxlength="255" />
        </div>
        <div class="col-md-6">
            <x-form.input name="phone" label="No. HP / WhatsApp" :value="$customer?->phone" maxlength="30" />
        </div>
        <div class="col-md-6">
            <x-form.input type="email" name="email" label="Email" :value="$customer?->email" maxlength="255" />
        </div>
        <div class="col-12">
            <x-form.textarea name="address" label="Alamat" rows="2">{{ $customer?->address }}</x-form.textarea>
        </div>
        @if($creating)
            <div class="col-md-6">
                <x-form.input type="date" name="activation_date" label="Tanggal Mulai" :value="today()->toDateString()" />
            </div>
        @else
            <div class="col-md-6">
                <x-form.select name="status" label="Status" :placeholder="null"
                               :options="['active' => 'Aktif', 'suspended' => 'Suspend', 'terminated' => 'Putus']"
                               :selected="old('status', $service->status)" help="Mitra suspend / putus tidak dipantau IP-nya." />
            </div>
            <div class="col-md-6">
                <p class="form-label mb-1">Kode</p>
                <p class="mb-0">{{ $customer?->customer_code }} · {{ $service->service_number }}</p>
            </div>
        @endif
    </div>
</x-card>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const account = document.getElementById('mitra-account');
    if (!account) { return; }
    account.addEventListener('change', function () {
        const opt = account.selectedOptions[0];
        if (!opt || !opt.value) { return; }
        const fill = (name, value) => {
            const field = document.querySelector('[name="' + name + '"]');
            if (field && value && !field.value.trim()) { field.value = value; }
        };
        fill('name', opt.dataset.name);
        fill('email', opt.dataset.email);
        fill('phone', opt.dataset.phone);
        fill('address', opt.dataset.address);
    });
});
</script>
@endpush

<x-card title="Bandwidth & tarif" subtitle="Dipakai saat membuat invoice bulanan mitra ini." class="mb-4">
    @include('customer-services._dedicated-pricing', [
        'id' => 'mitra-pricing',
        'mitra' => true,
        'pricing' => [
            'components' => $service->price_components,
            'bandwidth_down' => $service->bandwidth_down,
            'bandwidth_up' => $service->bandwidth_up,
        ],
        'showCashback' => true,
        'cashback' => ['day' => $service->cashback_payout_day],
        'internet' => [
            'price_per_mbps' => $service->price_per_mbps !== null ? (float) $service->price_per_mbps : '',
            'default' => app(\App\Services\Configuration\ConfigurationService::class)->get('mitra_price_per_mbps', 0),
            'editing' => ! $creating,
        ],
    ])

    <x-form.textarea name="notes" label="Catatan" rows="2">{{ $service->notes }}</x-form.textarea>
</x-card>

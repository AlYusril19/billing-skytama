@extends('layouts.app')

@section('title', 'Konfigurasi')

@php
    $selectOptions = [
        'billing_mode' => [
            'global' => 'Global — semua layanan jatuh tempo di tanggal penagihan periode',
            'per_service' => 'Per layanan — jatuh tempo mengikuti tanggal tagih tiap layanan',
        ],
        'auto_generate_enabled' => [
            '0' => 'Nonaktif — generate manual dari menu Periode',
            '1' => 'Aktif — periode & billing dibuat otomatis setiap bulan',
        ],
        'prorate_enabled' => [
            '0' => 'Nonaktif — tagihan selalu penuh per bulan',
            '1' => 'Aktif — tagih sesuai hari layanan saat aktivasi, suspend & restore',
        ],
        'notification_whatsapp_enabled' => ['0' => 'Nonaktif', '1' => 'Aktif'],
        'notification_telegram_enabled' => ['0' => 'Nonaktif', '1' => 'Aktif'],
        'notify_invoice_issued' => ['0' => 'Tidak', '1' => 'Ya'],
        'notify_payment_received' => ['0' => 'Tidak', '1' => 'Ya'],
        'customer_code_reset' => [
            'never' => 'Tidak pernah — nomor terus berlanjut',
            'yearly' => 'Setiap tahun — mulai lagi dari nomor awal',
            'monthly' => 'Setiap bulan — mulai lagi dari nomor awal',
        ],
    ];

    $fieldHelp = [
        'telegram_admin_chat_ids' => 'Dapatkan chat ID dengan mengirim pesan ke bot, lalu buka getUpdates. Pisahkan beberapa admin dengan koma.',
        'telegram_network_chat_ids' => 'Grup teknisi/NOC penerima notifikasi router down, router pulih, dan gangguan massal. Kosongkan untuk memakai chat ID admin.',
        'notify_due_reminder_days' => 'Contoh "3,1" = H-3 dan H-1. Kosongkan untuk menonaktifkan.',
        'notify_overdue_days' => 'Contoh "1,7" = 1 dan 7 hari setelah jatuh tempo. Kosongkan untuk menonaktifkan.',
        'customer_code_prefix' => 'Huruf/angka, maks. 10. Contoh: SKY, SMU, NET.',
        'due_after_days' => 'Tagihan tetap terbit di tanggal tagihan; pelanggan dihitung telat setelah jatuh tempo. Contoh tanggal tagihan 5 + 10 hari = jatuh tempo tanggal 15 (telat mulai tanggal 16). 0 = jatuh tempo sama dengan tanggal tagihan. Tagihan yang belum lunas ikut digeser saat angka ini diubah. Nominal tagihan tidak berubah.',
        'suspend_after_days' => 'Dihitung dari jatuh tempo, bukan dari tanggal tagihan.',
        'dedicated_admin_fee_percent' => 'Tarif bawaan layanan dedicated/mitra baru, dihitung dari harga pokok. Bisa diubah per pelanggan. Contoh 10 atau 2.5.',
        'dedicated_bhp_uso_percent' => 'Tarif bawaan BHP USO dari harga pokok (mis. 1.75). Bisa diubah per pelanggan; layanan yang sudah ada tidak berubah.',
        'mitra_price_per_mbps' => 'Harga internet mitra reseller per Mbps per bulan (Rp), bawaan saat mendaftarkan mitra. Bisa beda per mitra dan per tanggal berlaku (upgrade).',
        'mitra_prorate_days' => 'Pembagi hari tagihan internet mitra: baris bandwidth = Mbps × harga/Mbps × hari / angka ini (30 seperti invoice manual). 0 = jumlah hari bulan itu.',
        'customer_code_format' => 'Gabungan token dan tanda - / . _ — wajib memuat {NOMOR}.',
        'customer_code_digits' => '3–10 digit, diisi nol di depan. Contoh 4 → 0001.',
        'customer_code_start' => 'Mis. 1001 agar kode tidak terlihat dimulai dari 1. Bila lebih kecil dari nomor terakhir, nomor terakhir dilanjutkan.',
    ];

    $numberRange = [
        'billing_day' => [1, 28],
        'auto_generate_day' => [1, 28],
        'suspend_after_days' => [0, 365],
        'due_after_days' => [0, 28],
        'customer_code_digits' => [3, 10],
        'customer_code_start' => [1, 999999999],
    ];

    $groups = [
        'Perusahaan' => [$companyConfigurations, 'Ditampilkan pada invoice.'],
        'Penagihan' => [$billingConfigurations, 'Aturan pembuatan tagihan dan suspend.'],
        'Notifikasi' => [$notificationConfigurations, 'WhatsApp ke pelanggan & Telegram ke admin. Token provider diatur di file .env.'],
        'Kode Pelanggan' => [$customerConfigurations, 'Format ID pelanggan baru. Kode pelanggan yang sudah ada tidak berubah.'],
        'Layanan' => [$serviceConfigurations, null],
        'Umum' => [$generalConfigurations, null],
    ];
@endphp

@section('content')

<x-page-header title="Konfigurasi" subtitle="Pengaturan perusahaan, penagihan, dan aplikasi" />

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Konfigurasi belum tersimpan.</strong> Periksa kembali isian yang ditandai merah.
    </div>
@endif

<form action="{{ route('configurations.update') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @method('PUT')

    @foreach($groups as $title => [$configurations, $subtitle])
        @continue($configurations->isEmpty())

        <x-card :title="$title" :subtitle="$subtitle" class="mb-4" id="{{ \Illuminate\Support\Str::slug($title) }}">
            <div class="row">
                @foreach($configurations as $configuration)
                    @php
                        $key = $configuration->key;
                        $field = "configurations[{$key}]";
                        $errorKey = "configurations.{$key}";
                        $label = $configuration->description ?: \Illuminate\Support\Str::headline($key);
                    @endphp

                    <div class="{{ $configuration->type === 'text' ? 'col-12' : 'col-md-6' }}">
                        @if($configuration->type === 'text')
                            <x-form.textarea :name="$field" :label="$label" rows="6" id="cfg-{{ $key }}"
                                             aria-describedby="cfg-placeholders">{{ $configuration->value }}</x-form.textarea>

                        @elseif($key === 'company_logo')
                            <div class="mb-3">
                                <label for="cfg-{{ $key }}" class="form-label">{{ $label }}</label>
                                <input id="cfg-{{ $key }}" type="file" name="{{ $field }}" accept=".jpg,.jpeg,.png,.webp"
                                       class="form-control @error($errorKey) is-invalid @enderror"
                                       aria-describedby="cfg-{{ $key }}-help">
                                <div id="cfg-{{ $key }}-help" class="form-text">JPG/PNG/WEBP, maks 2 MB. Kosongkan bila tidak diganti.</div>
                                @error($errorKey)<div class="invalid-feedback">{{ $message }}</div>@enderror

                                @if($configuration->value)
                                    <img src="{{ \Illuminate\Support\Str::startsWith($configuration->value, ['http://', 'https://']) ? $configuration->value : asset('storage/'.$configuration->value) }}"
                                         alt="Logo perusahaan saat ini" class="mt-2 border rounded p-1" style="max-height: 70px; max-width: 220px;">
                                @endif
                            </div>

                        @elseif($key === 'prorate_enabled')
                            {{-- Hanya pemegang billing.prorate yang dapat mengubah (select disabled tidak ikut terkirim). --}}
                            <x-form.select :name="$field" :label="$label" :options="$selectOptions[$key]"
                                           :selected="$configuration->value" :placeholder="null" id="cfg-{{ $key }}"
                                           :disabled="! auth()->user()->can('billing.prorate')"
                                           help="Perubahan hanya berlaku untuk tagihan baru; tagihan lama menyimpan rincian perhitungannya." />

                        @elseif(isset($selectOptions[$key]))
                            <x-form.select :name="$field" :label="$label" :options="$selectOptions[$key]"
                                           :selected="$configuration->value" :placeholder="null" id="cfg-{{ $key }}" />

                        @elseif($key === 'company_address')
                            <x-form.textarea :name="$field" :label="$label" rows="2" id="cfg-{{ $key }}">{{ $configuration->value }}</x-form.textarea>

                        @else
                            @php([$min, $max] = $numberRange[$key] ?? [null, null])
                            <x-form.input :name="$field" :label="$label" :value="$configuration->value" id="cfg-{{ $key }}"
                                          :type="$configuration->type === 'integer' ? 'number' : ($key === 'company_email' ? 'email' : 'text')"
                                          :min="$min" :max="$max" :help="$fieldHelp[$key] ?? null" />
                        @endif
                    </div>
                @endforeach
            </div>

            @if($title === 'Notifikasi')
                <div class="alert alert-info small mb-0" role="note" id="cfg-placeholders">
                    <p class="mb-2">
                        Pesan dikirim scheduler setiap menit pada pukul 07:00–21:00 WIB; pengingat dibuat setiap hari pukul 08:00.
                        Riwayat & pesan uji ada di menu <a href="{{ route('notifications.index') }}">Notifikasi</a>.
                    </p>
                    <p class="mb-1"><strong>Kode yang bisa dipakai di template:</strong></p>
                    <ul class="mb-0 ps-3 row row-cols-md-2">
                        @foreach(\App\Services\Notification\NotificationSettings::PLACEHOLDERS as $code => $meaning)
                            <li class="col"><code>{{ $code }}</code> {{ $meaning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($title === 'Kode Pelanggan')
                <div class="alert alert-info small mb-0" role="note">
                    <p class="mb-2">
                        Kode pelanggan berikutnya: <strong class="font-monospace fs-6" id="customer-code-preview"
                            data-saved="{{ $customerCodePreview }}" data-last='@json($customerCodeLast)'
                            data-now='@json(['Y' => now('Asia/Jakarta')->format('Y'), 'y' => now('Asia/Jakarta')->format('y'), 'm' => now('Asia/Jakarta')->format('m')])'>{{ $customerCodePreview }}</strong>
                        <span class="text-muted" id="customer-code-preview-note" hidden>(pratinjau, belum disimpan)</span>
                    </p>
                    <p class="mb-1"><strong>Token pola:</strong></p>
                    <ul class="mb-2 ps-3 row row-cols-md-2">
                        @foreach(\App\Services\Customer\CustomerCodeGenerator::TOKENS as $token => $meaning)
                            <li class="col"><code>{{ $token }}</code> {{ $meaning }}</li>
                        @endforeach
                    </ul>
                    <p class="mb-0">Contoh: prefix <code>SKY</code>, pola <code>{PREFIX}-{TH}{BULAN}-{NOMOR}</code>, 4 digit → <code>SKY-2612-0001</code>.
                        Kode lama tetap dipakai untuk login portal, kwitansi, dan pencarian.</p>
                </div>
            @endif

            @if($title === 'Penagihan')
                <div class="alert alert-info small mb-0" role="note">
                    <strong>Generate otomatis</strong> berjalan setiap hari pukul 01:00 WIB mulai tanggal generate.
                    Periode bulan berjalan dibuat otomatis (jatuh tempo = tanggal penagihan global), lalu hanya layanan aktif
                    yang belum punya tagihan di periode itu yang ditagih. Server harus menjalankan
                    <code>php artisan schedule:run</code> setiap menit.
                </div>
            @endif
        </x-card>
    @endforeach

    <div class="d-flex justify-content-end mb-4">
        <x-button.save>Simpan Konfigurasi</x-button.save>
    </div>
</form>

@endsection

@push('scripts')
<script>
    // Pratinjau kode pelanggan berikutnya saat pengaturan diubah (rumus sama dengan CustomerCodeGenerator).
    (function () {
        var out = document.getElementById('customer-code-preview');
        if (!out) return;
        var note = document.getElementById('customer-code-preview-note');
        var last = JSON.parse(out.dataset.last || '{}'), now = JSON.parse(out.dataset.now || '{}');
        var ids = ['prefix', 'format', 'digits', 'start', 'reset'];
        var el = function (k) { return document.getElementById('cfg-customer_code_' + k); };

        function render() {
            var v = {};
            ids.forEach(function (k) { v[k] = el(k) ? String(el(k).value || '').trim() : ''; });
            var format = v.format.toUpperCase();
            if (format.indexOf('{NOMOR}') < 0) { out.textContent = 'Pola wajib memuat {NOMOR}'; note.hidden = true; return; }
            var digits = Math.max(1, Math.min(10, parseInt(v.digits, 10) || 6));
            var start = Math.max(1, parseInt(v.start, 10) || 1);
            var number = Math.max((last[v.reset] || 0) + 1, start);
            var code = format.split('{PREFIX}').join(v.prefix.toUpperCase())
                .split('{TAHUN}').join(now.Y).split('{TH}').join(now.y).split('{BULAN}').join(now.m)
                .split('{NOMOR}').join(String(number).padStart(digits, '0'));
            out.textContent = code;
            note.hidden = code === out.dataset.saved;
        }

        ids.forEach(function (k) { if (el(k)) { el(k).addEventListener('input', render); el(k).addEventListener('change', render); } });
    })();
</script>
@endpush

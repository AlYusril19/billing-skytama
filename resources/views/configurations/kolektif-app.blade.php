@extends('layouts.app')

@section('title', 'Aplikasi Kolektif (APK)')

@section('content')

<x-page-header title="Aplikasi Kolektif (APK)" subtitle="Unggah APK Skytama Kolektif terbaru dan tentukan versi minimum yang boleh mengakses server. APK di bawah versi minimum ditolak dan diminta memperbarui.">
    <x-slot:actions>
        <a href="{{ route('configurations.index') }}" class="btn btn-outline-secondary">Konfigurasi</a>
    </x-slot:actions>
</x-page-header>

@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

<div class="row g-4">
    <div class="col-lg-7">
        <form action="{{ route('configurations.kolektif-app.update') }}" method="POST" enctype="multipart/form-data" class="card">
            @csrf
            @method('PUT')
            <div class="card-header"><h2 class="h6 mb-0">Pengaturan</h2></div>
            <div class="card-body">
                <h3 class="h6">1. APK terbaru</h3>
                <div class="row g-3 mb-1">
                    <div class="col-sm-8">
                        <label for="apk" class="form-label">File APK rilis (.apk, maks {{ $maxMb }} MB)</label>
                        <input type="file" name="apk" id="apk" accept=".apk,application/vnd.android.package-archive" class="form-control @error('apk') is-invalid @enderror">
                        @error('apk')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-4">
                        <label for="latest_version" class="form-label">Versi APK</label>
                        <input type="text" name="latest_version" id="latest_version" inputmode="decimal" placeholder="1.5.1" value="{{ old('latest_version', $settings['latest_version']) }}" class="form-control @error('latest_version') is-invalid @enderror">
                        @error('latest_version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="form-text mb-3">Pakai APK <strong>rilis</strong> (bertanda tangan kunci Skytama) agar bisa dipasang di atas versi lama tanpa menghapus data petugas. Isi versi sesuai yang tertera di aplikasi (Akun → Versi aplikasi).</div>

                <label for="release_notes" class="form-label">Catatan pembaruan (opsional)</label>
                <textarea name="release_notes" id="release_notes" rows="2" maxlength="500" class="form-control mb-4" placeholder="Mis. perbaikan PIN, tampilan baru">{{ old('release_notes', $settings['release_notes']) }}</textarea>

                <h3 class="h6">2. Versi minimum</h3>
                <label for="min_version" class="form-label">APK di bawah versi ini ditolak server</label>
                <input type="text" name="min_version" id="min_version" inputmode="decimal" placeholder="Kosong = semua versi boleh" value="{{ old('min_version', $settings['min_version']) }}" class="form-control @error('min_version') is-invalid @enderror" style="max-width: 16rem">
                @error('min_version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Versi 1.5.0 ke bawah tidak mengirim nomor versi, jadi selalu tertolak begitu versi minimum diisi. Pastikan APK baru sudah diunggah dulu agar petugas bisa langsung mengunduhnya.</div>
            </div>
            <div class="card-footer d-flex justify-content-end">
                <button class="btn btn-primary"><i class="bx bx-save me-1"></i>Simpan</button>
            </div>
        </form>
    </div>

    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header"><h2 class="h6 mb-0">Status</h2></div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item d-flex justify-content-between"><span>Versi minimum</span>
                    @if($settings['min_version'])<strong>{{ $settings['min_version'] }}</strong>@else<span class="badge bg-label-secondary">Tidak dibatasi</span>@endif</li>
                <li class="list-group-item d-flex justify-content-between"><span>APK terbaru</span>
                    @if($hasApk)<strong>{{ $settings['latest_version'] }}</strong>@else<span class="badge bg-label-warning">Belum diunggah</span>@endif</li>
                @if($hasApk)
                    <li class="list-group-item d-flex justify-content-between"><span>Ukuran</span><span>{{ number_format($settings['apk_size'] / 1048576, 1, ',', '.') }} MB</span></li>
                    <li class="list-group-item d-flex justify-content-between"><span>Diunggah</span><span class="text-end">{{ \Illuminate\Support\Carbon::parse($settings['uploaded_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}<br><small class="text-muted">{{ $settings['uploaded_by'] }}</small></span></li>
                    <li class="list-group-item"><div class="small text-muted mb-1">SHA-256 file</div><code class="small text-break">{{ $settings['apk_sha256'] }}</code></li>
                @endif
            </ul>
        </div>

        @if($hasApk)
            <div class="card">
                <div class="card-header"><h2 class="h6 mb-0">Link unduhan untuk petugas</h2></div>
                <div class="card-body">
                    <div class="input-group mb-2">
                        <input type="text" class="form-control" id="dl-url" value="{{ $downloadUrl }}" readonly aria-label="Link unduhan APK">
                        <button type="button" class="btn btn-outline-primary" id="dl-copy"><i class="bx bx-copy"></i> Salin</button>
                    </div>
                    <a href="{{ $downloadUrl }}" class="btn btn-sm btn-outline-secondary"><i class="bx bx-download me-1"></i>Unduh</a>
                    <div class="form-text mt-2">Link ini juga muncul otomatis di aplikasi yang tertolak (tombol <em>Unduh versi terbaru</em> di APK ≥ 1.5.1, atau di pesan galat APK lama). Bisa dibuka tanpa login; aplikasinya tetap butuh login akun Gudang.</div>
                </div>
            </div>
        @endif
    </div>
</div>

@endsection

@push('scripts')
<script>
    document.getElementById('dl-copy')?.addEventListener('click', function () {
        var el = document.getElementById('dl-url');
        el.select();
        (navigator.clipboard ? navigator.clipboard.writeText(el.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
        this.innerHTML = '<i class="bx bx-check"></i> Tersalin';
    });
</script>
@endpush

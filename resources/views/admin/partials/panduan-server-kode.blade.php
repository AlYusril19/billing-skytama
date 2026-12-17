{{-- Blok perintah dengan tombol salin (bagian dari popup Panduan server). --}}
@if ($judul)<p class="small mb-1">{{ $judul }}</p>@endif
<div class="position-relative mb-2">
    <pre class="bg-lighter p-2 pe-5 rounded small mb-0" style="white-space: pre-wrap; word-break: break-all"><code>{{ $kode }}</code></pre>
    <button type="button" class="btn btn-sm btn-icon btn-outline-secondary position-absolute top-0 end-0 m-1" data-salin="{{ $kode }}" title="Salin perintah"><i class="bx bx-copy"></i></button>
</div>

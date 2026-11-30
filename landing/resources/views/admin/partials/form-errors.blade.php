@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <strong>Data belum bisa disimpan.</strong> Periksa kembali isian berikut:
        <ul class="mb-0 mt-1 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
<p class="text-muted small mb-3">Kolom bertanda <span class="text-danger">*</span> wajib diisi.</p>

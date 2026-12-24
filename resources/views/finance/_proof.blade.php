{{-- Foto bukti. Param: $id (id unik input), $label, $help (opsional), $small (bool). --}}
<div class="{{ ($small ?? false) ? '' : 'mb-3' }}">
    <label for="{{ $id }}" class="form-label {{ ($small ?? false) ? 'small mb-0' : '' }}">{{ $label ?? 'Foto bukti (opsional)' }}</label>
    <input type="file" id="{{ $id }}" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf"
           class="form-control {{ ($small ?? false) ? 'form-control-sm' : '' }} @error('proof') is-invalid @enderror" aria-describedby="{{ $id }}-help">
    <div id="{{ $id }}-help" class="form-text">{{ $help ?? 'JPG, PNG, WEBP, atau PDF, maksimal 5 MB.' }}</div>
    @error('proof')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</div>

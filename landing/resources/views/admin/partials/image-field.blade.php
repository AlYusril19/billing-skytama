{{-- Input gambar + pratinjau. Param: $name, $label, $current (URL|null), $required, $removable --}}
@php
    $name ??= 'image';
    $required ??= false;
    $removable ??= false;
    $upload = config('landing.upload');
    $hasError = $errors->has($name);
@endphp
<div class="mb-3">
    <label for="{{ $name }}" class="form-label">
        {{ $label }} @if($required)<span class="text-danger" aria-hidden="true">*</span>@endif
    </label>
    @if(! empty($current))
        <div class="mb-2">
            <img src="{{ $current }}" alt="Gambar saat ini" class="rounded border" style="max-height: 140px; max-width: 100%; object-fit: cover;" loading="lazy">
        </div>
    @endif
    <input type="file" id="{{ $name }}" name="{{ $name }}" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
           class="form-control @if($hasError) is-invalid @endif" @if($required && empty($current)) required @endif
           aria-describedby="{{ $name }}-help">
    <div id="{{ $name }}-help" class="form-text">
        JPG, PNG, atau WEBP, maksimal {{ $upload['max_kb'] / 1024 }} MB.
        @isset($hint) {{ $hint }} @endisset
        @if(! empty($current)) Kosongkan bila tidak ingin mengganti gambar. @endif
    </div>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
    @if($removable && ! empty($current))
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="remove_image">
            <label class="form-check-label" for="remove_image">Hapus gambar ini</label>
        </div>
    @endif
</div>

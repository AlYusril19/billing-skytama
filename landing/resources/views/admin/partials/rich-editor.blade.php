{{--
    Textarea + editor teks kaya TinyMCE (self-hosted, GPL). Parameter:
    name, label, value (isi tersimpan), rows, required, height, help.
    HTML dari editor disanitasi ulang di server (Landing\Support\RichText).
--}}
@php
    $field = $name;
    $editorHelp = $help ?? 'Gunakan toolbar untuk judul, huruf tebal/miring, daftar, tautan, tabel, dan gambar (JPG/PNG/WEBP, maks. '.(config('landing.upload.max_kb') / 1024).' MB).';
@endphp
<x-form.textarea :name="$field" :label="$label" :rows="$rows ?? 10" :required="$required ?? false"
                 data-rich-editor data-upload-url="{{ route('landing.admin.editor-images.store') }}" data-height="{{ $height ?? 380 }}">{{ \Landing\Support\RichText::forEditor($value) }}</x-form.textarea>
<div class="form-text mt-n2 mb-3">{{ $editorHelp }}</div>

@once
    @push('scripts')
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}" referrerpolicy="origin"></script>
        <script src="{{ asset('landing/admin-editor.js') }}?v={{ @filemtime(public_path('landing/admin-editor.js')) ?: '1' }}"></script>
    @endpush
@endonce

{{-- Form role: nama + daftar permission per modul (checkbox). --}}
<div class="row">
    <div class="col-md-6">
        <x-form.input name="name" label="Nama Role" :value="old('name', $role->name)" required
                      :disabled="$isSystem" placeholder="mis. kasir"
                      help="{{ $isSystem ? 'Nama role bawaan tidak dapat diganti.' : 'Huruf kecil, angka, spasi, - atau _.' }}" />
    </div>
</div>

<fieldset class="mt-2">
    <legend class="h6 mb-1">Permission</legend>
    <p class="small text-muted mb-3">Centang tindakan yang boleh dilakukan pemegang role ini.</p>

    @error('permissions')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
    @error('permissions.*')<div class="text-danger small mb-2">{{ $message }}</div>@enderror

    @php($checked = old('permissions', $selected))
    <div class="row g-3">
        @foreach($groups as $key => $group)
            <div class="col-md-6 col-xl-4">
                <div class="border rounded p-3 h-100">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="h6 mb-0">{{ $group['label'] }}</h3>
                        <button type="button" class="btn btn-link btn-sm p-0" data-check-group="{{ $key }}">
                            Pilih semua<span class="visually-hidden"> {{ $group['label'] }}</span>
                        </button>
                    </div>
                    @foreach($group['permissions'] as $permission => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission }}"
                                   id="perm-{{ $permission }}" data-group="{{ $key }}" @checked(in_array($permission, $checked, true))>
                            <label class="form-check-label" for="perm-{{ $permission }}">
                                {{ $label }}
                                <small class="d-block text-muted">{{ $permission }}</small>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</fieldset>

@push('scripts')
<script>
    document.querySelectorAll('[data-check-group]').forEach(function (button) {
        button.addEventListener('click', function () {
            var boxes = document.querySelectorAll('input[data-group="' + button.dataset.checkGroup + '"]');
            var allChecked = Array.prototype.every.call(boxes, function (box) { return box.checked; });
            boxes.forEach(function (box) { box.checked = !allChecked; });
        });
    });
</script>
@endpush

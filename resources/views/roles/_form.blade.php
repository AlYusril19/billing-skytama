{{--
    Form role: nama + paket permission + mode lanjutan (centang manual).
    Aturan relasi dari App\Support\Permissions:
    - REQUIRES: mencentang permission otomatis mencentang yang dibutuhkannya;
      melepas permission otomatis melepas yang bergantung padanya.
    - FIELD_COLLECTOR vs PAYMENT_AUTHORITY: tidak bisa dipilih bersamaan.
    Server tetap memvalidasi aturan yang sama (AccessControlService).
--}}
@php($packages = \App\Support\Permissions::PACKAGES)
@php($checked = old('permissions', $selected))
@php($allPackaged = collect($packages)->flatMap(fn ($p) => $p['permissions'])->unique())
@php($hasManual = collect($checked)->diff($allPackaged)->isNotEmpty())

<div class="row">
    <div class="col-md-6">
        <x-form.input name="name" label="Nama Role" :value="old('name', $role->name)" required
                      :disabled="$isSystem" placeholder="mis. kasir"
                      help="{{ $isSystem ? 'Nama role bawaan tidak dapat diganti.' : 'Huruf kecil, angka, spasi, - atau _.' }}" />
    </div>
</div>

@if($errors->has('permissions') || $errors->has('permissions.*'))
    <div class="alert alert-danger small" role="alert">
        <strong>Kombinasi permission tidak konsisten:</strong>
        <ul class="mb-0 mt-1">
            @foreach(array_merge($errors->get('permissions'), $errors->get('permissions.*') ? \Illuminate\Support\Arr::flatten($errors->get('permissions.*')) : []) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div id="role-permissions">
    <fieldset class="mt-2">
        <legend class="h6 mb-1">Paket permission</legend>
        <p class="small text-muted mb-3">
            Pilih paket sesuai tugas role ini. Paket bisa digabung; permission yang saling bertentangan
            (mis. <em>Petugas Kolektif</em> dengan <em>Kasir</em> / <em>Finance</em>) tidak bisa dipilih bersamaan.
        </p>
        <div class="row g-3 mb-3">
            @foreach($packages as $key => $package)
                <div class="col-md-6 col-xl-4">
                    <label class="border rounded p-3 h-100 d-flex gap-2 align-items-start package-card" data-package-card="{{ $key }}" style="cursor: pointer;">
                        <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" data-package="{{ $key }}"
                               data-permissions="{{ implode(',', $package['permissions']) }}">
                        <span>
                            <span class="fw-semibold d-block">{{ $package['label'] }}</span>
                            <small class="text-muted d-block">{{ $package['description'] }}</small>
                            <small class="text-danger d-none" data-package-conflict>Bertentangan dengan permission yang sudah dipilih.</small>
                        </span>
                    </label>
                </div>
            @endforeach
        </div>
    </fieldset>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#permission-advanced"
                aria-expanded="{{ $hasManual || $errors->any() ? 'true' : 'false' }}" aria-controls="permission-advanced">
            <i class="bx bx-slider-alt me-1" aria-hidden="true"></i>Atur manual (lanjutan)
        </button>
        <span class="small text-muted"><span data-selected-count>0</span> permission dipilih</span>
    </div>

    <div class="collapse {{ $hasManual || $errors->any() ? 'show' : '' }}" id="permission-advanced">
        <fieldset class="mt-2">
            <legend class="visually-hidden">Permission manual</legend>
            <p class="small text-muted mb-3">
                Mencentang permission otomatis ikut mencentang permission yang dibutuhkannya (ditandai
                <span class="badge bg-label-info">butuh</span>); melepasnya ikut melepas permission yang bergantung padanya.
            </p>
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
                                        @if($needs = \App\Support\Permissions::REQUIRES[$permission] ?? null)
                                            <small class="d-block"><span class="badge bg-label-info">butuh</span>
                                                {{ implode(', ', array_map(fn ($p) => \App\Support\Permissions::label($p), $needs)) }}</small>
                                        @endif
                                        <small class="d-block text-danger d-none" data-conflict-note>Tidak bisa digabung dengan permission petugas / pembayaran yang dipilih.</small>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        var root = document.getElementById('role-permissions');
        if (!root) return;
        var REQUIRES = @json(\App\Support\Permissions::REQUIRES);
        var FIELD = @json(\App\Support\Permissions::FIELD_COLLECTOR);
        var AUTHORITY = @json(\App\Support\Permissions::PAYMENT_AUTHORITY);
        var boxes = {};
        root.querySelectorAll('input[name="permissions[]"]').forEach(function (b) { boxes[b.value] = b; });
        var isOn = function (p) { return boxes[p] && boxes[p].checked; };

        var check = function (p) {
            if (!boxes[p] || boxes[p].checked) return;
            boxes[p].checked = true;
            (REQUIRES[p] || []).forEach(check);
        };
        var uncheck = function (p) {
            if (!boxes[p] || !boxes[p].checked) return;
            boxes[p].checked = false;
            Object.keys(REQUIRES).forEach(function (dep) { if (REQUIRES[dep].indexOf(p) !== -1) uncheck(dep); });
        };

        // Larangan kombinasi: petugas kolektif vs hak pembayaran / pengesahan.
        var refresh = function () {
            var fieldOn = FIELD.some(isOn), authOn = AUTHORITY.some(isOn);
            var block = function (list, blocked) {
                list.forEach(function (p) {
                    if (!boxes[p]) return;
                    boxes[p].disabled = blocked && !boxes[p].checked;
                    var note = boxes[p].closest('.form-check').querySelector('[data-conflict-note]');
                    note.classList.toggle('d-none', !(blocked && !boxes[p].checked));
                });
            };
            block(AUTHORITY, fieldOn);
            block(FIELD, authOn);

            root.querySelectorAll('[data-package]').forEach(function (pk) {
                var perms = pk.dataset.permissions.split(',');
                pk.checked = perms.every(isOn);
                var conflict = !pk.checked && ((fieldOn && perms.some(function (p) { return AUTHORITY.indexOf(p) !== -1; }))
                    || (authOn && perms.some(function (p) { return FIELD.indexOf(p) !== -1; })));
                pk.disabled = conflict;
                var card = pk.closest('[data-package-card]');
                card.classList.toggle('border-primary', pk.checked);
                card.classList.toggle('opacity-50', conflict);
                card.querySelector('[data-package-conflict]').classList.toggle('d-none', !conflict);
            });
            root.querySelector('[data-selected-count]').textContent = Object.keys(boxes).filter(isOn).length;
        };

        Object.keys(boxes).forEach(function (p) {
            boxes[p].addEventListener('change', function () {
                boxes[p].checked ? (boxes[p].checked = false, check(p)) : (boxes[p].checked = true, uncheck(p));
                refresh();
            });
        });
        root.querySelectorAll('[data-package]').forEach(function (pk) {
            pk.addEventListener('change', function () {
                var perms = pk.dataset.permissions.split(',');
                pk.checked ? perms.forEach(check) : perms.forEach(uncheck);
                refresh();
            });
        });
        root.querySelectorAll('[data-check-group]').forEach(function (button) {
            button.addEventListener('click', function () {
                var group = Array.prototype.filter.call(root.querySelectorAll('input[data-group="' + button.dataset.checkGroup + '"]'), function (b) { return !b.disabled || b.checked; });
                var allChecked = group.every(function (b) { return b.checked; });
                group.forEach(function (b) { allChecked ? uncheck(b.value) : check(b.value); });
                refresh();
            });
        });
        refresh();
    })();
</script>
@endpush

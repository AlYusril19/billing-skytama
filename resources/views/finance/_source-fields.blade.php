{{--
    Sumber uang keluar, rekening penerima, dan bukti. Pilihan sumber mengikuti metode:
    tunai = kas, transfer / QRIS = rekening bank, lainnya = keduanya, dijadikan saldo = tidak ada.
    Param: $form (id form), $methodField (bawaan payment_method), $method (metode awal), $small (bool, tata letak ringkas).
    Isian lama hanya dipulihkan di form yang dikirim (halaman refund memuat banyak form).
--}}
@php($methodField = $methodField ?? 'payment_method')
@php($small = $small ?? false)
@php($mine = old('_form', $form) === $form)
@php($was = fn (string $key) => $mine ? old($key) : null)
@php($col = $small ? 'col-sm-6 col-lg-3' : 'col-md-6')
<input type="hidden" name="_form" value="{{ $form }}">
<div class="row g-2 {{ $small ? 'w-100' : 'mb-3' }}" data-money-source data-form="{{ $form }}" data-method-field="{{ $methodField }}">
    <div class="{{ $small ? $col : 'col-12' }}">
        <label for="{{ $form }}-source" class="form-label {{ $small ? 'small mb-0' : '' }}">Diambil dari <span class="text-danger" aria-hidden="true">*</span></label>
        <select id="{{ $form }}-source" name="source" class="form-select {{ $small ? 'form-select-sm' : '' }} @if($mine) @error('source') is-invalid @enderror @endif" aria-required="true">
            <option value="">Pilih rekening atau kas</option>
            @foreach(\App\Models\CompanyBankAccount::options() as $acc)
                <option value="bank-{{ $acc->id }}" data-kind="bank" @selected($was('source') === 'bank-'.$acc->id)>{{ $acc->displayName() }}</option>
            @endforeach
            @foreach(\App\Models\CashAccount::options() as $cash)
                <option value="kas-{{ $cash->id }}" data-kind="kas" @selected($was('source') === 'kas-'.$cash->id)>{{ $cash->name }}</option>
            @endforeach
        </select>
        @if($mine) @error('source')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror @endif
    </div>
    @foreach(['recipient_bank' => ['Bank penerima', 100], 'recipient_account_number' => ['No. rekening penerima', 50], 'recipient_account_name' => ['Atas nama', 150]] as $field => [$text, $max])
        <div class="{{ $col }}" data-recipient>
            <label for="{{ $form }}-{{ $field }}" class="form-label {{ $small ? 'small mb-0' : '' }}">{{ $text }}</label>
            <input id="{{ $form }}-{{ $field }}" name="{{ $field }}" maxlength="{{ $max }}" value="{{ $was($field) }}" placeholder="opsional" class="form-control {{ $small ? 'form-control-sm' : '' }}">
        </div>
    @endforeach
    <div class="{{ $col }}">
        <label for="{{ $form }}-proof" class="form-label {{ $small ? 'small mb-0' : '' }}">Foto bukti <span data-proof-required class="text-danger" aria-hidden="true">*</span></label>
        <input type="file" id="{{ $form }}-proof" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf" aria-describedby="{{ $form }}-proof-help"
               class="form-control {{ $small ? 'form-control-sm' : '' }} @if($mine) @error('proof') is-invalid @enderror @endif">
        <div id="{{ $form }}-proof-help" class="form-text">Wajib untuk transfer. Foto atau PDF, maksimal 5 MB.</div>
        @if($mine) @error('proof')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror @endif
    </div>
</div>
@once
    @push('scripts')
    <script>
        document.querySelectorAll('[data-money-source]').forEach(function (box) {
            var form = document.getElementById(box.dataset.form);
            var method = form && form.querySelector('[name="' + box.dataset.methodField + '"]');
            if (!method) return;
            var source = box.querySelector('[name="source"]');
            var kinds = { cash: ['kas'], transfer: ['bank'], qris: ['bank'], other: ['bank', 'kas'] };
            var sync = function () {
                var allowed = kinds[method.value] || [];
                box.hidden = !allowed.length;
                box.querySelectorAll('input, select').forEach(function (el) { el.disabled = !allowed.length; });
                var options = [];
                source.querySelectorAll('option[data-kind]').forEach(function (o) {
                    var ok = allowed.indexOf(o.dataset.kind) >= 0;
                    o.hidden = o.disabled = !ok;
                    if (ok) options.push(o); else if (o.selected) source.value = '';
                });
                if (!source.value && options.length === 1) source.value = options[0].value;
                box.querySelectorAll('[data-recipient]').forEach(function (el) {
                    el.hidden = method.value === 'cash';
                    el.querySelector('input').disabled = !allowed.length || method.value === 'cash';
                });
                box.querySelector('[data-proof-required]').hidden = method.value !== 'transfer';
            };
            method.addEventListener('change', sync);
            sync();
        });
    </script>
    @endpush
@endonce

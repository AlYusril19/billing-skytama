{{--
    Isian bank asal — hanya tampil & dikirim bila metode = Transfer Bank.
    Param: $form (id form yang memuat input name="payment_method", select atau radio),
           $payment (opsional, untuk ubah info), $compact (bool: tata letak satu kolom untuk HP).
    Daftar bank: App\Support\Banks (satu sumber).
--}}
@php($p = $payment ?? null)
@php($compact = $compact ?? false)
@php($col = $compact ? 'col-12' : 'col-md-6')
<div class="row g-0 gx-3" data-bank-fields data-form="{{ $form }}" @if(old('payment_method', $p?->payment_method ?? 'cash') !== 'transfer') hidden @endif>
    <div class="col-12">
        <div class="alert alert-info py-2 small mb-3"><i class="bx bx-building-house me-1" aria-hidden="true"></i>Info transfer bank: <strong>bank asal wajib</strong>, isian lain opsional.</div>
    </div>
    <div class="{{ $col }} mb-3">
        <label for="{{ $form }}-sender_bank" class="form-label">Bank asal <span class="text-danger" aria-hidden="true">*</span></label>
        <select id="{{ $form }}-sender_bank" name="sender_bank" class="form-select js-bank-select @error('sender_bank') is-invalid @enderror" data-placeholder="Pilih bank asal">
            <option value=""></option>
            @foreach(\App\Support\Banks::options() as $code => $name)
                <option value="{{ $code }}" @selected(old('sender_bank', $p?->sender_bank) === $code)>{{ $name }}</option>
            @endforeach
        </select>
        @error('sender_bank')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>
    <div class="{{ $col }} mb-3" data-bank-other @if(old('sender_bank', $p?->sender_bank) !== \App\Support\Banks::OTHER) hidden @endif>
        <label for="{{ $form }}-sender_bank_name" class="form-label">Nama bank (lainnya) <span class="text-danger" aria-hidden="true">*</span></label>
        <input id="{{ $form }}-sender_bank_name" name="sender_bank_name" class="form-control @error('sender_bank_name') is-invalid @enderror" maxlength="100" value="{{ old('sender_bank_name', $p?->sender_bank_name) }}">
        @error('sender_bank_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="{{ $col }} mb-3">
        <label for="{{ $form }}-sender_account_name" class="form-label">Nama pemilik rekening pengirim</label>
        <input id="{{ $form }}-sender_account_name" name="sender_account_name" class="form-control" maxlength="150" value="{{ old('sender_account_name', $p?->sender_account_name) }}" placeholder="opsional">
    </div>
    <div class="{{ $col }} mb-3">
        <label for="{{ $form }}-sender_account_number" class="form-label">No. rekening pengirim</label>
        <input id="{{ $form }}-sender_account_number" name="sender_account_number" class="form-control" maxlength="50" inputmode="numeric" value="{{ old('sender_account_number', $p?->sender_account_number) }}" placeholder="opsional">
    </div>
    <div class="{{ $col }} mb-3">
        <label for="{{ $form }}-transfer_date" class="form-label">Tanggal transfer</label>
        <input id="{{ $form }}-transfer_date" type="date" name="transfer_date" class="form-control @error('transfer_date') is-invalid @enderror" max="{{ now()->toDateString() }}" value="{{ old('transfer_date', $p?->transfer_date?->toDateString()) }}">
        <div class="form-text">Isi bila berbeda dari tanggal pencatatan.</div>
        @error('transfer_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@once
    @push('scripts')
    <script>
        // Tampilkan / kirim isian bank hanya bila metode = transfer.
        document.querySelectorAll('[data-bank-fields]').forEach(function (box) {
            var form = document.getElementById(box.dataset.form);
            if (!form) return;
            var methods = form.querySelectorAll('[name="payment_method"]');
            var other = box.querySelector('[data-bank-other]');
            var bank = box.querySelector('[name="sender_bank"]');
            var current = function () {
                var checked = form.querySelector('[name="payment_method"]:checked');
                return checked ? checked.value : (methods[0] && methods[0].tagName === 'SELECT' ? methods[0].value : '');
            };
            var sync = function () {
                var on = current() === 'transfer';
                box.hidden = !on;
                box.querySelectorAll('input, select').forEach(function (el) { el.disabled = !on; });
                var isOther = bank.value === 'OTHER';
                other.hidden = !on || !isOther;
                other.querySelector('input').disabled = !on || !isOther;
            };
            methods.forEach(function (m) { m.addEventListener('change', sync); });
            bank.addEventListener('change', sync);
            if (window.jQuery && jQuery.fn.select2) {
                jQuery(bank).select2({ theme: 'bootstrap-5', width: '100%', placeholder: bank.dataset.placeholder, dropdownParent: jQuery(box) });
                jQuery(bank).on('change', sync);
            }
            sync();
        });
    </script>
    @endpush
@endonce

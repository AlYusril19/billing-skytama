{{--
    Rekening tujuan saja (tanpa isian bank asal) — untuk form deposit. Tampil & dikirim
    hanya bila metode = Transfer Bank (wajib), QRIS, atau Lainnya (opsional). Param: $form (id form yang memuat select payment_method).
--}}
@php($destAccounts = \App\Models\CompanyBankAccount::options())
@if($destAccounts->isNotEmpty())
    @php($destSelected = (string) old('destination_account_id', $destAccounts->count() === 1 ? $destAccounts->first()->id : ''))
    <div class="mb-3" data-destination-field data-form="{{ $form }}" @if(old('payment_method', 'cash') !== 'transfer') hidden @endif>
        <label for="{{ $form }}-destination_account_id" class="form-label">Rekening tujuan (rekening perusahaan penerima) <span class="text-danger" aria-hidden="true" data-transfer-required>*</span></label>
        <select id="{{ $form }}-destination_account_id" name="destination_account_id" class="form-select @error('destination_account_id') is-invalid @enderror" aria-required="true">
            <option value="">Pilih rekening tujuan</option>
            @foreach($destAccounts as $acc)
                <option value="{{ $acc->id }}" @selected($destSelected === (string) $acc->id)>{{ $acc->displayName() }}</option>
            @endforeach
        </select>
        @error('destination_account_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>

    @once
        @push('scripts')
        <script>
            document.querySelectorAll('[data-destination-field]').forEach(function (box) {
                var form = document.getElementById(box.dataset.form);
                if (!form) return;
                var method = form.querySelector('[name="payment_method"]');
                var select = box.querySelector('select');
                var star = box.querySelector('[data-transfer-required]');
                var sync = function () {
                    var on = method && ['transfer', 'qris', 'other'].indexOf(method.value) >= 0;
                    box.hidden = !on; select.disabled = !on; star.hidden = method.value !== 'transfer';
                };
                method && method.addEventListener('change', sync);
                sync();
            });
        </script>
        @endpush
    @endonce
@endif

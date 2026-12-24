{{--
    Kas penerima uang tunai: tampil & dikirim hanya bila metode = Tunai.
    Param: $form (id form yang memuat name="payment_method"), $selected (opsional, id kas saat ini).
--}}
@php($cashAccounts = \App\Models\CashAccount::options($selected ?? null))
@php($cashSelected = (string) old('cash_account_id', $selected ?? \App\Models\CashAccount::defaultId()))
<div class="mb-3" data-method-only="cash" data-form="{{ $form }}" @if(old('payment_method', $method ?? 'cash') !== 'cash') hidden @endif>
    <label for="{{ $form }}-cash_account_id" class="form-label">Uang masuk ke kas <span class="text-danger" aria-hidden="true">*</span></label>
    <select id="{{ $form }}-cash_account_id" name="cash_account_id" class="form-select @error('cash_account_id') is-invalid @enderror" aria-required="true">
        @foreach($cashAccounts as $cash)
            <option value="{{ $cash->id }}" @selected($cashSelected === (string) $cash->id)>{{ $cash->name }}{{ $cash->is_active ? '' : ' (nonaktif)' }}</option>
        @endforeach
    </select>
    @error('cash_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
@include('finance._method-script')

{{-- Pilihan periode untuk filter. Variabel: $billingPeriods, $selected --}}
<label for="filter-period" class="form-label">Periode</label>
<select id="filter-period" name="billing_period_id" class="form-select">
    <option value="">Semua periode</option>
    @foreach($billingPeriods as $period)
        <option value="{{ $period->id }}" @selected((string) ($selected ?? request('billing_period_id')) === (string) $period->id)>
            {{ \Carbon\Carbon::create($period->year, $period->month, 1)->translatedFormat('F Y') }}
        </option>
    @endforeach
</select>

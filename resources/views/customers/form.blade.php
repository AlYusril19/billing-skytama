<div class="mb-3">
    <label>Nama Customer</label>

    <input
        type="text"
        name="name"
        class="form-control @error('name') is-invalid @enderror"
        value="{{ old('name', $customer->name ?? '') }}">

    @error('name')
        <div class="invalid-feedback">
            {{ $message }}
        </div>
    @enderror
</div>
<div class="mb-3">
    <label>No HP</label>

    <input
        type="text"
        name="phone"
        class="form-control @error('phone') is-invalid @enderror"
        value="{{ old('phone', $customer->phone ?? '') }}">

    @error('phone')
        <div class="invalid-feedback">
            {{ $message }}
        </div>
    @enderror
</div>
<button class="btn btn-primary">

    Simpan

</button>

<a href="{{ route('customers.index') }}"
   class="btn btn-secondary">

    Batal

</a>
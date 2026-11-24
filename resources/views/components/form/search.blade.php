@props([
    'name'=>'search'
])

<div class="col-md-6">

    <label class="form-label">

        Pencarian

    </label>

    <input
        type="text"
        name="{{ $name }}"
        value="{{ request($name) }}"
        class="form-control"
        placeholder="Cari data...">

</div>
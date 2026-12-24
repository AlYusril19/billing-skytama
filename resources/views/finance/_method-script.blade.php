@once
    @push('scripts')
    <script>
        // Isian yang hanya berlaku untuk satu metode bayar: disembunyikan & tidak dikirim untuk metode lain.
        document.querySelectorAll('[data-method-only]').forEach(function (box) {
            var form = document.getElementById(box.dataset.form);
            var method = form && form.querySelector('[name="payment_method"]');
            if (!method) return;
            var sync = function () {
                var on = method.value === box.dataset.methodOnly;
                box.hidden = !on;
                box.querySelectorAll('input, select').forEach(function (el) { el.disabled = !on; });
            };
            method.addEventListener('change', sync);
            sync();
        });
    </script>
    @endpush
@endonce

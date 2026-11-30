{{--
    Select2 untuk semua <select class="js-select2"> di halaman penagihan kolektif.
    Aset lokal (public/assets/vendor/libs/select2) agar tetap jalan tanpa internet.
    - Opsi kosong pertama dipakai sebagai placeholder.
    - Pencarian otomatis muncul bila opsi > 6.
    - Multiple: dropdown tetap terbuka saat memilih.
    - Filter otomatis (form[data-live-filter]) menangkap event change dari select2.
--}}
@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('assets/vendor/libs/select2/select2.min.css') }}">
        <link rel="stylesheet" href="{{ asset('assets/vendor/libs/select2/select2-bootstrap-5-theme.min.css') }}">
        <style>
            .select2-container--bootstrap-5 .select2-selection { min-height: calc(1.53em + .876rem + 2px); }
            .select2-container--bootstrap-5.select2-container--focus .select2-selection,
            .select2-container--bootstrap-5.select2-container--open .select2-selection { border-color: #696cff; box-shadow: 0 0 .25rem .05rem rgba(105, 108, 255, .1); }
            .select2-container--bootstrap-5 .select2-dropdown { border-color: #d9dee3; box-shadow: 0 .25rem 1rem rgba(161, 172, 184, .45); z-index: 1100; }
            .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option.select2-results__option--highlighted { background-color: rgba(105, 108, 255, .08); color: #696cff; }
            .select2-container--bootstrap-5 .select2-dropdown .select2-results__options .select2-results__option.select2-results__option--selected { background-color: #696cff; color: #fff; }
            .select2-container--bootstrap-5 .select2-selection--multiple .select2-selection__rendered .select2-selection__choice { background: rgba(105, 108, 255, .12); border-color: transparent; color: #696cff; }
            .select2-container--bootstrap-5 .select2-dropdown .select2-results__options { max-height: 18rem; }
            .is-invalid + .select2-container--bootstrap-5 .select2-selection { border-color: #ff3e1d; }
            .form-select-sm + .select2-container--bootstrap-5 .select2-selection { min-height: calc(1.53em + .5rem + 2px); font-size: .75rem; }
        </style>
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/vendor/libs/select2/select2.min.js') }}"></script>
        <script src="{{ asset('assets/vendor/libs/select2/id.js') }}"></script>
        <script>
            (function ($) {
                // Dipanggil lagi setelah filter otomatis mengganti isi halaman (live.js → live:swapped).
                function init(root) {
                $(root).find('select.js-select2').not('.select2-hidden-accessible').each(function () {
                    var $select = $(this);
                    var $empty = $select.find('option[value=""]').first();
                    var multiple = $select.prop('multiple');
                    $select.select2({
                        theme: 'bootstrap-5',
                        width: '100%',
                        language: 'id',
                        placeholder: $select.data('placeholder') || ($empty.length ? $empty.text().trim() : 'Pilih…'),
                        allowClear: !multiple && !$select.prop('required') && $empty.length > 0,
                        closeOnSelect: !multiple,
                        minimumResultsForSearch: $select.find('option').length > 6 || multiple ? 0 : Infinity,
                        dropdownParent: $select.closest('.modal').length ? $select.closest('.modal') : $(document.body),
                    });
                });
                }
                init(document);
                document.addEventListener('live:swapped', function (e) { init(e.target); });
            })(jQuery);
        </script>
    @endpush
@endonce

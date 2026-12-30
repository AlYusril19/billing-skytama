<!-- Core JS -->
<!-- build:js assets/vendor/js/core.js -->
<script src="{{ asset('assets/vendor/libs/jquery/jquery.js') }}"></script>
<script src="{{ asset('assets/vendor/libs/popper/popper.js') }}"></script>
<script src="{{ asset('assets/vendor/js/bootstrap.js') }}"></script>
<script src="{{ asset('assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js') }}"></script>
<script src="{{ asset('assets/vendor/js/menu.js') }}"></script>
<!-- endbuild -->
<!-- Vendors JS -->
{{-- <script src="assets/vendor/libs/apex-charts/apexcharts.js"></script> --}}
<!-- Main JS -->
<script src="{{ asset('assets/js/main.js') }}"></script>
<script src="{{ asset('assets/js/live.js') }}?v={{ @filemtime(public_path('assets/js/live.js')) }}"></script>
<script src="{{ asset('assets/js/notifications.js') }}?v={{ @filemtime(public_path('assets/js/notifications.js')) }}"></script>
<script src="{{ asset('assets/js/comments.js') }}?v={{ @filemtime(public_path('assets/js/comments.js')) }}"></script>
<script src="{{ asset('assets/js/theme.js') }}?v={{ @filemtime(public_path('assets/js/theme.js')) }}"></script>
<script src="{{ asset('assets/js/search.js') }}?v={{ @filemtime(public_path('assets/js/search.js')) }}"></script>
<script src="{{ asset('assets/js/idle.js') }}?v={{ @filemtime(public_path('assets/js/idle.js')) }}"></script>
<script src="{{ asset('assets/js/print-frame.js') }}?v={{ @filemtime(public_path('assets/js/print-frame.js')) }}"></script>
<script src="{{ asset('assets/js/proof-upload.js') }}?v={{ @filemtime(public_path('assets/js/proof-upload.js')) }}"></script>
<script src="{{ asset('assets/js/no-wheel-input.js') }}?v={{ @filemtime(public_path('assets/js/no-wheel-input.js')) }}"></script>
<script src="{{ asset('assets/js/proof-viewer.js') }}?v={{ @filemtime(public_path('assets/js/proof-viewer.js')) }}"></script>
<!-- Page JS -->
<!-- Place this tag in your head or just before your close body tag. -->
@stack('scripts')
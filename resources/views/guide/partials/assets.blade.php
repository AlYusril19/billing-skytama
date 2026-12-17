@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/guide.css') }}?v={{ @filemtime(public_path('assets/css/guide.css')) }}" />
@endpush
@push('scripts')
<script src="{{ asset('assets/js/guide.js') }}?v={{ @filemtime(public_path('assets/js/guide.js')) }}" defer></script>
@endpush

@if (session('success'))

    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">

        <i class="bx bx-check-circle me-1"></i>

        {{ session('success') }}

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert" aria-label="Tutup">
        </button>

    </div>

@endif

@if (session('error'))

    <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">

        <i class="bx bx-error-circle me-1"></i>

        {{ session('error') }}

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert" aria-label="Tutup">
        </button>

    </div>

@endif

@if (session('warning'))

    <div class="alert alert-warning alert-dismissible fade show mb-4" role="alert">

        <i class="bx bx-error me-1"></i>

        {{ session('warning') }}

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert" aria-label="Tutup">
        </button>

    </div>

@endif

@if (session('info'))

    <div class="alert alert-info alert-dismissible fade show mb-4" role="alert">

        <i class="bx bx-info-circle me-1"></i>

        {{ session('info') }}

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert" aria-label="Tutup">
        </button>

    </div>

@endif
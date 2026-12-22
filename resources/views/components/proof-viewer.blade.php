{{--
    Popup pratinjau bukti pembayaran (gambar / PDF) tanpa membuka tab baru.
    Pasang sekali per halaman: <x-proof-viewer />
    Tautan pemicu: <a href="URL-BUKTI" data-proof-viewer data-proof-type="image|pdf" data-proof-title="Judul">…</a>
    href tetap berisi URL bukti agar masih bisa dibuka bila JavaScript mati.
--}}
<div class="modal fade" id="proofViewerModal" tabindex="-1" aria-labelledby="proofViewerTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="proofViewerTitle">Bukti pembayaran</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body text-center bg-lighter p-2" style="min-height: 240px">
                <div class="py-5" data-proof-loading>
                    <span class="spinner-border text-primary" role="status"><span class="visually-hidden">Memuat bukti…</span></span>
                </div>
                <img src="" alt="Bukti pembayaran" class="img-fluid rounded" style="max-height: 75vh" data-proof-image hidden>
                <iframe src="about:blank" title="Bukti pembayaran (PDF)" class="w-100 border-0 rounded" style="height: 75vh" data-proof-pdf hidden></iframe>
                <p class="text-danger small my-4" data-proof-error hidden>Bukti tidak dapat dimuat. Coba unduh berkasnya.</p>
            </div>
            <div class="modal-footer">
                <a href="#" class="btn btn-outline-secondary" data-proof-download download><i class="bx bx-download me-1" aria-hidden="true"></i>Unduh</a>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    var modalEl = document.getElementById('proofViewerModal');
    if (!modalEl || !window.bootstrap) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var img = modalEl.querySelector('[data-proof-image]');
    var pdf = modalEl.querySelector('[data-proof-pdf]');
    var loading = modalEl.querySelector('[data-proof-loading]');
    var error = modalEl.querySelector('[data-proof-error]');
    var download = modalEl.querySelector('[data-proof-download]');
    var title = modalEl.querySelector('#proofViewerTitle');

    function reset() {
        img.hidden = true; img.removeAttribute('src');
        pdf.hidden = true; pdf.src = 'about:blank';
        error.hidden = true; loading.hidden = false;
    }

    img.addEventListener('load', function () { loading.hidden = true; img.hidden = false; });
    img.addEventListener('error', function () { loading.hidden = true; error.hidden = false; });
    pdf.addEventListener('load', function () { if (pdf.src !== 'about:blank') loading.hidden = true; });

    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-proof-viewer]');
        if (!link) return;
        e.preventDefault();
        reset();
        var url = link.getAttribute('href');
        title.textContent = link.dataset.proofTitle || 'Bukti pembayaran';
        download.href = url;
        if (link.dataset.proofType === 'pdf') {
            pdf.hidden = false;
            pdf.src = url;
        } else {
            img.src = url;
        }
        modal.show(link);
    });

    modalEl.addEventListener('hidden.bs.modal', reset);
})();
</script>
@endpush
@endonce

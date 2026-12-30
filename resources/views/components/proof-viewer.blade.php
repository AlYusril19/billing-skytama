{{--
    Popup foto & bukti (gambar / PDF) tanpa membuka tab baru. Sudah terpasang di layouts.app untuk semua halaman.
    Pemicu: <x-proof-link :href="URL" :path="$model->proof_path" title="Judul">Lihat bukti</x-proof-link>, atau tautan apa pun
    dengan data-proof-viewer (data-proof-type="image|pdf", data-proof-title). Kode: assets/js/proof-viewer.js.
    href tetap berisi URL berkas agar masih bisa dibuka bila JavaScript mati atau lewat Ctrl+klik.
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
                    <span class="spinner-border text-primary" role="status"><span class="visually-hidden">Memuat berkas…</span></span>
                </div>
                <img src="" alt="" class="rounded" style="max-width: 100%; max-height: calc(100vh - 260px); cursor: zoom-in" title="Klik untuk memperbesar / mengecilkan" referrerpolicy="no-referrer" data-proof-image hidden>
                <iframe src="about:blank" title="Berkas PDF" class="w-100 border-0 rounded" style="height: 75vh" data-proof-pdf hidden></iframe>
                <p class="text-danger small my-4" data-proof-error hidden>Berkas tidak dapat dimuat. Coba unduh berkasnya.</p>
            </div>
            <div class="modal-footer">
                <a class="btn btn-outline-secondary" data-proof-download download><i class="bx bx-download me-1" aria-hidden="true"></i>Unduh</a>
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

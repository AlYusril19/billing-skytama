{{--
    Popup profil rekan (satu modal global, sama dengan web Teknisi & Gudang).
    Dibuka oleh tombol <x-profil-rekan> (data-profil-rekan = JSON data kerja user).
--}}
<div class="modal fade" id="modalProfilRekan" tabindex="-1" aria-labelledby="profilRekanNama" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-body text-center pt-4">
                <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Tutup"></button>
                <div class="profil-rekan-foto mx-auto mb-3" id="profilRekanFoto"></div>
                <h5 class="mb-1" id="profilRekanNama"></h5>
                <div class="d-flex justify-content-center flex-wrap gap-1 mb-3" id="profilRekanBadge"></div>
                <ul class="list-unstyled text-start small mb-0" id="profilRekanKontak"></ul>
            </div>
        </div>
    </div>
</div>
<style>
    .profil-rekan-foto { width: 120px; height: 120px; border-radius: 50%; overflow: hidden; }
    .profil-rekan-foto img { width: 100%; height: 100%; object-fit: cover; cursor: zoom-in; }
    .profil-rekan-foto .avatar-initial { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; }
    #profilRekanKontak li { display: flex; gap: .5rem; align-items: center; padding: .4rem 0; border-top: 1px solid var(--bs-border-color, #eceef1); word-break: break-all; }
    .profil-rekan-btn { background: none; border: 0; padding: 0; color: inherit; font: inherit; text-align: inherit; cursor: pointer; }
    .profil-rekan-btn:hover .profil-rekan-nama { text-decoration: underline; }
    .profil-rekan-btn { display: inline-block; flex-shrink: 0; }
    .profil-rekan-btn > .avatar { display: block; }
</style>
<script>
    (function () {
        const modalEl = document.getElementById('modalProfilRekan');
        // pindah ke <body> agar tidak tertutup backdrop bila disisipkan di dalam kontainer layout
        if (modalEl.parentElement !== document.body) document.body.appendChild(modalEl);
        const q = (id) => document.getElementById(id);
        const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };

        function baris(ikon, isi, href) {
            const li = el('li');
            li.appendChild(el('i', 'bx ' + ikon + ' text-muted'));
            const a = el('a', null, isi); a.href = href; a.target = '_blank'; a.rel = 'noopener';
            li.appendChild(a);
            return li;
        }

        function buka(p) {
            const foto = q('profilRekanFoto'); foto.replaceChildren();
            const inisial = () => el('span', 'avatar-initial bg-label-primary', p.initials || '?');
            if (p.photo) {
                const a = el('a'); a.href = p.photo; a.dataset.proofViewer = ''; a.dataset.proofTitle = p.name; a.title = 'Perbesar foto';
                const img = el('img'); img.src = p.photo; img.alt = 'Foto ' + p.name; img.referrerPolicy = 'no-referrer';
                img.onerror = () => foto.replaceChildren(inisial());
                a.appendChild(img); foto.appendChild(a);
            } else {
                foto.appendChild(inisial());
            }
            q('profilRekanNama').textContent = p.name;
            const badge = q('profilRekanBadge'); badge.replaceChildren();
            if (p.role) badge.appendChild(el('span', 'badge bg-label-primary', p.role));
            if (p.status) badge.appendChild(el('span', 'badge ' + (p.status === 'aktif' ? 'bg-label-success' : 'bg-label-secondary'), p.status === 'aktif' ? 'Aktif' : 'Arsip'));
            const kontak = q('profilRekanKontak'); kontak.replaceChildren();
            if (p.email) kontak.appendChild(baris('bx-envelope', p.email, 'mailto:' + p.email));
            if (p.nohp) {
                kontak.appendChild(baris('bx-phone', p.nohp, 'tel:' + p.nohp));
                kontak.appendChild(baris('bxl-whatsapp', 'Chat WhatsApp', 'https://wa.me/' + String(p.nohp).replace(/\D/g, '').replace(/^0/, '62')));
            }
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        document.addEventListener('click', function (e) {
            const t = e.target.closest('[data-profil-rekan]');
            if (!t) return;
            e.preventDefault();
            try { buka(JSON.parse(t.dataset.profilRekan)); } catch (err) { /* data rusak: abaikan */ }
        });
    })();
</script>

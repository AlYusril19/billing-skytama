{{--
    Popup "Panduan server" (isi dari App\Support\PanduanServer). Dipakai bersama di gudang, teknisi, billing.
    Variabel: $panduan (array), $schedulerJalan (bool), $schedulerKet (string), $urlSkrip (string).
    Buka: tombol dengan data-bs-toggle="modal" data-bs-target="#modalPanduanServer"; tambah data-tab="scheduler" untuk langsung ke tab scheduler.
--}}
@php $cron = $panduan['cron']; @endphp
<div class="modal fade" id="modalPanduanServer" tabindex="-1" aria-labelledby="judulPanduanServer" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="judulPanduanServer"><i class="bx bx-server me-1"></i> Panduan server produksi (Debian/Ubuntu)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="small text-muted mb-3">Semua path & perintah di bawah disusun dari server yang sedang menjalankan web ini. Halaman ini hanya menampilkan teks; jalankan perintahnya sendiri di terminal server.</p>
                <ul class="nav nav-tabs mb-3" role="tablist">
                    @foreach (['ringkas' => ['bx-info-circle', 'Ringkasan'], 'direktori' => ['bx-folder', 'Letak direktori'], 'scheduler' => ['bx-time-five', 'Scheduler'], 'langkah' => ['bx-terminal', 'Perintah']] as $id => [$ikon, $judul])
                        <li class="nav-item" role="presentation">
                            <button class="nav-link text-nowrap {{ $loop->first ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#ps-{{ $id }}" type="button" role="tab" data-tab-ps="{{ $id }}">
                                <i class="bx {{ $ikon }} me-1"></i>{{ $judul }}
                                @if ($id === 'scheduler')
                                    <span class="badge rounded-pill ms-1 bg-{{ $schedulerJalan ? 'success' : 'danger' }}">{{ $schedulerJalan ? 'jalan' : 'belum' }}</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
                <div class="tab-content p-0">
                    {{-- Ringkasan --}}
                    <div class="tab-pane fade show active" id="ps-ringkas" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <tbody>
                                    @foreach ($panduan['ringkas'] as [$nama, $nilai])
                                        <tr><th class="text-nowrap fw-medium" style="width: 32%">{{ $nama }}</th><td class="small" style="word-break: break-all"><code class="text-body">{{ $nilai }}</code></td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Letak direktori --}}
                    <div class="tab-pane fade" id="ps-direktori" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead><tr><th style="width: 22%">Apa</th><th style="width: 40%">Letak</th><th>Keterangan</th></tr></thead>
                                <tbody>
                                    @foreach ($panduan['direktori'] as [$nama, $path, $ket])
                                        <tr>
                                            <td class="fw-medium">{{ $nama }}</td>
                                            <td class="small" style="word-break: break-all"><code>{{ $path }}</code>
                                                <button type="button" class="btn btn-xs btn-icon btn-text-secondary p-0 ms-1 align-baseline" data-salin="{{ $path }}" title="Salin"><i class="bx bx-copy"></i></button></td>
                                            <td class="small text-wrap">{{ $ket }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Scheduler --}}
                    <div class="tab-pane fade" id="ps-scheduler" role="tabpanel">
                        <div class="alert alert-{{ $schedulerJalan ? 'success' : 'warning' }} small">
                            <i class="bx {{ $schedulerJalan ? 'bx-check-circle' : 'bx-error' }} me-1"></i>
                            {{ $schedulerJalan ? 'Scheduler berjalan normal' : 'Scheduler belum berjalan' }} — {{ $schedulerKet }}.
                            @if ($schedulerJalan) Langkah di bawah hanya diperlukan saat pindah server atau memasang ulang. @endif
                        </div>
                        @if ($panduan['tugas'])
                            <p class="small mb-1 fw-medium">Yang dijalankan scheduler di web ini:</p>
                            <ul class="small mb-3">@foreach ($panduan['tugas'] as $t)<li>{{ $t }}</li>@endforeach</ul>
                        @endif
                        @if ($panduan['antrean'])<p class="small text-muted">{{ $panduan['antrean'] }}</p>@endif
                        <p class="small mb-2">Terdeteksi: <strong>{{ $cron['distro'] ?? $cron['os'] }}</strong>
                            · user web <code>{{ $cron['user'] ?? 'www-data' }}</code> · PHP CLI <code>{{ $cron['php'] }}</code></p>
                        <div class="alert alert-secondary small py-2">
                            <strong>Web gudang, teknisi, dan billing di server yang sama aman dipasang bergantian.</strong>
                            Setiap web hanya mengganti baris crontab miliknya (dikenali dari <code>{{ trim($cron['penanda']) }}</code>); baris web lain tidak disentuh.
                            <br><strong>Tahan reboot:</strong> layanan cron diaktifkan saat boot, <code>schedule:run</code> langsung jalan tiap menit tanpa perlu web server,
                            dan baris <code>@reboot</code> membersihkan kunci tugas yang tertinggal (<code>schedule:clear-cache</code>) supaya tugas harian tidak tertahan.
                        </div>
                        <h6 class="mt-3 mb-1">Cara 1 — skrip otomatis untuk Debian/Ubuntu (disarankan)</h6>
                        @unless ($cron['linux'])
                            <div class="alert alert-info small py-2">Web ini sedang berjalan di <strong>{{ $cron['os'] }}</strong>, jadi path di skrip & perintah mengikuti server ini.
                                Untuk produksi, buka halaman ini dari web yang berjalan di server Debian lalu unduh skripnya dari sana.</div>
                        @endunless
                        <p class="small mb-2">Unduh skrip, salin ke server (mis. <code>scp pasang-scheduler.sh user@server:~</code>), lalu jalankan sebagai root.
                            Skrip memasang cron bila belum ada, menambah baris crontab untuk user web (baris lama diganti, tidak dobel), lalu menguji sekali.</p>
                        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                            <a href="{{ $urlSkrip }}" class="btn btn-sm btn-primary"><i class="bx bx-download me-1"></i> Unduh pasang-scheduler.sh</a>
                            <code class="small">sudo bash pasang-scheduler.sh</code>
                        </div>
                        <h6 class="mb-1">Cara 2 — perintah manual</h6>
                        @foreach ($cron['perintah'] as $p)
                            @include('admin.partials.panduan-server-kode', ['judul' => $loop->iteration . '. ' . $p['judul'], 'kode' => $p['kode']])
                        @endforeach
                        <p class="small text-muted mb-0">Jangan pasang crontab untuk root: file cache/log buatan root membuat web (user {{ $cron['user'] ?? 'www-data' }}) gagal menulis.</p>
                    </div>

                    {{-- Pemasangan & perintah --}}
                    <div class="tab-pane fade" id="ps-langkah" role="tabpanel">
                        @foreach ($panduan['langkah'] as $l)
                            <h6 class="mb-1 {{ $loop->first ? '' : 'mt-3' }}">{{ $loop->iteration }}. {{ $l['judul'] }}</h6>
                            @if ($l['ket'])<p class="small text-muted mb-1">{{ $l['ket'] }}</p>@endif
                            @include('admin.partials.panduan-server-kode', ['judul' => null, 'kode' => $l['kode']])
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        // tombol pembuka dengan data-tab="scheduler" langsung membuka tab itu
        document.addEventListener('click', function (e) {
            var buka = e.target.closest('[data-bs-target="#modalPanduanServer"][data-tab]');
            if (buka) {
                var tab = document.querySelector('[data-tab-ps="' + buka.getAttribute('data-tab') + '"]');
                if (tab && window.bootstrap) bootstrap.Tab.getOrCreateInstance(tab).show();
            }
            var salin = e.target.closest('[data-salin]');
            if (salin) {
                var teks = salin.getAttribute('data-salin');
                var selesai = function () { var i = salin.querySelector('i'); if (i) { i.className = 'bx bx-check'; setTimeout(function () { i.className = 'bx bx-copy'; }, 1200); } };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(teks).then(selesai);
                } else { // http tanpa SSL: clipboard API tidak tersedia
                    var t = document.createElement('textarea'); t.value = teks; document.body.appendChild(t); t.select();
                    try { document.execCommand('copy'); selesai(); } catch (x) {} document.body.removeChild(t);
                }
            }
        });
    })();
</script>

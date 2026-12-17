{{--
    Kotak "Cari di panduan". Tanpa JavaScript: formulir biasa ke halaman hasil (guide.search).
    Dengan JavaScript (assets/js/guide.js): hasil langsung dari indeks guide.search-index,
    kata disorot, panah ↑/↓ + Enter, tombol "/" untuk fokus, Esc untuk menutup.
--}}
@props(['query' => '', 'topics' => [], 'large' => false])

<div class="card guide-search-card mb-4 d-print-none">
    <div class="card-body {{ $large ? 'py-4' : 'py-3' }}">
        <form action="{{ route('guide.search') }}" method="GET" role="search" class="guide-search"
              data-guide-search data-index-url="{{ route('guide.search-index') }}" data-search-url="{{ route('guide.search') }}">
            <label for="guide-q" class="{{ $large ? 'form-label fw-semibold mb-2' : 'visually-hidden' }}">Cari di panduan</label>
            <div class="guide-search-box">
                <div class="input-group {{ $large ? 'input-group-lg' : '' }} input-group-merge">
                    <span class="input-group-text"><i class="bx bx-search" aria-hidden="true"></i></span>
                    <input type="search" id="guide-q" name="q" value="{{ $query }}" class="form-control" maxlength="100"
                           placeholder="Cari di panduan, mis. cetak ulang, jatuh tempo…" autocomplete="off" spellcheck="false"
                           role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="guide-results"
                           aria-describedby="guide-search-hint">
                    <span class="input-group-text guide-kbd-hint d-none d-md-flex" aria-hidden="true"><kbd>/</kbd></span>
                </div>
                <div id="guide-results" class="guide-results" role="listbox" aria-label="Hasil pencarian panduan" hidden></div>
            </div>
            <p id="guide-search-hint" class="form-text mb-0 mt-2">
                <span class="d-none d-md-inline">Tekan <kbd>/</kbd> untuk mencari, <kbd>↑</kbd> <kbd>↓</kbd> untuk memilih, <kbd>Enter</kbd> untuk membuka, <kbd>Esc</kbd> untuk menutup.</span>
                <span class="d-md-none">Ketik kata kunci, lalu sentuh hasilnya.</span>
                Hanya mencari di panduan yang boleh Anda baca.
            </p>
            <div class="visually-hidden" role="status" aria-live="polite" data-guide-status></div>
        </form>

        @if($topics)
            <div class="guide-topics mt-3" aria-label="Topik yang sering dicari">
                <span class="small text-muted me-1">Sering dicari:</span>
                @foreach($topics as $topic)
                    <a href="{{ route('guide.search', ['q' => $topic]) }}" class="badge rounded-pill bg-label-primary guide-topic" data-guide-topic="{{ $topic }}">{{ $topic }}</a>
                @endforeach
            </div>
        @endif
    </div>
</div>

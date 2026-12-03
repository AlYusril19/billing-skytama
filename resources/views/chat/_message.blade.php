{{--
    Satu bubble chat. $p = ChatService::present($message, $me). Struktur ini dibuat ulang
    oleh chat.js (Thread.render) untuk pesan baru — ubah keduanya bersamaan.
--}}
<div class="chat-row {{ $p['mine'] ? 'chat-mine' : 'chat-theirs' }}" data-id="{{ $p['id'] }}" id="pesan-{{ $p['id'] }}">
    <div class="chat-bubble">
        @if($p['reply'])
            <a href="#pesan-{{ $p['reply']['id'] }}" class="chat-quote" data-jump="{{ $p['reply']['id'] }}">
                <strong class="d-block">{{ $p['reply']['mine'] ? 'Anda' : ($otherName ?? 'Lawan bicara') }}</strong>
                @if($p['reply']['ref_label'])<span class="d-block chat-quote-ref"><i class="bx bx-link" aria-hidden="true"></i> {{ $p['reply']['ref_label'] }}</span>@endif
                <span class="chat-quote-text">{{ $p['reply']['snippet'] }}</span>
            </a>
        @endif
        @if($p['ref'])
            <div class="chat-ref {{ $p['ref']['accessible'] ? '' : 'is-locked' }}">
                <div class="fw-semibold small"><i class="bx {{ $p['ref']['accessible'] ? 'bx-link' : 'bx-lock-alt' }} me-1" aria-hidden="true"></i>{{ $p['ref']['label'] }}</div>
                @foreach($p['ref']['summary'] as $k => $v)
                    <div class="small"><span class="opacity-75">{{ $k }}:</span> {{ $v }}</div>
                @endforeach
                @if($p['ref']['accessible'])
                    <div class="d-flex gap-2 mt-1 small">
                        @if($p['ref']['url'])<a href="{{ $p['ref']['url'] }}">Buka data</a>@endif
                        <a href="{{ $p['ref']['discuss_url'] }}">Diskusi</a>
                    </div>
                @endif
            </div>
        @endif
        @if($p['image'])
            <a href="{{ $p['image']['url'] }}" target="_blank" rel="noopener" class="chat-image" aria-label="Buka gambar ukuran penuh (tab baru)">
                <img src="{{ $p['image']['url'] }}" alt="Gambar dari {{ $p['mine'] ? 'Anda' : ($otherName ?? 'lawan bicara') }}" loading="lazy"
                     @if($p['image']['width']) width="{{ $p['image']['width'] }}" height="{{ $p['image']['height'] }}" @endif>
            </a>
        @endif
        @if($p['voice'])
            <div class="chat-voice" data-voice-url="{{ $p['voice']['url'] }}" data-duration="{{ $p['voice']['duration'] }}">
                <button type="button" class="btn btn-sm btn-icon chat-voice-play" data-voice-play aria-label="Putar pesan suara"><i class="bx bx-play" aria-hidden="true"></i></button>
                <span class="chat-voice-track"><span class="chat-voice-bar" data-voice-bar></span></span>
                <small class="chat-voice-time" data-voice-time>{{ gmdate('i:s', $p['voice']['duration']) }}</small>
                <button type="button" class="btn btn-sm chat-voice-speed" data-voice-speed aria-label="Kecepatan putar">1x</button>
            </div>
        @endif
        @if($p['body'] !== null && $p['body'] !== '')<div class="chat-text">{{ $p['body'] }}</div>@endif
        <small class="chat-meta" title="{{ $p['date'] }} {{ $p['time'] }}">
            {{ $p['time'] }}
            @if($p['mine'])<i class="bx {{ $p['id'] <= $readUpTo ? 'bx-check-double' : 'bx-check' }}" data-read-mark aria-label="{{ $p['id'] <= $readUpTo ? 'Dibaca' : 'Terkirim' }}"></i>@endif
        </small>
    </div>
    <button type="button" class="btn btn-sm btn-icon chat-reply-btn" data-reply="{{ $p['id'] }}" aria-label="Balas pesan ini" title="Balas"><i class="bx bx-reply" aria-hidden="true"></i></button>
</div>

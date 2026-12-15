@extends('layouts.app')

@section('title', $other ? 'Pesan · '.$other->name : 'Pesan')

@section('content')
<x-page-header title="Pesan" subtitle="Chat privat antar user. Hanya Anda dan lawan bicara yang bisa membaca percakapan ini." />

<div class="card chat-card">
    <div class="row g-0 h-100">
        {{-- Daftar percakapan (di HP disembunyikan saat percakapan dibuka). --}}
        <div class="col-md-4 border-end chat-sidebar {{ $conversation ? 'd-none d-md-flex' : 'd-flex' }} flex-column">
            @if($ref && ! $conversation)
                <div class="alert alert-primary small m-3 mb-0 py-2">
                    <i class="bx bx-link me-1" aria-hidden="true"></i>Pilih rekan untuk membahas <strong>{{ $ref['label'] }}</strong>.
                </div>
            @endif
            <div class="p-3 border-bottom position-relative" data-chat-search data-url="{{ route('chat.users') }}" data-ref="{{ $ref['param'] ?? '' }}">
                <label for="chat-search" class="visually-hidden">Cari user untuk mulai chat</label>
                <input id="chat-search" type="search" class="form-control form-control-sm" placeholder="Cari user untuk mulai chat…" autocomplete="off" maxlength="50">
                <div class="dropdown-menu w-100 chat-search-results" data-chat-results></div>
                {{-- Tanpa JS: form POST untuk mulai chat ada di setiap hasil (diisi chat.js). --}}
            </div>
            <ul class="list-unstyled mb-0 chat-threads flex-grow-1" aria-label="Percakapan">
                @forelse($threads as $t)
                    @php($active = $conversation && $conversation->id === $t['conversation']->id)
                    <li>
                        <a href="{{ route('chat.show', array_filter([$t['conversation']->id, 'ref' => $ref['param'] ?? null])) }}"
                           class="d-flex gap-2 align-items-center px-3 py-2 chat-thread {{ $active ? 'active' : '' }}" @if($active) aria-current="page" @endif>
                            <x-user-avatar :user="$t['other']" :online="\App\Support\Presence::isOnline($t['other'])" />
                            <span class="flex-grow-1 min-w-0">
                                <span class="d-flex justify-content-between gap-2">
                                    <span class="text-truncate {{ $t['unread'] ? 'fw-semibold text-body' : 'text-body' }}">{{ $t['other']?->name ?? 'User dihapus' }}</span>
                                    @if($t['last'])<small class="text-muted flex-shrink-0">{{ $t['last']->created_at->isToday() ? $t['last']->created_at->format('H:i') : $t['last']->created_at->format('d/m') }}</small>@endif
                                </span>
                                <span class="d-flex justify-content-between gap-2">
                                    <small class="text-muted text-truncate">{{ $t['last'] ? ($t['last']->sender_id === auth()->id() ? 'Anda: ' : '').\Illuminate\Support\Str::limit($t['last']->preview(), 60) : '' }}</small>
                                    @if($t['unread'])<span class="badge rounded-pill bg-danger flex-shrink-0">{{ $t['unread'] }}</span>@endif
                                </span>
                            </span>
                        </a>
                    </li>
                @empty
                    <li class="p-4 text-center small text-muted">Belum ada percakapan. Cari nama user di atas untuk mulai chat.</li>
                @endforelse
            </ul>
        </div>

        {{-- Percakapan --}}
        <div class="col-md-8 {{ $conversation ? 'd-flex' : 'd-none d-md-flex' }} flex-column chat-main">
            @if($conversation)
                <div class="d-flex align-items-center gap-2 px-3 py-2 border-bottom">
                    <a href="{{ route('chat.index') }}" class="btn btn-sm btn-icon btn-text-secondary d-md-none" aria-label="Kembali ke daftar percakapan"><i class="bx bx-arrow-back" aria-hidden="true"></i></a>
                    @php($presence = \App\Support\Presence::payload($other))
                    <x-profil-rekan :user="$other"><x-user-avatar :user="$other" :online="$presence['online']" data-chat-presence-avatar /></x-profil-rekan>
                    <div class="min-w-0">
                        <div class="fw-semibold text-truncate"><x-profil-rekan :user="$other"><span class="profil-rekan-nama">{{ $other?->name ?? 'User dihapus' }}</span></x-profil-rekan></div>
                        <small class="d-block text-truncate">
                            <span class="chat-presence {{ $presence['online'] ? 'is-online' : '' }}" data-chat-presence aria-live="polite">{{ $presence['label'] }}</span>
                            @if($other && $other->billingRoleNames())<span class="text-muted"> · {{ implode(', ', $other->billingRoleNames()) }}</span>@endif
                        </small>
                    </div>
                    <span class="ms-auto text-muted small d-none d-sm-inline" title="Isi chat & gambar dienkripsi dan hanya bisa dibaca Anda berdua"><i class="bx bx-lock-alt" aria-hidden="true"></i> Privat</span>
                </div>

                <div class="flex-grow-1 p-3 chat-messages" data-chat
                     data-poll-url="{{ route('chat.poll', $conversation->id) }}"
                     data-send-url="{{ route('chat.send', $conversation->id) }}"
                     data-last-id="{{ (int) $messages->max('id') }}"
                     data-read-up-to="{{ $readUpTo }}"
                     data-other-name="{{ $other?->name }}"
                     role="log" aria-live="polite" aria-label="Pesan dengan {{ $other?->name }}">
                    @if($messages->isEmpty())
                        <p class="text-center small text-muted my-4" data-chat-empty>Belum ada pesan. Sapa {{ $other?->name }} dulu.</p>
                    @endif
                    @foreach($messages as $m)
                        @include('chat._message', ['p' => \App\Services\Chat\ChatService::present($m, auth()->user()), 'otherName' => $other?->name])
                    @endforeach
                </div>

                <form method="POST" action="{{ route('chat.send', $conversation->id) }}" enctype="multipart/form-data" class="border-top p-2" data-chat-form>
                    @csrf
                    {{-- Sedang membalas pesan tertentu. --}}
                    <div class="chat-compose-bar mb-2" data-chat-replying hidden>
                        <i class="bx bx-reply text-primary" aria-hidden="true"></i>
                        <span class="flex-grow-1 min-w-0 small"><strong data-chat-replying-who></strong><span class="d-block text-truncate text-muted" data-chat-replying-text></span></span>
                        <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-chat-replying-cancel aria-label="Batal membalas"><i class="bx bx-x" aria-hidden="true"></i></button>
                        <input type="hidden" name="reply_to" data-chat-reply-input>
                    </div>
                    {{-- Data yang dibahas (dari tombol "Bahas via chat"): menempel di pesan berikutnya. --}}
                    @if($ref)
                        <div class="chat-compose-bar mb-2" data-chat-ref-chip>
                            <i class="bx bx-link text-primary" aria-hidden="true"></i>
                            <span class="flex-grow-1 min-w-0 small">Membahas <strong>{{ $ref['label'] }}</strong><span class="d-block text-muted">Data ini ditautkan ke pesan yang Anda kirim berikutnya.</span></span>
                            <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-chat-ref-cancel aria-label="Lepas tautan data"><i class="bx bx-x" aria-hidden="true"></i></button>
                            <input type="hidden" name="ref_type" value="{{ $ref['type'] }}">
                            <input type="hidden" name="ref_id" value="{{ $ref['id'] }}">
                        </div>
                    @endif
                    {{-- Pratinjau gambar terpilih (sudah dikompres di browser, maks. 250 KB). --}}
                    <div class="chat-attach-preview align-items-center gap-2 mb-2" data-chat-preview hidden>
                        <img alt="Pratinjau gambar yang akan dikirim" data-chat-preview-img>
                        <small class="text-muted flex-grow-1" data-chat-preview-info aria-live="polite"></small>
                        <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-chat-preview-remove aria-label="Batalkan gambar"><i class="bx bx-x" aria-hidden="true"></i></button>
                    </div>
                    {{-- Sedang merekam pesan suara. --}}
                    <div class="chat-recorder align-items-center gap-2" data-chat-recorder hidden>
                        <button type="button" class="btn btn-icon btn-text-danger flex-shrink-0" data-rec-cancel aria-label="Batalkan rekaman"><i class="bx bx-trash" aria-hidden="true"></i></button>
                        <span class="chat-rec-dot" aria-hidden="true"></span>
                        <span class="flex-grow-1 small"><span data-rec-time aria-live="off">0:00</span> <span class="text-muted">/ 5:00 · merekam…</span></span>
                        <button type="button" class="btn btn-primary btn-icon flex-shrink-0" data-rec-send aria-label="Selesai & kirim pesan suara"><i class="bx bx-send" aria-hidden="true"></i></button>
                    </div>
                    <div class="d-flex gap-2 align-items-end" data-chat-compose>
                        <label class="btn btn-icon btn-text-secondary flex-shrink-0 mb-0" title="Kirim gambar (dikompres otomatis maks. 250 KB)">
                            <i class="bx bx-image-add" aria-hidden="true"></i><span class="visually-hidden">Pilih gambar</span>
                            <input type="file" name="image" accept="image/*" class="d-none" data-chat-image>
                        </label>
                        <label for="chat-input" class="visually-hidden">Tulis pesan</label>
                        <textarea id="chat-input" name="body" rows="1" maxlength="{{ \App\Models\ChatMessage::MAX_LENGTH }}"
                                  class="form-control chat-input" placeholder="Tulis pesan…" title="Enter untuk kirim, Shift+Enter untuk baris baru"></textarea>
                        <button type="button" class="btn btn-icon btn-text-secondary flex-shrink-0" data-rec-start aria-label="Rekam pesan suara" title="Rekam pesan suara (maks. 5 menit, dikompres otomatis)"><i class="bx bx-microphone" aria-hidden="true"></i></button>
                        <button type="submit" class="btn btn-primary btn-icon flex-shrink-0" aria-label="Kirim pesan"><i class="bx bx-send" aria-hidden="true"></i></button>
                    </div>
                </form>
            @else
                <div class="m-auto text-center text-muted p-4">
                    <i class="bx bx-chat display-4 d-block mb-2" aria-hidden="true"></i>
                    @if($ref)<span class="d-block mb-1">Membahas <strong>{{ $ref['label'] }}</strong>.</span>@endif
                    Pilih percakapan atau cari user untuk mulai chat.
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/chat.js') }}?v={{ @filemtime(public_path('assets/js/chat.js')) }}"></script>
@endpush

{{--
    Satu notifikasi. $compact = true untuk dropdown lonceng (tanpa tombol tindakan).
    Tombol "Tinjau" hanya untuk approval yang masih menunggu DAN user punya permission
    penindaknya; persetujuan dijalankan di halaman modul asal, bukan di sini.
--}}
@php
    $unread = $n->isUnread();
    $badge = $n->approvalBadge();
    $canAct = $n->isApprovalPending() && $n->action_permission && auth()->user()?->can($n->action_permission);
@endphp
<li class="list-group-item inbox-item {{ $unread ? 'inbox-unread' : '' }} {{ $compact ? 'px-3 py-2' : 'py-3' }}">
    <div class="d-flex gap-3 align-items-start">
        <span class="avatar avatar-sm flex-shrink-0 mt-1">
            <span class="avatar-initial rounded-circle bg-label-{{ $n->color() }}"><i class="bx {{ $n->icon() }}" aria-hidden="true"></i></span>
        </span>

        <div class="flex-grow-1 min-w-0">
            <a href="{{ route('inbox.open', $n->id) }}" class="d-block text-body inbox-title {{ $unread ? 'fw-semibold' : '' }}">
                @if($unread)<span class="inbox-dot" aria-hidden="true"></span><span class="visually-hidden">Belum dibaca: </span>@endif
                {{ $n->title }}
            </a>
            @if($n->body)
                <small class="d-block text-muted {{ $compact ? 'text-truncate' : '' }}">{{ $n->body }}</small>
            @endif
            <small class="d-flex flex-wrap align-items-center gap-1 text-muted mt-1">
                <span class="badge bg-label-{{ \App\Models\UserNotification::CATEGORIES[$n->category][2] ?? 'secondary' }}">{{ $n->categoryLabel() }}</span>
                @if($badge)<span class="badge bg-label-{{ $badge[1] }}">{{ $badge[0] }}</span>@endif
                @if($n->priority === 'high')<span class="badge bg-label-danger">Prioritas tinggi</span>@endif
                @unless($compact)<span>{{ $n->moduleLabel() }}</span><span aria-hidden="true">·</span>@endunless
                @if($n->actor_name)<span>{{ $n->actor_name }}</span><span aria-hidden="true">·</span>@endif
                <x-time :at="$n->created_at" />
                @if($n->reference && ! $compact)<span aria-hidden="true">·</span><code class="small">{{ $n->reference }}</code>@endif
            </small>
        </div>

        @unless($compact)
            <div class="d-flex flex-column flex-sm-row align-items-end align-items-sm-center gap-1 flex-shrink-0">
                @if($canAct)
                    <a href="{{ route('inbox.open', $n->id) }}" class="btn btn-sm btn-warning text-nowrap">Tinjau<span class="visually-hidden"> {{ $n->title }}</span></a>
                @elseif($n->url)
                    <a href="{{ route('inbox.open', $n->id) }}" class="btn btn-sm btn-outline-secondary text-nowrap">Buka<span class="visually-hidden"> {{ $n->title }}</span></a>
                @endif

                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tindakan lain">
                        <i class="bx bx-dots-vertical-rounded" aria-hidden="true"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <form method="POST" action="{{ route($unread ? 'inbox.read' : 'inbox.unread', $n->id) }}">
                            @csrf
                            <button type="submit" class="dropdown-item">
                                <i class="bx {{ $unread ? 'bx-check' : 'bx-envelope' }} me-1" aria-hidden="true"></i>{{ $unread ? 'Tandai dibaca' : 'Tandai belum dibaca' }}
                            </button>
                        </form>
                        @if($n->archived_at)
                            <form method="POST" action="{{ route('inbox.restore', $n->id) }}">
                                @csrf
                                <button type="submit" class="dropdown-item"><i class="bx bx-undo me-1" aria-hidden="true"></i>Kembalikan ke kotak masuk</button>
                            </form>
                        @elseif($n->canArchive())
                            <form method="POST" action="{{ route('inbox.archive', $n->id) }}">
                                @csrf
                                <button type="submit" class="dropdown-item"><i class="bx bx-archive-in me-1" aria-hidden="true"></i>Arsipkan</button>
                            </form>
                        @else
                            <span class="dropdown-item-text small text-muted">Approval menunggu tidak bisa diarsipkan</span>
                        @endif
                    </div>
                </div>
            </div>
        @endunless
    </div>
</li>

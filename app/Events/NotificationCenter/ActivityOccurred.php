<?php

namespace App\Events\NotificationCenter;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Notifikasi langsung ke user tertentu (kategori activity / system / comment / mention).
 * Penerima ditentukan modul pemanggil berdasarkan aturan bisnisnya — bukan broadcast.
 *
 * $notification: category, type, module, title, body?, reference?, url?, priority?,
 * subject_type?, subject_id?, actor_id?, actor_name?, dedupe_key?
 */
class ActivityOccurred implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $notification
     */
    public function __construct(public array $userIds, public array $notification) {}
}

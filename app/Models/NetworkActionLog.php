<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Langkah eksekusi tindakan jaringan (append-only, tanpa kredensial). */
class NetworkActionLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log tindakan jaringan tidak dapat diubah.'));
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(NetworkAction::class, 'network_action_id');
    }
}

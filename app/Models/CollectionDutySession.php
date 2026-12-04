<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sesi "bertugas" petugas kolektif: lokasi berkala hanya dicatat di dalam sesi ini. */
class CollectionDutySession extends Model
{
    public const END_REASONS = ['manual' => 'Diakhiri petugas', 'logout' => 'Keluar dari app', 'auto' => 'Otomatis'];

    protected $fillable = ['client_uuid', 'user_id', 'started_at', 'ended_at', 'end_reason'];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(CollectionLocation::class, 'duty_session_id');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }
}

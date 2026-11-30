<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * User (dari Gudang) yang ditunjuk sebagai petugas kolektif. Baris tidak
 * dihapus, hanya dinonaktifkan; setiap perubahan tercatat di audit trail.
 */
class Collector extends Model
{
    use Auditable, HasAuditUsers;

    public const AUDIT_MODULE = 'collection';

    protected $table = 'collection_collectors';

    protected $fillable = ['user_id', 'team_id', 'is_active', 'notes', 'activated_at', 'deactivated_at', 'created_by', 'updated_by'];

    protected $casts = [
        'is_active' => 'boolean',
        'activated_at' => 'datetime',
        'deactivated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(CollectionTeam::class, 'team_id');
    }
}

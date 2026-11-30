<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tim / kelompok penagihan kolektif. */
class CollectionTeam extends Model
{
    use Auditable, HasAuditUsers;

    public const AUDIT_MODULE = 'collection';

    protected $fillable = ['name', 'description', 'is_active', 'created_by', 'updated_by'];

    protected $casts = ['is_active' => 'boolean'];

    public function collectors(): HasMany
    {
        return $this->hasMany(Collector::class, 'team_id');
    }
}

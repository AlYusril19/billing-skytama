<?php

namespace Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Landing\Models\Concerns\LandingContent;

/** Pengaturan key-value khusus landing (lihat Landing\Support\LandingSettings). */
class Setting extends Model
{
    use LandingContent;

    protected $table = 'landing_settings';

    protected $fillable = ['key', 'value'];

    public function tracksAuditUsers(): bool
    {
        return false;
    }
}

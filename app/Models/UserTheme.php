<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pilihan tema milik satu pengguna. Tidak ada baris = tampilan bawaan. */
class UserTheme extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'settings'];

    protected $casts = ['settings' => 'array'];
}

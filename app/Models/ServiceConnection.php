<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceConnection extends Model
{
    public function customerService()
    {
        return $this->belongsTo(CustomerService::class);
    }
}

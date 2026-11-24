<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerFile extends Model
{
    protected $fillable = [
        'customer_id',
        'type',
        'disk',
        'path',
        'file_name',
        'mime_type',
        'file_size',
        'description',
        'uploaded_by',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    // Type Documents
    public const TYPE_KTP = 'ktp';
    public const TYPE_KK = 'kk';
    public const TYPE_NPWP = 'npwp';

    public const TYPE_CUSTOMER_PHOTO = 'customer_photo';

    public const TYPE_HOUSE_FRONT = 'house_front';
    public const TYPE_HOUSE_INSIDE = 'house_inside';

    public const TYPE_INSTALLATION = 'installation';

    public const TYPE_ODP = 'odp';
    public const TYPE_ONT = 'ont';

    public const TYPE_AGREEMENT = 'agreement';

    public const TYPE_OTHER = 'other';

    public const TYPES = [
        self::TYPE_KTP,
        self::TYPE_KK,
        self::TYPE_NPWP,
        self::TYPE_CUSTOMER_PHOTO,
        self::TYPE_HOUSE_FRONT,
        self::TYPE_HOUSE_INSIDE,
        self::TYPE_INSTALLATION,
        self::TYPE_ODP,
        self::TYPE_ONT,
        self::TYPE_AGREEMENT,
        self::TYPE_OTHER,
    ];
}

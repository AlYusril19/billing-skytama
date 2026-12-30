<?php

namespace App\Services\NotificationCenter;

use App\Services\NotificationCenter\Sources\ApprovalSource;
use App\Services\NotificationCenter\Sources\BillingTakedownSource;
use App\Services\NotificationCenter\Sources\CollectionReceiptSource;
use App\Services\NotificationCenter\Sources\CompensationSource;
use App\Services\NotificationCenter\Sources\ManualBillingSource;
use App\Services\NotificationCenter\Sources\MitraTakedownSource;
use App\Services\NotificationCenter\Sources\PaymentCancellationSource;
use App\Services\NotificationCenter\Sources\NetworkActionSource;
use App\Services\NotificationCenter\Sources\PortalActivationSource;
use App\Services\NotificationCenter\Sources\PortalChangeSource;
use App\Services\NotificationCenter\Sources\ReprintRequestSource;
use App\Services\NotificationCenter\Sources\SyncConflictSource;
use InvalidArgumentException;

/** Daftar proses persetujuan existing yang diteruskan ke Notification Center. */
class ApprovalSources
{
    /** @var list<class-string<ApprovalSource>> */
    public const SOURCES = [
        CollectionReceiptSource::class,
        SyncConflictSource::class,
        ReprintRequestSource::class,
        NetworkActionSource::class,
        CompensationSource::class,
        PortalChangeSource::class,
        PortalActivationSource::class,
        MitraTakedownSource::class,
        PaymentCancellationSource::class,
        BillingTakedownSource::class,
        ManualBillingSource::class,
    ];

    /** @var array<string, ApprovalSource>|null */
    private ?array $sources = null;

    /** @return array<string, ApprovalSource> */
    public function all(): array
    {
        if ($this->sources === null) {
            $this->sources = [];
            foreach (self::SOURCES as $class) {
                $source = app($class);
                $this->sources[$source->key()] = $source;
            }
        }

        return $this->sources;
    }

    public function get(string $key): ApprovalSource
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Sumber approval tidak dikenal: {$key}");
    }

    /** Sumber untuk kelas model (subject_type) — null bila bukan objek approval. */
    public function forModel(string $class): ?ApprovalSource
    {
        foreach ($this->all() as $source) {
            if ($source->model() === $class) {
                return $source;
            }
        }

        return null;
    }
}

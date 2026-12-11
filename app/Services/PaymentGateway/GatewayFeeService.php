<?php

namespace App\Services\PaymentGateway;

use App\Models\OnlinePayment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\Log;

/**
 * Biaya admin payment gateway & uang bersih per transaksi online (untuk finance).
 *
 * Callback Duitku tidak membawa biaya admin, jadi setelah lunas biaya diambil
 * dari API cek status Duitku (perintah terjadwal payments:sync-gateway-fees).
 * Bila Duitku tidak mengembalikan biaya, admin dapat mengisinya manual.
 */
class GatewayFeeService
{
    public function __construct(
        private PaymentGatewayClient $gateway,
        private AuditLogger $audit,
    ) {}

    /** merchant = biaya dipotong dari dana diterima; customer = dibayar pelanggan di atas nominal. */
    public static function feeBearer(): string
    {
        return config('services.duitku.fee_bearer') === 'customer' ? 'customer' : 'merchant';
    }

    /** Uang bersih yang diterima perusahaan untuk nominal & biaya admin tertentu. */
    public static function netAmount(float $amount, float $fee): float
    {
        return round(self::feeBearer() === 'merchant' ? $amount - $fee : $amount, 2);
    }

    /** Kolom yang diisi saat biaya admin diketahui. */
    public static function feeAttributes(float $amount, float $fee, string $source): array
    {
        return [
            'fee' => round($fee, 2),
            'net_amount' => self::netAmount($amount, $fee),
            'fee_source' => $source,
            'fee_checked_at' => now(),
        ];
    }

    /** settlementDate dari payload callback Duitku (YYYY-MM-DD), bila ada. */
    public static function settlementDateFrom(?array $payload): ?string
    {
        $date = $payload['settlementDate'] ?? null;

        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}/', $date) ? substr($date, 0, 10) : null;
    }

    /** Isi / koreksi biaya admin secara manual (transaksi sudah dibayar). */
    public function setManual(OnlinePayment $online, float $fee, ?User $actor): OnlinePayment
    {
        if ($online->status !== OnlinePayment::STATUS_PAID) {
            throw new DomainException('Biaya admin hanya bisa diisi untuk transaksi yang sudah dibayar.');
        }
        if ($fee < 0 || $fee > (float) $online->amount) {
            throw new DomainException('Biaya admin harus antara 0 dan nominal transaksi.');
        }

        $old = ['fee' => $online->fee !== null ? (float) $online->fee : null, 'fee_source' => $online->fee_source];
        $online->update(self::feeAttributes((float) $online->amount, $fee, OnlinePayment::FEE_SOURCE_MANUAL));

        $this->audit->record('payment.gateway_fee_set', 'payments', $online, $old, [
            'fee' => (float) $online->fee,
            'net_amount' => (float) $online->net_amount,
            'fee_source' => OnlinePayment::FEE_SOURCE_MANUAL,
        ], $online->merchant_order_id, [], $actor);

        return $online->fresh();
    }

    /**
     * Ambil biaya admin dari Duitku untuk transaksi lunas yang belum punya biaya.
     * Dibatasi jumlahnya karena Duitku membatasi frekuensi API cek status;
     * tiap transaksi dicoba paling sering sekali per 6 jam, paling lama 30 hari.
     *
     * @return array{checked: int, filled: int}
     */
    public function syncFees(int $limit = 20): array
    {
        $result = ['checked' => 0, 'filled' => 0];

        if (! $this->gateway->enabled()) {
            return $result;
        }

        $candidates = OnlinePayment::query()
            ->where('status', OnlinePayment::STATUS_PAID)
            ->whereNull('fee')
            ->where('paid_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q->whereNull('fee_checked_at')->orWhere('fee_checked_at', '<=', now()->subHours(6)))
            ->orderBy('fee_checked_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($candidates as $online) {
            try {
                $status = $this->gateway->checkStatus($online->merchant_order_id);
            } catch (GatewayException $e) {
                Log::warning('Ambil biaya admin gateway gagal', ['merchantOrderId' => $online->merchant_order_id, 'error' => $e->getMessage()]);
                break; // jangan terus memukul API yang sedang menolak
            }

            $result['checked']++;

            if ($status['status'] === 'paid' && is_numeric($status['fee'])) {
                $online->update(self::feeAttributes((float) $online->amount, (float) $status['fee'], OnlinePayment::FEE_SOURCE_GATEWAY));
                $result['filled']++;
            } else {
                $online->update(['fee_checked_at' => now()]);
            }
        }

        return $result;
    }
}

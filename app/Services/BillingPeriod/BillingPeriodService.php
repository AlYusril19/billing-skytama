<?php

namespace App\Services\BillingPeriod;

use App\Models\BillingPeriod;
use App\Services\Configuration\ConfigurationService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;

class BillingPeriodService
{
    public function __construct(
        private ConfigurationService $configurationService
    ) {}

    public function paginate(int $perPage = 10)
    {
        return BillingPeriod::query()
            ->withCount('billings')
            ->latest('year')
            ->latest('month')
            ->paginate($perPage);
    }

    public static function codeFor(int $year, int $month): string
    {
        return sprintf('BP%04d%02d', $year, $month);
    }

    /**
     * Nilai awal form / periode otomatis: bulan berjalan dengan tanggal
     * penagihan dari konfigurasi "billing_day" (dibatasi akhir bulan).
     *
     * @return array{month: int, year: int, billing_date: string}
     */
    public function defaultsFor(CarbonInterface $date): array
    {
        $month = Carbon::create($date->year, $date->month, 1);
        $day = max(1, (int) $this->configurationService->get('billing_day', 5));

        return [
            'month' => $month->month,
            'year' => $month->year,
            'billing_date' => $month->copy()->day(min($day, $month->daysInMonth))->toDateString(),
        ];
    }

    public function create(array $data, ?int $userId = null): BillingPeriod
    {
        $month = (int) $data['month'];
        $year = (int) $data['year'];
        $userId ??= Auth::id();

        // Carbon::create (bukan now()->setMonth) agar tanggal 29–31 tidak
        // meloncat ke bulan berikutnya.
        $startDate = Carbon::create($year, $month, 1);

        return BillingPeriod::create([
            'code' => self::codeFor($year, $month),
            'month' => $month,
            'year' => $year,
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->copy()->endOfMonth()->toDateString(),
            'billing_date' => $data['billing_date'],
            'status' => 'draft',
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    /** Periode bulan tersebut; dibuat otomatis bila belum ada. */
    public function findOrCreateFor(CarbonInterface $date, ?int $userId = null): BillingPeriod
    {
        $existing = BillingPeriod::withTrashed()
            ->where('code', self::codeFor($date->year, $date->month))
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            return $existing;
        }

        return $this->create($this->defaultsFor($date), $userId);
    }
}

<?php

namespace App\Services\Billing;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Models\Customer;
use App\Models\CustomerDeposit;
use App\Models\CustomerService;
use App\Models\OpeningBalanceBatch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\BillingPeriod\BillingPeriodService;
use App\Services\Deposit\DepositService;
use Carbon\Carbon;
use DateTimeImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/**
 * Migrasi saldo awal (cut-over) dari pembukuan lama.
 *
 * - Tagihan lama yang belum lunas → billings tipe "opening" di periode bulan asalnya
 *   (periode baru dibuat berstatus closed agar tidak pernah di-generate). Nominal =
 *   sisa belum dibayar; nominal asli & yang sudah dibayar disimpan di prorate_snapshot.
 *   Tidak ada baris payments palsu, jadi laporan kas & target tidak tersentuh.
 * - Bayar di muka / kelebihan bayar → customer_deposits sumber "opening", is_cash = false
 *   (uang diterima sebelum cut-over). Saldo memotong tagihan pertama hasil generate.
 * - Alur: unggah → pratinjau (tidak menyimpan) → posting (satu transaksi, semua atau
 *   tidak sama sekali, total harus sama dengan total kontrol) → bisa dibatalkan selama
 *   belum ada transaksi baru pada tagihan / saldo batch itu.
 * - Tidak mengirim notifikasi. Audit: satu event per batch.
 *
 * Rancangan & keputusan: docs/modules/OPENING-BALANCE.md.
 */
class OpeningBalanceService
{
    public const MAX_ROWS = 5000;

    public const MAX_FILE_KB = 5120;

    public const PREVIEW_TTL_MINUTES = 60;

    public const INVOICE_PREFIX = 'MIG';

    public const TYPE_BILLING = 'tagihan';

    public const TYPE_DEPOSIT = 'saldo';

    /** Kolom template: key => [judul, wajib, keterangan, contoh]. */
    public const COLUMNS = [
        'customer_code' => ['Kode Customer', true, 'Kode customer di Billing (CUS000123). Customer & layanannya harus sudah ada.', 'CUS000123'],
        'type' => ['Jenis', true, '"tagihan" = tunggakan satu bulan; "saldo" = bayar di muka / kelebihan bayar.', 'tagihan'],
        'month' => ['Bulan', false, 'Wajib untuk tagihan. Bulan tagihan asal, format 2026-07 atau 07/2026. Harus sebelum bulan cut-over.', '2026-07'],
        'amount' => ['Nominal Tagihan', false, 'Wajib untuk tagihan. Nominal asli tagihan bulan itu (rupiah, tanpa titik).', '150000'],
        'paid' => ['Sudah Dibayar', false, 'Bagian yang sudah dibayar sebelum cut-over (bayar sebagian). Kosong = 0.', '50000'],
        'due_date' => ['Jatuh Tempo', false, 'Jatuh tempo asli, format 2026-07-05. Kosong = tanggal tagih bulan itu.', '2026-07-05'],
        'deposit' => ['Nominal Saldo', false, 'Wajib untuk saldo. Uang pelanggan yang belum terpakai per tanggal cut-over.', ''],
        'note' => ['Catatan', false, 'Referensi ke pembukuan lama (no. kartu, halaman buku).', 'Kartu bayar no. 45'],
    ];

    public function __construct(
        private BillingPeriodService $periods,
        private DepositService $deposits,
        private AuditLogger $audit,
    ) {}

    // ── Template ────────────────────────────────────────────────────────────

    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ob').'.xlsx';
        $options = new WriterOptions;
        foreach ([18, 12, 12, 18, 16, 16, 16, 34] as $i => $width) {
            $options->setColumnWidth($width, $i + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($path);
        $header = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('696CFF');

        $writer->getCurrentSheet()->setName('Saldo Awal');
        $writer->addRow(Row::fromValues(array_map(fn ($c) => $c[0].($c[1] ? ' *' : ''), array_values(self::COLUMNS)), $header));

        $guide = $writer->addNewSheetAndMakeItCurrent();
        $guide->setName('Petunjuk');
        $writer->addRow(Row::fromValues(['Petunjuk impor saldo awal'], (new Style)->setFontBold()->setFontSize(14)));
        foreach ([
            'Satu baris = satu bulan tunggakan satu pelanggan (jenis "tagihan"), atau satu saldo pelanggan (jenis "saldo").',
            'Contoh menunggak Juli & September: dua baris "tagihan" (2026-07 dan 2026-09). Bulan yang sudah lunas tidak perlu ditulis.',
            'Bayar sebagian: isi Nominal Tagihan = nominal asli, Sudah Dibayar = yang sudah diterima. Yang ditagih = sisanya.',
            'Satu pelanggan tidak boleh punya tunggakan dan saldo sekaligus: hitung selisihnya di pembukuan lama terlebih dahulu.',
            'Customer dan layanannya harus sudah dibuat di Billing. Status layanan (aktif / suspend / putus) diatur di Billing.',
            'Semua baris divalidasi; bila ada satu error, tidak ada yang disimpan. Total harus sama dengan total kontrol.',
            'Maksimal '.self::MAX_ROWS.' baris per file. Simpan sebagai .xlsx.',
        ] as $line) {
            $writer->addRow(Row::fromValues(['• '.$line]));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Kolom', 'Wajib', 'Keterangan', 'Contoh'], $header));
        foreach (self::COLUMNS as [$label, $required, $description, $example]) {
            $writer->addRow(Row::fromValues([$label, $required ? 'Ya' : '-', $description, $example]));
        }
        $writer->close();

        return $path;
    }

    // ── Pratinjau ───────────────────────────────────────────────────────────

    public static function metaRules(): array
    {
        return [
            'cutover_date' => ['required', 'date_format:Y-m-d'],
            'control_receivable' => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'control_deposit' => ['nullable', 'numeric', 'min:0', 'max:99999999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Baca & validasi file, simpan sementara. Tidak menulis ke database.
     *
     * @param  array{cutover_date: string, control_receivable: mixed, control_deposit?: mixed, notes?: ?string}  $meta
     */
    public function preview(UploadedFile $file, array $meta, ?User $user): array
    {
        $rows = $this->read($file->getRealPath());
        $token = Str::random(40);
        $meta = [
            'cutover_date' => Carbon::parse($meta['cutover_date'])->toDateString(),
            'control_receivable' => round((float) $meta['control_receivable'], 2),
            'control_deposit' => round((float) ($meta['control_deposit'] ?? 0), 2),
            'notes' => $meta['notes'] ?? null,
        ];

        Cache::put($this->cacheKey($token), [
            'owner' => $this->owner($user),
            'file' => $file->getClientOriginalName(),
            'hash' => hash_file('sha256', $file->getRealPath()),
            'meta' => $meta,
            'rows' => $rows,
        ], now()->addMinutes(self::PREVIEW_TTL_MINUTES));

        return $this->find($token, $user);
    }

    /** Pratinjau tersimpan, divalidasi ulang terhadap data terkini. Null bila tidak ada / milik user lain. */
    public function find(string $token, ?User $user): ?array
    {
        $stored = Cache::get($this->cacheKey($token));

        if (! $stored || $stored['owner'] !== $this->owner($user)) {
            return null;
        }

        return ['token' => $token, 'file' => $stored['file'], 'hash' => $stored['hash'], 'meta' => $stored['meta']]
            + $this->analyze($stored['rows'], $stored['meta'], $stored['hash']);
    }

    /**
     * Validasi semua baris.
     *
     * @return array{rows: array<int, array>, errors: array<int, list<string>>, warnings: array<int, list<string>>, blockers: list<string>, summary: array, valid: bool}
     */
    public function analyze(array $raw, array $meta, ?string $hash = null): array
    {
        $cutover = Carbon::parse($meta['cutover_date'])->startOfDay();
        $cutoverMonth = $cutover->copy()->startOfMonth();
        $codes = collect($raw)->pluck('customer_code')->filter()->map(fn ($c) => strtoupper(trim((string) $c)))->unique()->values();

        $customers = Customer::withTrashed()
            ->whereIn('customer_code', $codes)
            ->with(['services' => fn ($q) => $q->with('package')->orderByDesc('id')])
            ->get()
            ->keyBy(fn ($c) => strtoupper($c->customer_code));

        $periodCodes = [];
        $rows = [];
        $errors = [];
        $warnings = [];

        foreach ($raw as $line => $r) {
            $msg = [];
            $warn = [];
            $code = strtoupper(trim((string) ($r['customer_code'] ?? '')));
            $type = mb_strtolower(trim((string) ($r['type'] ?? '')));
            $customer = $customers[$code] ?? null;
            /** @var CustomerService|null $service */
            $service = $customer?->services->first();

            if ($code === '') {
                $msg[] = 'Kode Customer wajib diisi.';
            } elseif (! $customer) {
                $msg[] = "Customer {$code} tidak ditemukan.";
            } elseif ($customer->trashed()) {
                $msg[] = "Customer {$code} diarsipkan. Pulihkan dulu dari menu Arsip.";
            } elseif (! $service) {
                $msg[] = "Customer {$code} belum punya layanan. Buat layanannya dulu.";
            }

            if (! in_array($type, [self::TYPE_BILLING, self::TYPE_DEPOSIT], true)) {
                $msg[] = 'Jenis harus "tagihan" atau "saldo".';
            }

            $month = $this->month($r['month'] ?? null);
            $amount = $this->money($r['amount'] ?? null);
            $paid = $this->money($r['paid'] ?? null) ?? 0.0;
            $deposit = $this->money($r['deposit'] ?? null);
            $dueDate = $this->date($r['due_date'] ?? null);
            $note = isset($r['note']) ? mb_substr(trim((string) $r['note']), 0, 500) : null;

            foreach (['amount' => $amount, 'paid' => $paid, 'deposit' => $deposit] as $field => $value) {
                if ($value === false) {
                    $msg[] = self::COLUMNS[$field][0].' bukan angka yang valid.';
                }
            }

            $row = [
                'customer_code' => $code,
                'customer_id' => $customer?->id,
                'customer_name' => $customer?->name,
                'service_id' => $service?->id,
                'type' => $type,
                'month' => $month ? $month->format('Y-m') : null,
                'amount' => is_float($amount) ? $amount : null,
                'paid' => is_float($paid) ? $paid : 0.0,
                'remaining' => null,
                'due_date' => $dueDate ? $dueDate->toDateString() : null,
                'deposit' => is_float($deposit) ? $deposit : null,
                'note' => $note,
            ];

            if ($type === self::TYPE_BILLING) {
                if ($month === null) {
                    $msg[] = ($r['month'] ?? null) === null
                        ? 'Bulan wajib diisi untuk tagihan.'
                        : 'Bulan "'.$this->display($r['month']).'" tidak dikenali. Gunakan format 2026-07.';
                } elseif ($month->gte($cutoverMonth)) {
                    $msg[] = 'Bulan '.$month->translatedFormat('F Y').' tidak sebelum bulan cut-over ('.$cutoverMonth->translatedFormat('F Y').'). Tagihan bulan cut-over dibuat oleh generate.';
                }
                if (! is_float($amount) || $amount <= 0) {
                    $msg[] = 'Nominal Tagihan wajib diisi dan lebih dari 0.';
                } elseif (is_float($paid) && ($paid < 0 || $paid >= $amount)) {
                    $msg[] = $paid >= $amount
                        ? 'Sudah Dibayar sama dengan / melebihi nominal tagihan: tagihan lunas tidak perlu diimpor.'
                        : 'Sudah Dibayar tidak boleh negatif.';
                } else {
                    $row['remaining'] = round($amount - $paid, 2);
                }
                if (($r['due_date'] ?? null) !== null && $dueDate === null) {
                    $msg[] = 'Jatuh Tempo "'.$this->display($r['due_date']).'" tidak dikenali. Gunakan format 2026-07-05.';
                }
                if (is_float($deposit) && $deposit > 0) {
                    $msg[] = 'Nominal Saldo hanya untuk jenis "saldo".';
                }

                if ($month) {
                    $periodCodes[$line] = BillingPeriodService::codeFor($month->year, $month->month);
                }
                if ($dueDate && $dueDate->gte($cutover)) {
                    $warn[] = 'Jatuh tempo pada / setelah tanggal cut-over.';
                }
                $price = (float) ($service?->package?->monthly_price ?? 0);
                if (is_float($amount) && $price > 0 && ($amount > $price * 1.5 || $amount < $price * 0.5)) {
                    $warn[] = 'Nominal berbeda jauh dari harga paket sekarang (Rp'.number_format($price, 0, ',', '.').').';
                }
            } elseif ($type === self::TYPE_DEPOSIT) {
                if (! is_float($deposit) || $deposit <= 0) {
                    $msg[] = 'Nominal Saldo wajib diisi dan lebih dari 0.';
                }
                if ($month !== null || (is_float($amount) && $amount > 0) || $paid > 0) {
                    $msg[] = 'Baris saldo tidak memakai kolom Bulan / Nominal Tagihan / Sudah Dibayar.';
                }
            }

            if ($customer && ! $customer->trashed()) {
                if ($customer->status === 'prospect') {
                    $warn[] = 'Customer masih berstatus prospek.';
                }
                if ($service?->status === CustomerService::STATUS_TERMINATED) {
                    $warn[] = 'Layanan sudah diputus: tunggakan tetap ditagih sebagai piutang.';
                }
            }

            $rows[$line] = $row;
            if ($msg !== []) {
                $errors[$line] = $msg;
            }
            if ($warn !== []) {
                $warnings[$line] = $warn;
            }
        }

        // Pemeriksaan antar-baris & terhadap database.
        $seenMonth = [];
        $types = [];
        foreach ($rows as $line => $row) {
            if ($row['customer_id']) {
                $types[$row['customer_id']][$row['type']][] = $line;
            }
            if ($row['type'] === self::TYPE_BILLING && $row['customer_id'] && $row['month']) {
                $key = $row['customer_id'].'|'.$row['month'];
                if (isset($seenMonth[$key])) {
                    $errors[$line][] = "Bulan {$row['month']} untuk customer ini sudah ada di baris {$seenMonth[$key]}.";
                } else {
                    $seenMonth[$key] = $line;
                }
            }
            if ($row['type'] === self::TYPE_DEPOSIT && $row['customer_id'] && count($types[$row['customer_id']][self::TYPE_DEPOSIT] ?? []) > 1) {
                $errors[$line][] = 'Customer ini punya lebih dari satu baris saldo: gabungkan menjadi satu.';
            }
        }
        foreach ($types as $byType) {
            if (isset($byType[self::TYPE_BILLING], $byType[self::TYPE_DEPOSIT])) {
                foreach ($byType[self::TYPE_DEPOSIT] as $line) {
                    $errors[$line][] = 'Customer ini juga punya tunggakan di file: hitung selisih tunggakan dan saldo di pembukuan lama, lalu tulis satu jenis saja.';
                }
            }
        }

        // Layanan sudah punya tagihan di bulan itu (termasuk yang dihapus: indeks unik).
        $periods = BillingPeriod::withTrashed()->whereIn('code', array_unique($periodCodes))->get()->keyBy('code');
        if ($periods->isNotEmpty()) {
            $existing = Billing::withTrashed()
                ->whereIn('billing_period_id', $periods->pluck('id'))
                ->whereIn('customer_service_id', collect($rows)->pluck('service_id')->filter()->unique())
                ->get(['billing_period_id', 'customer_service_id', 'invoice_number'])
                ->keyBy(fn ($b) => $b->billing_period_id.'|'.$b->customer_service_id);

            foreach ($periodCodes as $line => $periodCode) {
                $period = $periods[$periodCode] ?? null;
                $service = $rows[$line]['service_id'];
                if ($period && $service && ($hit = $existing[$period->id.'|'.$service] ?? null)) {
                    $errors[$line][] = "Layanan ini sudah punya tagihan {$hit->invoice_number} di bulan {$rows[$line]['month']}.";
                } elseif ($period && $period->status !== 'closed') {
                    $warnings[$line][] = "Periode {$periodCode} sudah ada di Billing (status {$period->status}).";
                }
            }
        }

        foreach ($errors as $line => $list) {
            $errors[$line] = array_values(array_unique($list));
        }
        ksort($errors);

        $summary = $this->summarize($rows, $errors, $meta);
        $blockers = [];
        if ($rows === []) {
            $blockers[] = 'File tidak berisi data.';
        }
        if ($errors !== []) {
            $blockers[] = count($errors).' baris tidak valid. Perbaiki file lalu unggah ulang.';
        }
        if (abs($summary['billing_amount'] - $meta['control_receivable']) > 0.004) {
            $blockers[] = 'Total sisa tagihan (Rp'.number_format($summary['billing_amount'], 0, ',', '.').') tidak sama dengan total kontrol piutang (Rp'.number_format($meta['control_receivable'], 0, ',', '.').').';
        }
        if (abs($summary['deposit_amount'] - $meta['control_deposit']) > 0.004) {
            $blockers[] = 'Total saldo (Rp'.number_format($summary['deposit_amount'], 0, ',', '.').') tidak sama dengan total kontrol saldo (Rp'.number_format($meta['control_deposit'], 0, ',', '.').').';
        }
        if ($hash && ($dup = OpeningBalanceBatch::where('file_hash', $hash)->where('status', OpeningBalanceBatch::STATUS_POSTED)->value('code'))) {
            $blockers[] = "File yang sama sudah diposting sebagai batch {$dup}.";
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
            'warnings' => $warnings,
            'blockers' => $blockers,
            'summary' => $summary,
            'valid' => $blockers === [],
        ];
    }

    private function summarize(array $rows, array $errors, array $meta): array
    {
        $valid = collect($rows)->reject(fn ($r, $line) => isset($errors[$line]));
        $billings = $valid->where('type', self::TYPE_BILLING);
        $deposits = $valid->where('type', self::TYPE_DEPOSIT);

        return [
            'rows' => count($rows),
            'invalid_rows' => count($errors),
            'customers' => $valid->pluck('customer_id')->filter()->unique()->count(),
            'billing_count' => $billings->count(),
            'billing_original' => round((float) $billings->sum('amount'), 2),
            'billing_paid_before' => round((float) $billings->sum('paid'), 2),
            'billing_amount' => round((float) $billings->sum('remaining'), 2),
            'deposit_count' => $deposits->count(),
            'deposit_amount' => round((float) $deposits->sum('deposit'), 2),
            'control_receivable' => $meta['control_receivable'],
            'control_deposit' => $meta['control_deposit'],
            'by_month' => $billings->groupBy('month')->sortKeys()
                ->map(fn (Collection $g, $month) => ['month' => $month, 'count' => $g->count(), 'amount' => round((float) $g->sum('remaining'), 2)])
                ->values()->all(),
        ];
    }

    // ── Posting ─────────────────────────────────────────────────────────────

    /** @throws DomainException */
    public function post(string $token, ?User $user): OpeningBalanceBatch
    {
        $stored = Cache::get($this->cacheKey($token));

        if (! $stored || $stored['owner'] !== $this->owner($user)) {
            throw new DomainException('Pratinjau saldo awal tidak ditemukan atau sudah kedaluwarsa. Unggah ulang file.');
        }

        $userId = $user?->getKey();

        // Dikunci agar dua posting bersamaan tidak lolos validasi yang sama.
        $lock = Cache::lock('opening-balance:post', 300);
        if (! $lock->get()) {
            throw new DomainException('Posting saldo awal lain sedang berjalan. Coba lagi sebentar.');
        }

        try {
            $batch = DB::transaction(fn () => $this->postRows($stored, $userId));
        } finally {
            $lock->release();
        }

        Cache::forget($this->cacheKey($token));

        return $batch->fresh();
    }

    private function postRows(array $stored, ?int $userId): OpeningBalanceBatch
    {
        $result = $this->analyze($stored['rows'], $stored['meta'], $stored['hash']);
        if (! $result['valid']) {
            throw new DomainException('Posting dibatalkan: '.implode(' ', $result['blockers']));
        }

        $cutover = Carbon::parse($stored['meta']['cutover_date']);
        $batch = OpeningBalanceBatch::create([
            'code' => $this->nextCode($cutover),
            'cutover_date' => $cutover->toDateString(),
            'status' => OpeningBalanceBatch::STATUS_POSTED,
            'file_name' => mb_substr((string) $stored['file'], 0, 191),
            'file_hash' => $stored['hash'],
            'rows_total' => count($result['rows']),
            'control_receivable' => $stored['meta']['control_receivable'],
            'control_deposit' => $stored['meta']['control_deposit'],
            'notes' => $stored['meta']['notes'],
            'posted_by' => $userId,
            'posted_at' => now(),
        ]);

        $billingIds = [];
        $depositIds = [];
        $createdPeriods = [];
        $services = CustomerService::with(['customer', 'package'])
            ->whereIn('id', collect($result['rows'])->pluck('service_id')->filter()->unique())
            ->get()->keyBy('id');

        foreach ($result['rows'] as $line => $row) {
            $service = $services[$row['service_id']];

            if ($row['type'] === self::TYPE_BILLING) {
                [$period, $created] = $this->closedPeriod(Carbon::createFromFormat('!Y-m', $row['month']), $userId);
                if ($created) {
                    $createdPeriods[] = $period->id;
                }
                $billingIds[] = $this->createBilling($batch, $period, $service, $row, $line, $userId)->id;
            } else {
                $depositIds[] = AuditLogger::withoutAuditing(fn () => $this->deposits->record($service->customer, [
                    'amount' => $row['deposit'],
                    'source' => 'opening',
                    'is_cash' => false,
                    'customer_service_id' => $service->id,
                    'received_date' => $cutover->copy()->subDay()->toDateString(),
                    'reference_number' => $batch->code,
                    'notes' => trim('Saldo awal (migrasi) batch '.$batch->code.'. '.($row['note'] ?? '')),
                    'idempotency_key' => 'opening:'.$batch->code.':'.$line,
                ], $userId))->id;
            }
        }

        $summary = $result['summary'];
        $batch->update([
            'billing_count' => count($billingIds),
            'billing_amount' => $summary['billing_amount'],
            'deposit_count' => count($depositIds),
            'deposit_amount' => $summary['deposit_amount'],
            'items' => ['billing_ids' => $billingIds, 'deposit_ids' => $depositIds, 'period_ids' => array_values(array_unique($createdPeriods))],
        ]);

        $this->audit->record('opening_balance.posted', 'billing', $batch, null, [
            'cutover_date' => $batch->cutover_date->toDateString(),
            'billing_count' => count($billingIds),
            'billing_amount' => $summary['billing_amount'],
            'deposit_count' => count($depositIds),
            'deposit_amount' => $summary['deposit_amount'],
            'customers' => $summary['customers'],
        ], 'Saldo awal '.$batch->code.' dari '.$batch->file_name, [
            'file_hash' => $stored['hash'],
            'billing_ids' => array_slice($billingIds, 0, 500),
            'deposit_ids' => array_slice($depositIds, 0, 500),
            'by_month' => $summary['by_month'],
        ]);

        return $batch;
    }

    /** @return array{0: BillingPeriod, 1: bool} periode, dibuat baru oleh batch ini */
    private function closedPeriod(Carbon $month, ?int $userId): array
    {
        $code = BillingPeriodService::codeFor($month->year, $month->month);
        $period = BillingPeriod::withTrashed()->where('code', $code)->lockForUpdate()->first();

        if ($period) {
            if ($period->trashed()) {
                $period->restore();
            }

            return [$period, false];
        }

        $defaults = $this->periods->defaultsFor($month);

        $period = BillingPeriod::create([
            'code' => $code,
            'month' => $month->month,
            'year' => $month->year,
            'start_date' => $month->copy()->startOfMonth()->toDateString(),
            'end_date' => $month->copy()->endOfMonth()->toDateString(),
            'billing_date' => $defaults['billing_date'],
            // Ditutup: periode migrasi tidak boleh di-generate.
            'status' => 'closed',
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        return [$period, true];
    }

    private function createBilling(OpeningBalanceBatch $batch, BillingPeriod $period, CustomerService $service, array $row, int $line, ?int $userId): Billing
    {
        $month = Carbon::createFromFormat('!Y-m', $row['month']);
        $dueDate = $row['due_date'] ?? $period->billing_date->toDateString();

        return Billing::create([
            'billing_period_id' => $period->id,
            'customer_id' => $service->customer_id,
            'customer_service_id' => $service->id,
            'invoice_number' => self::nextInvoiceNumber($period),
            'billing_type' => Billing::TYPE_OPENING,
            'billing_term' => $service->billing_term ?: CustomerService::TERM_PREPAID,
            'customer_name' => $service->customer->name,
            'service_number' => $service->service_number,
            'package_name' => $service->package?->name ?? '-',
            'period_start' => $month->copy()->startOfMonth()->toDateString(),
            'period_end' => $month->copy()->endOfMonth()->toDateString(),
            'period_days' => null,
            'billed_days' => null,
            'monthly_price' => $row['amount'],
            'subscription_amount' => $row['remaining'],
            'prorate_snapshot' => [
                'opening' => true,
                'batch' => $batch->code,
                'month' => $row['month'],
                'original_amount' => $row['amount'],
                'paid_before_cutover' => $row['paid'],
                'source_note' => $row['note'],
                'row' => $line,
                'reason' => 'Saldo awal dari pembukuan lama',
            ],
            'installation_fee' => 0,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => $row['remaining'],
            'due_date' => $dueDate,
            'status' => Billing::STATUS_UNPAID,
            'notes' => trim('Saldo awal (migrasi) batch '.$batch->code.'. '.($row['note'] ?? '')),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }

    /**
     * Nomor `MIG…` berikutnya. Nomor urut berbagi deret dengan invoice lain di periode itu (5 digit terakhir),
     * sehingga generate / tagihan susulan di periode yang sama tidak bentrok. Kunci periodenya dulu.
     */
    public static function nextInvoiceNumber(BillingPeriod $period): string
    {
        $sequence = (int) Billing::withTrashed()
            ->where('billing_period_id', $period->id)
            ->pluck('invoice_number')
            ->map(fn ($n) => (int) substr((string) $n, -5))
            ->max();

        return sprintf('%s%02d%02d%05d', self::INVOICE_PREFIX, $period->year % 100, $period->month, $sequence + 1);
    }

    private function nextCode(Carbon $cutover): string
    {
        $prefix = 'OB'.$cutover->format('Ymd').'-';
        $count = OpeningBalanceBatch::where('code', 'like', $prefix.'%')->count();

        return $prefix.str_pad((string) ($count + 1), 2, '0', STR_PAD_LEFT);
    }

    // ── Pembatalan ──────────────────────────────────────────────────────────

    /**
     * Alasan batch tidak bisa dibatalkan (kosong = bisa).
     *
     * @return list<string>
     */
    public function revertBlockers(OpeningBalanceBatch $batch): array
    {
        if (! $batch->isPosted()) {
            return ['Batch ini sudah dibatalkan.'];
        }

        $ids = $batch->billingIds();
        $blockers = [];
        $checks = [
            'payments' => 'pembayaran',
            'online_payments' => 'transaksi pembayaran online',
            'compensation_applications' => 'potongan kompensasi',
            'collection_assignment_billings' => 'penugasan penagihan kolektif',
            'collection_receipts' => 'setoran petugas kolektif',
        ];

        if ($ids !== []) {
            foreach ($checks as $table => $label) {
                $count = DB::table($table)->whereIn('billing_id', $ids)->count();
                if ($count > 0) {
                    $blockers[] = "{$count} {$label} sudah tercatat pada tagihan batch ini.";
                }
            }
        }

        $manual = Billing::whereIn('id', $ids)->get(['id', 'billing_type', 'prorate_snapshot'])->filter->isManual()->count();
        if ($manual > 0) {
            $blockers[] = "{$manual} tagihan batch ini sudah diubah lewat Tagihan Manual.";
        }

        $used = CustomerDeposit::whereIn('id', $batch->depositIds())
            ->where(fn ($q) => $q->where('allocated_amount', '>', 0)->orWhere('refunded_amount', '>', 0))
            ->count();
        if ($used > 0) {
            $blockers[] = "{$used} saldo dari batch ini sudah dipakai / direfund.";
        }

        return $blockers;
    }

    /** @throws DomainException */
    public function revert(OpeningBalanceBatch $batch, string $reason, ?User $user): OpeningBalanceBatch
    {
        return DB::transaction(function () use ($batch, $reason, $user) {
            /** @var OpeningBalanceBatch $locked */
            $locked = OpeningBalanceBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            Billing::withTrashed()->whereIn('id', $locked->billingIds())->lockForUpdate()->get();

            if (($blockers = $this->revertBlockers($locked)) !== []) {
                throw new DomainException('Batch tidak dapat dibatalkan: '.implode(' ', $blockers));
            }

            // Dihapus permanen: indeks unik (periode, layanan) juga berlaku untuk baris
            // soft-deleted, sehingga impor ulang bulan yang sama harus tetap bisa.
            $billings = Billing::withTrashed()->whereIn('id', $locked->billingIds())->get();
            $billingAmount = round((float) $billings->sum('total_amount'), 2);
            $billings->each->forceDelete();
            CustomerDeposit::whereIn('id', $locked->depositIds())->get()->each->delete();

            foreach ((array) ($locked->items['period_ids'] ?? []) as $periodId) {
                $period = BillingPeriod::withTrashed()->find($periodId);
                if ($period && ! Billing::withTrashed()->where('billing_period_id', $period->id)->exists()) {
                    try {
                        DB::transaction(fn () => $period->forceDelete());
                    } catch (QueryException) {
                        // Dipakai data lain (mis. penugasan kolektif): biarkan periode tetap ada.
                    }
                }
            }

            $locked->update([
                'status' => OpeningBalanceBatch::STATUS_REVERTED,
                'reverted_by' => $user?->getKey(),
                'reverted_at' => now(),
                'revert_reason' => mb_substr($reason, 0, 500),
            ]);

            $this->audit->record('opening_balance.reverted', 'billing', $locked,
                ['status' => OpeningBalanceBatch::STATUS_POSTED],
                ['status' => OpeningBalanceBatch::STATUS_REVERTED, 'billing_count' => $billings->count(), 'billing_amount' => $billingAmount, 'deposit_count' => count($locked->depositIds())],
                'Batch saldo awal '.$locked->code.' dibatalkan: '.$reason);

            return $locked->fresh();
        });
    }

    // ── Baca file ───────────────────────────────────────────────────────────

    /** @return array<int, array<string, mixed>> nomor baris Excel => nilai */
    public function read(string $path): array
    {
        $options = new ReaderOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new DomainException('File tidak dapat dibaca. Pastikan formatnya .xlsx (Excel).');
        }

        try {
            $columns = null;
            $rows = [];

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $values = $row->toArray();

                    if ($columns === null) {
                        $columns = $this->mapHeader($values);

                        continue;
                    }

                    $data = [];
                    foreach ($columns as $index => $key) {
                        $value = $values[$index] ?? null;
                        if (is_string($value)) {
                            $value = trim(preg_replace('/\s+/u', ' ', $value));
                            $value = $value === '' ? null : $value;
                        }
                        $data[$key] = $value;
                    }

                    if (array_filter($data, fn ($v) => $v !== null) === []) {
                        continue;
                    }

                    if (count($rows) >= self::MAX_ROWS) {
                        throw new DomainException('Maksimal '.self::MAX_ROWS.' baris per file. Pecah file menjadi beberapa batch.');
                    }

                    $rows[(int) $line] = $data;
                }

                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }

        if ($columns === null) {
            throw new DomainException('File kosong. Gunakan template saldo awal.');
        }

        return $rows;
    }

    private function mapHeader(array $values): array
    {
        $normalize = fn (string $v) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($v));
        $lookup = [];
        foreach (self::COLUMNS as $key => [$label]) {
            $lookup[$normalize($label)] = $key;
            $lookup[$normalize($key)] = $key;
        }

        $columns = [];
        foreach ($values as $index => $value) {
            $key = $lookup[$normalize((string) ($value instanceof DateTimeInterface ? '' : $value))] ?? null;
            if ($key !== null && ! in_array($key, $columns, true)) {
                $columns[$index] = $key;
            }
        }

        $missing = array_diff(['customer_code', 'type'], $columns);
        if ($missing !== []) {
            throw new DomainException('Kolom wajib tidak ditemukan: '
                .implode(', ', array_map(fn ($k) => self::COLUMNS[$k][0], $missing)).'. Gunakan template saldo awal.');
        }

        return $columns;
    }

    // ── Konversi nilai ──────────────────────────────────────────────────────

    /** Rupiah: angka Excel, "150000", "150.000", "Rp 150.000", "150000.50". null = kosong, false = tidak valid. */
    private function money(mixed $value): float|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }
        if (! is_string($value)) {
            return false;
        }

        $v = preg_replace('/^rp\.?\s*/i', '', str_replace(' ', '', $value));
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $v)) {        // 150.000 / 1.500.000,50
            $v = str_replace(['.', ','], ['', '.'], $v);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $v)) {  // 150,000
            $v = str_replace(',', '', $v);
        } else {
            $v = str_replace(',', '.', $v);
        }

        return is_numeric($v) ? round((float) $v, 2) : false;
    }

    /** Bulan: tanggal Excel, "2026-07", "07/2026", "7/2026", "2026/07". */
    private function month(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfMonth()->startOfDay();
        }

        $value = trim((string) $value);
        foreach (['Y-m', 'm/Y', 'n/Y', 'Y/m', 'm-Y', 'Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return Carbon::instance($date)->startOfMonth();
            }
        }

        return null;
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        $value = trim((string) $value);
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return Carbon::instance($date);
            }
        }

        return null;
    }

    private function display(mixed $value): string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : (string) $value;
    }

    private function owner(?User $user): string
    {
        return $user ? 'user:'.$user->getKey() : 'api-key';
    }

    private function cacheKey(string $token): string
    {
        return 'opening-balance:'.$token;
    }
}

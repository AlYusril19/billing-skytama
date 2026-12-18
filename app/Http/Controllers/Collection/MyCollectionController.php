<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Concerns\HandlesReceiptPrinting;
use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\CollectionAssignment;
use App\Models\CollectionReceipt;
use App\Models\CollectionVisit;
use App\Models\Collector;
use App\Services\Collection\CollectionPerformanceService;
use App\Services\Collection\FieldService;
use App\Services\Payment\PaymentService;
use App\Services\PublicCatalog\PublicCatalogService;
use App\Services\Receipts\ReceiptPrintGuard;
use App\Services\Receipts\UnpaidBillingsSummary;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Dashboard petugas kolektif (ramah mobile). Semua query dibatasi
 * collector_user_id = user login: petugas hanya melihat tugasnya sendiri.
 */
class MyCollectionController extends Controller
{
    use HandlesReceiptPrinting;

    use ResolvesPeriod;

    public function __construct(
        private CollectionPerformanceService $performance,
        private FieldService $field,
    ) {}

    public function index(Request $request): View
    {
        $this->ensureCollector($request);
        $user = $request->user();
        $periodIds = CollectionAssignment::where('collector_user_id', $user->id)->distinct()->pluck('billing_period_id');
        $periods = BillingPeriod::whereIn('id', $periodIds)->orderByDesc('start_date')->get();
        $period = $periods->firstWhere('id', $request->integer('periode')) ?? $periods->first();
        $village = (string) $request->query('desa', '');
        $q = trim((string) $request->query('q', ''));

        $tasks = $this->performance->query()
            ->where('collector_user_id', $user->id)->whereNull('ended_at')
            ->when($village !== '', fn ($query) => $query->where('village_key', $village))
            ->when($q !== '', fn ($query) => $query->whereHas('customer', fn ($c) => $c->nameLike($q)->orWhere('customer_code', 'like', "%{$q}%")))
            ->get()
            ->map(fn ($a) => ['a' => $a] + $this->performance->assignmentStats($a))
            ->filter(fn ($r) => $r['outstanding'] > 0)
            ->sortBy([fn ($x, $y) => strnatcasecmp((string) $x['a']->village_name, (string) $y['a']->village_name), fn ($x, $y) => strcmp($x['a']->customer?->name ?? '', $y['a']->customer?->name ?? '')])
            ->values();

        return view('collection.my.index', [
            'period' => $period,
            'periods' => $periods,
            'summary' => $period ? $this->performance->collectorSummary($user->id, $period) : null,
            'tasks' => $tasks,
            'villages' => CollectionAssignment::where('collector_user_id', $user->id)->whereNull('ended_at')->whereNotNull('village_key')
                ->selectRaw('village_key, MAX(village_name) as village_name, COUNT(*) as n')->groupBy('village_key')->orderBy('village_name')->get(),
            'village' => $village,
            'q' => $q,
        ]);
    }

    public function show(Request $request, CollectionAssignment $assignment): View
    {
        $this->ensureCollector($request);
        abort_unless($assignment->collector_user_id === $request->user()->id, 403, 'Pelanggan ini bukan tugas Anda.');

        $assignment->load(['billings' => fn ($q) => $q->withSum('payments', 'amount'), 'receipts', 'visits', 'customer', 'period']);
        $stats = $this->performance->assignmentStats($assignment);
        $pendingByBilling = $assignment->receipts->where('status', CollectionReceipt::STATUS_PENDING)->groupBy('billing_id')->map->sum('amount');

        return view('collection.my.show', [
            'assignment' => $assignment,
            'stats' => $stats,
            'payable' => $assignment->billings->map(fn ($b) => [
                'billing' => $b,
                'available' => max(0, round($b->outstandingAmount() - (float) CollectionReceipt::where('billing_id', $b->id)->where('status', 'pending')->sum('amount'), 2)),
                'mine_pending' => (float) ($pendingByBilling[$b->id] ?? 0),
            ])->filter(fn ($row) => $row['billing']->status === 'unpaid'),
        ]);
    }

    /**
     * Laporan penagihan satu langkah: bayar (lunas / sebagian) atau tidak bayar.
     * Bayar → setoran pending + kwitansi; billing baru berubah setelah disahkan admin.
     */
    public function report(Request $request, CollectionAssignment $assignment): RedirectResponse
    {
        $this->ensureCollector($request);
        $data = $request->validate(self::reportRules(), self::reportMessages());

        $needs = $data['outcome'] === 'paid' ? 'collection.receive-payment' : 'collection.visit';
        abort_unless($request->user()->can($needs), 403, 'Anda tidak memiliki izin untuk mencatat hasil ini.');

        try {
            $visit = $this->field->report($assignment, $request->user(), $data, $request->file('proof'));
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($visit->receipt_number) {
            return redirect()->route('collection.kwitansi', ['visit' => $visit, 'cetak' => 1])
                ->with('success', $visit->status === 'collected' ? 'Lunas — setoran dicatat, menunggu pengesahan kantor.' : 'Bayar sebagian — setoran dicatat, menunggu pengesahan kantor.');
        }

        return redirect()->route('collection.my.index')->with('success', 'Hasil kunjungan '.$assignment->customer?->name.' disimpan: '.$visit->statusLabel().'.');
    }

    /**
     * Tugas Saya hanya untuk petugas kolektif aktif. Admin / superadmin tidak otomatis
     * menjadi PIC walau punya permission collection.tasks (mis. lewat Gate superadmin).
     */
    private function ensureCollector(Request $request): void
    {
        abort_unless(Collector::where('user_id', $request->user()->id)->where('is_active', true)->exists(), 403,
            'Halaman ini khusus petugas kolektif aktif.');
    }

    /** Aturan validasi laporan cepat (web & API). */
    public static function reportRules(): array
    {
        return [
            'outcome' => ['required', Rule::in(['paid', 'not_paid'])],
            'amount' => ['required_if:outcome,paid', 'nullable', 'numeric', 'min:1'],
            'received_at' => ['required_if:outcome,paid', 'nullable', 'date', 'before_or_equal:today'],
            'payment_method' => ['required_if:outcome,paid', 'nullable', Rule::in(array_keys(CollectionReceipt::METHODS))],
            'status' => ['required_if:outcome,not_paid', 'nullable', Rule::in(array_keys(CollectionVisit::NOT_PAID_STATUSES))],
            'reason' => ['nullable', 'string', 'max:500', 'required_if:status,unable,extension,admin_followup'],
            'promised_date' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ] + array_diff_key(PaymentService::bankRules(destinationRequired: false), ['transfer_date' => 1]);
    }

    public static function reportMessages(): array
    {
        return [
            'outcome.required' => 'Pilih apakah pelanggan membayar atau tidak.',
            'amount.required_if' => 'Nominal yang diterima wajib diisi.',
            'status.required_if' => 'Pilih alasan pelanggan tidak membayar.',
            'reason.required_if' => 'Alasan wajib diisi untuk pilihan ini.',
            'proof.image' => 'Bukti harus berupa foto.',
            'proof.max' => 'Ukuran foto bukti maksimal 4 MB.',
            'proof.uploaded' => 'Foto bukti gagal terkirim (terlalu besar atau tidak bisa dibaca HP). Simpan foto ke galeri, pilih lagi, lalu kirim.',
            'proof.mimes' => 'Bukti harus berupa foto (JPG, PNG, WEBP).',
        ] + PaymentService::bankMessages();
    }

    /** Kwitansi untuk dicetak / diperlihatkan ke pelanggan (diterima oleh petugas). */
    public function kwitansi(Request $request, CollectionVisit $visit)
    {
        $user = $request->user();
        abort_unless(app(ReceiptPrintGuard::class)->canView($visit, $user), 403);
        abort_if($visit->receipt_number === null, 404);

        $visit->load('receipts.billing', 'collector:id,name', 'assignment.customer', 'assignment.period');

        // Cetak asli bebas; cetak ulang maks. 3x di hari transaksi, selebihnya persetujuan admin.
        $backUrl = $visit->collector_user_id === $user->id ? route('collection.my.history') : route('collection.receipts.index');
        $state = $this->receiptPrintState($request, $visit, $backUrl);
        if ($state['blocked']) {
            return $state['blocked'];
        }

        return view('collection.my.kwitansi', [
            'visit' => $visit,
            'company' => app(PublicCatalogService::class)->company(),
            'reprint' => $state['reprint'],
            'printMode' => $state['print'],
            'remaining' => $state['remaining'],
            'backUrl' => $backUrl,
            'unpaid' => app(UnpaidBillingsSummary::class)->forCustomer($visit->assignment?->customer_id),
        ]);
    }

    public function history(Request $request): View
    {
        $this->ensureCollector($request);
        $user = $request->user();

        return view('collection.my.history', [
            'achievements' => $this->performance->history($user->id),
            'visits' => CollectionVisit::with('assignment.customer:id,name,customer_code')->where('collector_user_id', $user->id)->latest('visited_at')->limit(50)->get(),
            'receipts' => CollectionReceipt::with('billing:id,invoice_number,customer_name')->where('collector_user_id', $user->id)->latest('id')->limit(50)->get(),
            'kwitansi' => CollectionVisit::with('assignment.customer:id,name,customer_code', 'receipts:id,visit_id,amount,status')
                ->where('collector_user_id', $user->id)->whereNotNull('receipt_number')
                ->latest('id')->limit(50)->get(),
        ]);
    }
}

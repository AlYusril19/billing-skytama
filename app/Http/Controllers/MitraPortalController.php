<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\Comment;
use App\Models\CompanyBankAccount;
use App\Models\CustomerService;
use App\Models\MitraPaymentConfirmation;
use App\Services\CustomerService\DedicatedPricing;
use App\Services\Mitra\MitraPaymentConfirmationService;
use App\Services\Mitra\MitraService;
use App\Support\Banks;
use DomainException;
use Illuminate\Http\Request;

/**
 * Portal mitra untuk akun Gudang ber-role "mitra" (hanya data mitranya sendiri):
 * dashboard (tagihan belum dibayar, cashback, koneksi), tagihan + konfirmasi pembayaran
 * manual (bukti transfer, bank asal & tujuan), diskusi per tagihan, cashback, panduan.
 * Akun mitra tidak punya role Billing; middleware billing.access mengarahkannya ke sini.
 */
class MitraPortalController extends Controller
{
    public function __construct(private MitraService $mitras, private MitraPaymentConfirmationService $confirmations) {}

    /** Dashboard. */
    public function index(Request $request)
    {
        $service = $this->service($request);
        if (! $service) {
            return view('mitra-portal.unlinked', ['user' => $request->user()]);
        }

        $unpaid = Billing::query()->where('customer_service_id', $service->id)->where('status', Billing::STATUS_UNPAID)
            ->withSum('payments', 'amount')->with('billingPeriod')->orderBy('due_date')->orderBy('id')->get();
        $pendingIds = MitraPaymentConfirmation::query()->where('customer_service_id', $service->id)
            ->where('status', MitraPaymentConfirmation::STATUS_PENDING)->pluck('billing_id')->all();
        $lastPaid = Billing::query()->where('customer_service_id', $service->id)->where('status', Billing::STATUS_PAID)
            ->latest('paid_at')->first();
        $shares = $service->revenueShares()->latest('id')->limit(5)->get();

        return view('mitra-portal.index', [
            'service' => $service,
            'unpaid' => $unpaid,
            'pendingIds' => $pendingIds,
            'lastPaid' => $lastPaid,
            'shares' => $shares,
            'sharePending' => (float) $service->revenueShares()->where('status', 'pending')->sum('amount'),
            'sharePaidYear' => (float) $service->revenueShares()->where('status', 'paid')->whereYear('paid_at', now()->year)->sum('amount'),
            'confirmations' => MitraPaymentConfirmation::query()->where('customer_service_id', $service->id)
                ->with('billing')->latest('id')->limit(5)->get(),
            'comments' => $this->recentComments($service, 5),
            'accounts' => CompanyBankAccount::query()->active()->ordered()->get(),
        ]);
    }

    public function billings(Request $request)
    {
        $service = $this->linked($request);

        return view('mitra-portal.billings', [
            'service' => $service,
            'components' => app(DedicatedPricing::class)->normalize($service->price_components === null ? null : (array) $service->price_components),
            'invoices' => $this->mitras->invoices($service),
            'pendingIds' => MitraPaymentConfirmation::query()->where('customer_service_id', $service->id)
                ->where('status', MitraPaymentConfirmation::STATUS_PENDING)->pluck('billing_id')->all(),
            'commentCounts' => Comment::query()->where('commentable_type', (new Billing)->getMorphClass())
                ->whereIn('commentable_id', Billing::where('customer_service_id', $service->id)->select('id'))
                ->selectRaw('commentable_id, COUNT(*) as total')->groupBy('commentable_id')->pluck('total', 'commentable_id'),
        ]);
    }

    /** Detail invoice: rincian, pembayaran (bank asal & tujuan), konfirmasi bayar, diskusi. */
    public function billing(Request $request, Billing $billing)
    {
        $service = $this->own($request, $billing);
        $billing->load(['billingPeriod', 'payments.destinationAccount'])->loadSum('payments', 'amount');
        $confirmations = $this->confirmations->forBilling($billing);

        return view('mitra-portal.billing', [
            'service' => $service,
            'billing' => $billing,
            'confirmations' => $confirmations,
            'hasPending' => $confirmations->contains(fn ($c) => $c->isPending()),
            'accounts' => CompanyBankAccount::query()->active()->ordered()->get(),
            'banks' => Banks::options(),
        ]);
    }

    public function storeConfirmation(Request $request, Billing $billing)
    {
        $service = $this->own($request, $billing);
        $data = $request->validate(MitraPaymentConfirmationService::rules(), MitraPaymentConfirmationService::messages());

        try {
            $this->confirmations->submit($request->user(), $service, $billing, $data, $request->file('proof'));
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('mitra-portal.billings.show', $billing)
            ->with('success', 'Konfirmasi pembayaran terkirim. SKYTAMA akan mengecek mutasi dan memberi tahu Anda.');
    }

    public function cancelConfirmation(Request $request, MitraPaymentConfirmation $confirmation)
    {
        $service = $this->linked($request);

        try {
            $this->confirmations->cancel($request->user(), $service, $confirmation);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Konfirmasi pembayaran dibatalkan. Anda bisa mengirim ulang.');
    }

    public function proof(Request $request, MitraPaymentConfirmation $confirmation)
    {
        $service = $this->linked($request);
        abort_unless($confirmation->customer_service_id === $service->id, 404);

        return $this->confirmations->proofResponse($confirmation);
    }

    /** Diskusi semua invoice: komentar terbaru per invoice. */
    public function discussions(Request $request)
    {
        $service = $this->linked($request);

        return view('mitra-portal.discussions', [
            'service' => $service,
            'comments' => $this->recentComments($service, 30),
            'invoices' => Billing::query()->where('customer_service_id', $service->id)
                ->where('status', '!=', Billing::STATUS_CANCELLED)->latest('period_start')->limit(24)->get(),
        ]);
    }

    public function shares(Request $request)
    {
        $service = $this->linked($request);

        return view('mitra-portal.shares', [
            'service' => $service,
            'shares' => $service->revenueShares()->latest('id')->paginate(20),
        ]);
    }

    /** Panduan portal mitra (isi ringkasnya juga ada di docs/user-guide/13-portal-mitra.md). */
    public function guide(Request $request)
    {
        return view('mitra-portal.guide', [
            'service' => self::serviceFor($request->user()),
            'accounts' => CompanyBankAccount::query()->active()->ordered()->get(),
        ]);
    }

    /** Invoice mitra siap cetak (hanya invoice milik mitra ini). */
    public function invoice(Request $request, Billing $billing)
    {
        $this->own($request, $billing);

        return app(BillingController::class)->invoice($billing);
    }

    /** Layanan mitra yang ditautkan ke akun login; 403 untuk akun yang bukan mitra. */
    public static function serviceFor(?\App\Models\User $user): ?CustomerService
    {
        abort_unless($user?->isMitraAccount(), 403, 'Halaman ini khusus akun mitra.');

        return $user->mitraProfile?->services()->mitra()->with(['customer', 'connection'])->first();
    }

    private function service(Request $request): ?CustomerService
    {
        return self::serviceFor($request->user());
    }

    /** Layanan mitra; belum ditautkan → kembali ke halaman utama (pesan hubungi admin). */
    private function linked(Request $request): CustomerService
    {
        $service = $this->service($request);
        if (! $service) {
            abort(redirect()->route('mitra-portal.index'));
        }

        return $service;
    }

    private function own(Request $request, Billing $billing): CustomerService
    {
        $service = $this->service($request);
        abort_unless($service && $billing->customer_service_id === $service->id, 404);

        return $service;
    }

    private function recentComments(CustomerService $service, int $limit)
    {
        return Comment::query()->where('commentable_type', (new Billing)->getMorphClass())
            ->whereIn('commentable_id', Billing::where('customer_service_id', $service->id)->select('id'))
            ->with(['user:id,name,photo', 'commentable'])
            ->latest('id')->limit($limit)->get();
    }
}

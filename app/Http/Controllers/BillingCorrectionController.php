<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\OnlinePayment;
use App\Services\Billing\BillingCorrectionService;
use App\Services\Billing\BillingTakedownRequestService;
use App\Services\Notification\NotificationSettings;
use App\Services\ServicePackage\ServicePackageService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Take down & koreksi tagihan pelanggan biasa. Lihat App\Services\Billing\BillingCorrectionService. */
class BillingCorrectionController extends Controller
{
    public function __construct(private BillingCorrectionService $corrections, private BillingTakedownRequestService $takedowns) {}

    public function create(Billing $billing, ServicePackageService $packages): View
    {
        $billing->load(['customer', 'customerService.package.catalog', 'billingPeriod']);
        $service = $billing->customerService;
        $options = $packages->getActive();
        $requestOnly = ! BillingTakedownRequestService::canApprove(request()->user());
        if ($service?->package && ! $options->contains('id', $service->service_package_id)) {
            $options->push($service->package);
        }

        return view('billings.correction', [
            'billing' => $billing,
            'service' => $service,
            'packages' => $options,
            'block' => $this->corrections->blockReason($billing)
                ?? ($requestOnly && $billing->status === Billing::STATUS_CANCELLED ? 'Tagihan ini sudah dibatalkan. Hubungi admin bila perlu diterbitkan ulang.' : null),
            // Tanpa hak take down langsung: form yang sama menjadi pengajuan ke admin.
            'requestOnly' => $requestOnly,
            'pending' => $this->takedowns->pendingFor($billing),
            'correctionBlock' => $this->corrections->correctionBlockReason($billing),
            'canShift' => $this->corrections->canShiftCycle($billing),
            'hasPendingOnline' => OnlinePayment::query()->where('billing_id', $billing->id)->get()->contains(fn ($o) => $o->isUsable()),
            'whatsappEnabled' => app(NotificationSettings::class)->whatsappEnabled(),
        ]);
    }

    public function preview(Request $request, Billing $billing): JsonResponse
    {
        $data = $request->validate(BillingCorrectionService::rules(preview: true), BillingCorrectionService::messages());

        try {
            return response()->json(['data' => $this->corrections->preview($billing, $data)]);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }
    }

    public function store(Request $request, Billing $billing): RedirectResponse
    {
        $data = $request->validate(BillingCorrectionService::rules(), BillingCorrectionService::messages());

        try {
            if (! BillingTakedownRequestService::canApprove($request->user())) {
                $this->takedowns->request($billing, $data, $request->user());

                return redirect()->route('billings.show', $billing)
                    ->with('success', "Take down {$billing->invoice_number} diajukan dan menunggu persetujuan admin. Tagihan belum berubah.");
            }
            $result = $this->corrections->execute($billing, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($data['action'] === BillingCorrectionService::ACTION_CANCEL) {
            $message = "Tagihan {$billing->invoice_number} dibatalkan.";
        } else {
            $message = 'Layanan dibetulkan. '.$result->map(fn (Billing $b) => $b->invoice_number.' '
                .($b->status === Billing::STATUS_CANCELLED ? 'dibatalkan' : 'menjadi Rp '.number_format((float) $b->total_amount, 0, ',', '.')))->implode(', ').'.';
            if ($billing->customerService?->isNetworkMapped()) {
                $message .= ' Bila paketnya berubah, sesuaikan juga profile PPPoE di router.';
            }
        }

        return redirect()->route('billings.show', $billing)->with('success', $message);
    }
}

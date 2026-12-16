<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateConfigurationRequest;
use App\Services\Configuration\ConfigurationService;
use App\Services\Customer\CustomerCodeGenerator;
use App\Services\Notification\NotificationSettings;

class ConfigurationController extends Controller
{
    public function __construct(
        protected ConfigurationService $configurationService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('configurations.index', [
            'companyConfigurations' => $this->configurationService->getByGroup('company'),
            'billingConfigurations' => $this->configurationService->getByGroup('billing'),
            'serviceConfigurations' => $this->configurationService->getByGroup('service'),
            'customerConfigurations' => $this->configurationService->getByGroup('customer')
                ->sortBy(fn ($c) => array_search($c->key, array_keys(CustomerCodeGenerator::DEFAULTS)))
                ->values(),
            'customerCodePreview' => app(CustomerCodeGenerator::class)->preview(),
            'customerCodeLast' => app(CustomerCodeGenerator::class)->lastNumbers(),
            'generalConfigurations' => $this->configurationService->getByGroup('general'),
            'notificationConfigurations' => $this->configurationService->getByGroup('notification')
                ->sortBy(fn ($c) => array_search($c->key, array_column(NotificationSettings::defaults(), 'key')))
                ->values(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateConfigurationRequest $request)
    {
        $configurations = $request->validated()['configurations'];

        // Target penagihan punya menu & permission sendiri.
        unset($configurations['collection_target_1'], $configurations['collection_target_2']);

        // Prorata mengubah nominal tagihan: butuh permission khusus.
        if (array_key_exists('prorate_enabled', $configurations)
            && (string) $configurations['prorate_enabled'] !== (string) $this->configurationService->get('prorate_enabled', '0')
            && ! $request->user()->can('billing.prorate')) {
            abort(403, 'Anda tidak berhak mengubah konfigurasi prorata.');
        }

        if ($request->hasFile('configurations.company_logo')) {

            $path = $request
                ->file('configurations.company_logo')
                ->store('configurations', 'public');

            $configurations['company_logo'] = $path;
        }

        $oldDueAfterDays = (int) $this->configurationService->get('due_after_days', 0);

        $this->configurationService->updateMultiple(
            $configurations
        );

        // Jatuh tempo diubah: tagihan yang belum lunas ikut digeser (nominal tidak berubah).
        $message = 'Konfigurasi berhasil diperbarui.';
        if (array_key_exists('due_after_days', $configurations)
            && (int) $configurations['due_after_days'] !== $oldDueAfterDays) {
            $shifted = app(\App\Services\Billing\BillingService::class)
                ->shiftUnpaidDueDates($oldDueAfterDays, (int) $configurations['due_after_days']);
            $message .= " Jatuh tempo {$shifted} tagihan belum lunas ikut disesuaikan.";
        }

        return redirect()
            ->route('configurations.index')
            ->with(
                'success',
                $message
            );
    }
}

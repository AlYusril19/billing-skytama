<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\Configuration\ConfigurationService;
use App\Models\Configuration;
use App\Http\Requests\UpdateConfigurationRequest;

class ConfigurationController extends Controller
{
    public function __construct(
        protected ConfigurationService $configurationService
    ) {
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('configurations.index', [
            'companyConfigurations' => $this->configurationService->getByGroup('company'),
            'billingConfigurations' => $this->configurationService->getByGroup('billing'),
            'serviceConfigurations' => $this->configurationService->getByGroup('service'),
            'generalConfigurations' => $this->configurationService->getByGroup('general'),
            'notificationConfigurations' => $this->configurationService->getByGroup('notification')
                ->sortBy(fn ($c) => array_search($c->key, array_column(\App\Services\Notification\NotificationSettings::defaults(), 'key')))
                ->values(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateConfigurationRequest $request)
    {
        $configurations = $request->validated()['configurations'];

        if ($request->hasFile('configurations.company_logo')) {

            $path = $request
                ->file('configurations.company_logo')
                ->store('configurations', 'public');

            $configurations['company_logo'] = $path;
        }

        $this->configurationService->updateMultiple(
            $configurations
        );

        return redirect()
            ->route('configurations.index')
            ->with(
                'success',
                'Konfigurasi berhasil diperbarui.'
            );
    }
    
}

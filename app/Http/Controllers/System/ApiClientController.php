<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Services\Integration\ApiClientService;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sistem → Klien API (khusus superadmin): API key per project yang mengambil data
 * Billing (web teknisi, web finance, ...). Key ditampilkan sekali saat dibuat / diganti.
 */
class ApiClientController extends Controller
{
    public function __construct(private ApiClientService $clients) {}

    public function index(Request $request): View
    {
        $this->authorizeSuperadmin($request);

        return view('system.api-clients.index', [
            'clients' => ApiClient::query()->with('creator:id,name')->orderBy('code')->get(),
            'envKeyActive' => filled(config('services.billing_api.key')),
            'envPermissions' => Permissions::apiKeyPermissions(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeSuperadmin($request);

        return view('system.api-clients.form', [
            'client' => new ApiClient(['is_active' => true, 'permissions' => ApiClientService::defaultPermissions()]),
            'groups' => Permissions::GROUPS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $result = $this->clients->create($this->input($request), $request->user());

        return redirect()->route('system.api-clients.edit', $result['client'])
            ->with('api_client_key', $result['key'])
            ->with('success', 'Klien API '.$result['client']->label().' dibuat. Salin API key sekarang — tidak akan ditampilkan lagi.');
    }

    public function edit(Request $request, ApiClient $apiClient): View
    {
        $this->authorizeSuperadmin($request);

        return view('system.api-clients.form', [
            'client' => $apiClient,
            'groups' => Permissions::GROUPS,
        ]);
    }

    public function update(Request $request, ApiClient $apiClient): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $this->clients->update($apiClient, $this->input($request) + ['permissions' => []], $request->user());

        return redirect()->route('system.api-clients.index')->with('success', 'Klien API '.$apiClient->label().' disimpan.');
    }

    public function regenerate(Request $request, ApiClient $apiClient): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $key = $this->clients->regenerate($apiClient, $request->user());

        return redirect()->route('system.api-clients.edit', $apiClient)
            ->with('api_client_key', $key)
            ->with('success', 'API key baru dibuat; key lama langsung tidak berlaku. Salin sekarang — tidak akan ditampilkan lagi.');
    }

    public function toggle(Request $request, ApiClient $apiClient): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $this->clients->setActive($apiClient, ! $apiClient->is_active, $request->user());

        return back()->with('success', 'Klien API '.$apiClient->label().($apiClient->is_active ? ' diaktifkan.' : ' dinonaktifkan.'));
    }

    public function destroy(Request $request, ApiClient $apiClient): RedirectResponse
    {
        $this->authorizeSuperadmin($request);

        $this->clients->delete($apiClient, $request->user());

        return redirect()->route('system.api-clients.index')->with('success', 'Klien API '.$apiClient->label().' dihapus; API key-nya tidak berlaku lagi.');
    }

    private function input(Request $request): array
    {
        $data = $request->only(['code', 'name', 'description', 'permissions', 'allowed_ips']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Klien API khusus superadmin.');
    }
}

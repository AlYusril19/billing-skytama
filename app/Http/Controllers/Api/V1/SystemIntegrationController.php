<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Services\Integration\ApiClientService;
use App\Services\Integration\IntegrationSettingsService;
use App\Support\Integrations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API pengaturan koneksi keluar & klien API per project. Khusus user superadmin
 * (Bearer token Gudang); API key project / .env selalu ditolak.
 */
class SystemIntegrationController extends Controller
{
    public function __construct(
        private IntegrationSettingsService $settings,
        private ApiClientService $clients,
    ) {}

    // ── Koneksi API keluar ──────────────────────────────────────────────

    public function integrations(Request $request): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        return response()->json(['data' => array_values($this->settings->overview())]);
    }

    public function updateIntegration(Request $request, string $service): JsonResponse
    {
        $this->authorizeSuperadmin($request);
        abort_unless(Integrations::exists($service), 404);

        $result = $this->settings->save($service, $request->only([...array_keys(Integrations::fields($service)), 'clear']), $request->user(), 'api');

        return response()->json([
            'message' => $result['changed'] === [] ? 'Tidak ada perubahan.' : 'Koneksi disimpan.',
            'changed' => $result['changed'],
            'test' => $result['test'],
            'data' => $this->settings->overview()[$service],
        ]);
    }

    public function testIntegration(Request $request, string $service): JsonResponse
    {
        $this->authorizeSuperadmin($request);
        abort_unless(Integrations::exists($service), 404);

        return response()->json(['data' => $this->settings->test($service, $request->only(array_keys(Integrations::fields($service))))]);
    }

    public function resetIntegration(Request $request, string $service): JsonResponse
    {
        $this->authorizeSuperadmin($request);
        abort_unless(Integrations::exists($service), 404);

        $count = $this->settings->reset($service, $request->user(), via: 'api');

        return response()->json(['message' => "Kembali ke .env ({$count} pengaturan web dihapus).", 'data' => $this->settings->overview()[$service]]);
    }

    // ── Klien API per project ───────────────────────────────────────────

    public function clients(Request $request): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        return response()->json(['data' => ApiClient::orderBy('code')->get()->map(fn ($client) => $this->present($client))]);
    }

    public function showClient(Request $request, ApiClient $apiClient): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        return response()->json(['data' => $this->present($apiClient)]);
    }

    public function storeClient(Request $request): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        $result = $this->clients->create($request->only(['code', 'name', 'description', 'permissions', 'allowed_ips', 'is_active']), $request->user());

        return response()->json([
            'message' => 'Klien API dibuat. Simpan api_key sekarang — tidak akan ditampilkan lagi.',
            'api_key' => $result['key'],
            'data' => $this->present($result['client']),
        ], 201);
    }

    public function updateClient(Request $request, ApiClient $apiClient): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        $client = $this->clients->update($apiClient, $request->only(['code', 'name', 'description', 'permissions', 'allowed_ips', 'is_active']), $request->user());

        return response()->json(['message' => 'Klien API disimpan.', 'data' => $this->present($client)]);
    }

    public function regenerateClient(Request $request, ApiClient $apiClient): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        $key = $this->clients->regenerate($apiClient, $request->user());

        return response()->json([
            'message' => 'API key baru dibuat; key lama tidak berlaku. Simpan api_key sekarang.',
            'api_key' => $key,
            'data' => $this->present($apiClient->fresh()),
        ]);
    }

    public function destroyClient(Request $request, ApiClient $apiClient): JsonResponse
    {
        $this->authorizeSuperadmin($request);

        $this->clients->delete($apiClient, $request->user());

        return response()->json(['message' => 'Klien API dihapus.']);
    }

    private function present(ApiClient $client): array
    {
        return [
            'id' => $client->id,
            'code' => $client->code,
            'name' => $client->name,
            'description' => $client->description,
            'key_prefix' => $client->key_prefix,
            'permissions' => $client->permissionList(),
            'allowed_ips' => $client->ipList(),
            'is_active' => (bool) $client->is_active,
            'last_used_at' => $client->last_used_at?->toIso8601String(),
            'last_used_ip' => $client->last_used_ip,
            'key_rotated_at' => $client->key_rotated_at?->toIso8601String(),
            'created_at' => $client->created_at?->toIso8601String(),
        ];
    }

    private function authorizeSuperadmin(Request $request): void
    {
        abort_if($request->attributes->get('api_key_principal'), 403, 'Tidak tersedia untuk API key.');
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Khusus superadmin.');
    }
}

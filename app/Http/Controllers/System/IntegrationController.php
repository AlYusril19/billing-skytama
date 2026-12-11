<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Services\Integration\IntegrationSettingsService;
use App\Support\Integrations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sistem → Koneksi API (khusus superadmin): URL, kredensial, timeout & status
 * koneksi ke WhatsApp, Telegram, Duitku. Nilai web menimpa .env. Gudang tetap di .env.
 */
class IntegrationController extends Controller
{
    public function __construct(private IntegrationSettingsService $settings) {}

    public function index(Request $request): View
    {
        $this->authorizeSuperadmin($request);

        return view('system.integrations', [
            'connections' => $this->settings->overview(),
            'tests' => (array) session('integration_test', []),
        ]);
    }

    public function update(Request $request, string $service): RedirectResponse
    {
        $this->authorizeSuperadmin($request);
        abort_unless(Integrations::exists($service), 404);

        try {
            $result = $this->settings->save($service, $this->input($request, $service), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors(), $service)
                ->with('open_integration', $service);
        }

        $message = $result['changed'] === []
            ? 'Tidak ada perubahan pada '.Integrations::label($service).'.'
            : 'Koneksi '.Integrations::label($service).' disimpan ('.count($result['changed']).' field).';

        return redirect()->route('system.integrations.index')
            ->with('success', $message)
            ->with('integration_test', $result['test'] ? [$service => $result['test']] : [])
            ->with('open_integration', $service);
    }

    /** Tes koneksi memakai isian form (belum disimpan) + nilai efektif. */
    public function test(Request $request, string $service): RedirectResponse
    {
        $this->authorizeSuperadmin($request);
        abort_unless(Integrations::exists($service), 404);

        $result = $this->settings->test($service, $this->input($request, $service));

        return back()->withInput()
            ->with('integration_test', [$service => $result])
            ->with('open_integration', $service);
    }

    public function reset(Request $request, string $service): RedirectResponse
    {
        $this->authorizeSuperadmin($request);
        abort_unless(Integrations::exists($service), 404);

        $count = $this->settings->reset($service, $request->user());

        return redirect()->route('system.integrations.index')
            ->with('success', $count
                ? Integrations::label($service).' kembali memakai .env ('.$count.' pengaturan web dihapus).'
                : Integrations::label($service).' sudah memakai .env.');
    }

    /** Hanya field koneksi ini (+ clear[] untuk rahasia) yang diteruskan. */
    private function input(Request $request, string $service): array
    {
        $keys = array_keys(Integrations::fields($service));

        return $request->only([...$keys, 'clear']);
    }

    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Pengaturan koneksi API khusus superadmin.');
    }
}

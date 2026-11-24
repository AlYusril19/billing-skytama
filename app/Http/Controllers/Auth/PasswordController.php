<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\Auth\ApiAuthService;
use App\Services\Auth\GudangRequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Ganti password user. Password disimpan di Gudang, bukan di billing.
 */
class PasswordController extends Controller
{
    public function __construct(
        private ApiAuthService $authService
    ) {}

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        try {
            $newToken = $this->authService->changePassword(
                $request->user(),
                $request->validated('current_password'),
                $request->validated('password'),
                $request->session()->get('api_token'),
            );
        } catch (ValidationException $e) {
            throw $e->errorBag('updatePassword');
        } catch (GudangRequestException $e) {
            if ($e->newToken) {
                $request->session()->put('api_token', $e->newToken);
            }

            return back()->withErrors(
                ['password' => 'Gudang sedang tidak dapat dihubungi. Password belum diganti, coba lagi nanti.'],
                'updatePassword'
            );
        }

        $request->session()->put('api_token', $newToken);
        app(\App\Services\Audit\AuditLogger::class)
            ->record('auth.password_changed', 'auth', $request->user(), meta: ['channel' => 'web']);

        return back()->with('status', 'password-updated');
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentGateway\OnlinePaymentService;
use Illuminate\Http\Request;

/**
 * POST /api/payments/duitku/callback — notifikasi pembayaran dari Duitku
 * (x-www-form-urlencoded). Tanpa login; keaslian dijamin signature HMAC-SHA256
 * (dan opsional daftar IP Duitku). Duitku mengirim ulang bila bukan HTTP 200.
 */
class DuitkuCallbackController extends Controller
{
    public function __invoke(Request $request, OnlinePaymentService $online)
    {
        $request->attributes->set('audit_system', true);

        [$status, $message] = $online->handleCallback($request->all(), $request->ip());

        return response()->json(['message' => $message], $status);
    }
}

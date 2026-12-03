<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Collector;
use App\Models\User;
use App\Services\PublicCatalog\PublicCatalogService;
use App\Services\Receipts\ReceiptPrintGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * APK Skytama (mobile/kolektif): penentu mode setelah login & izin cetak kwitansi.
 *
 * Mode:
 *  - collector : petugas kolektif aktif (offline-first, setoran menunggu pengesahan).
 *  - cashier   : punya izin `cashier.operate` (kasir, admin, superadmin, operator, …) — wajib online,
 *                pembayaran langsung sah lewat CashierService (sama dengan loket web).
 *  - null      : tidak punya akses aplikasi.
 * Petugas kolektif aktif selalu masuk mode kolektif walau juga punya izin kasir.
 */
class MobileController extends Controller
{
    public function __construct(private ReceiptPrintGuard $guard) {}

    public function profile(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $mode = match (true) {
            Collector::where('user_id', $user->id)->where('is_active', true)->exists() => 'collector',
            $user->can('cashier.operate') => 'cashier',
            default => null,
        };

        return response()->json(['data' => [
            'user' => ['id' => $user->id, 'name' => $user->name],
            'mode' => $mode,
            'message' => $mode ? null : 'Akun ini tidak punya akses aplikasi (bukan petugas kolektif aktif atau kasir). Hubungi admin.',
            'permissions' => [
                'cashier_report' => $user->can('cashier.report'),
                'receipts_reprint' => $user->can('receipts.reprint'),
            ],
            'company' => array_intersect_key(app(PublicCatalogService::class)->company(), array_flip(['name', 'address', 'phone', 'whatsapp'])),
            'server_time' => now()->toIso8601String(),
        ]]);
    }

    /**
     * Minta izin mencetak kwitansi (kasir / kolektif) — aturan yang sama dengan web:
     * cetak pertama bebas; cetak ulang maks. 3x di hari transaksi, selebihnya persetujuan admin.
     * local_prints: jumlah cetak yang sudah dilakukan HP secara offline (kolektif) sebelum tersinkron.
     */
    public function printReceipt(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['kasir', 'kolektif'])],
            'id' => ['required', 'integer'],
            'local_prints' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $user = $this->user($request);
        $printable = $this->guard->find($data['type'], (int) $data['id']);
        abort_unless($this->guard->canView($printable, $user), 403, 'Kwitansi ini bukan milik Anda.');

        if (($data['local_prints'] ?? 0) > 0) {
            $this->guard->recordOfflineOriginal($printable, $user);
        }
        $result = $this->guard->attempt($printable, $user);

        return response()->json(['data' => [
            'allowed' => $result['allowed'],
            'kind' => $result['kind'],
            'reprint_no' => $result['reprint_no'],
            'reason' => $result['reason'],
            'message' => $result['allowed'] ? null : ($result['reason'] === 'limit'
                ? 'Batas cetak ulang hari ini sudah habis. Minta persetujuan admin.'
                : 'Cetak ulang di luar hari transaksi perlu persetujuan admin.'),
            'remaining' => $result['remaining'] >= PHP_INT_MAX ? null : $result['remaining'],
            'request' => $result['request'] ? $result['request']->only('id', 'status', 'reason', 'decision_note') : null,
            'receipt_number' => $this->guard->number($printable),
        ]]);
    }

    public function reprintRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['kasir', 'kolektif'])],
            'id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'reason.required' => 'Tuliskan alasan cetak ulang (mis. printer macet).',
            'reason.min' => 'Alasan terlalu singkat.',
        ]);
        $user = $this->user($request);
        $printable = $this->guard->find($data['type'], (int) $data['id']);
        abort_unless($this->guard->canView($printable, $user), 403, 'Kwitansi ini bukan milik Anda.');

        $req = $this->guard->request($printable, $user, $data['reason']);

        return response()->json(['message' => 'Permintaan cetak ulang dikirim ke admin.', 'data' => $req->only('id', 'status', 'reason')], 201);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_if($user === null, 403, 'Endpoint ini membutuhkan login user, bukan API key.');

        return $user;
    }
}

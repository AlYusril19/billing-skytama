<?php

namespace App\Http\Controllers\Concerns;

use App\Services\Receipts\ReceiptPrintGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman kwitansi punya dua mode:
 * - lihat saja (tanpa parameter): kertas tidak bisa dicetak, tombol Cetak mengarah ke cetak ulang;
 * - mode cetak (?cetak=1 / ?ulang=1): melewati ReceiptPrintGuard (cetak pertama bebas,
 *   cetak ulang dibatasi), lalu dialog cetak terbuka satu kali.
 */
trait HandlesReceiptPrinting
{
    /**
     * @return array{blocked: ?View, print: bool, reprint: ?array, remaining: int}
     */
    protected function receiptPrintState(Request $request, Model $printable, string $backUrl): array
    {
        $guard = app(ReceiptPrintGuard::class);
        $user = $request->user();

        if (! $request->boolean('cetak') && ! $request->boolean('ulang')) {
            return ['blocked' => null, 'print' => false, 'reprint' => null, 'remaining' => $guard->status($printable, $user)['remaining']];
        }

        $result = $guard->attempt($printable, $user);
        if (! $result['allowed']) {
            return ['blocked' => view('receipts.reprint-blocked', [
                'number' => $guard->number($printable),
                'issuedAt' => $guard->issuedAt($printable),
                'reason' => $result['reason'],
                'request' => $result['request'],
                'type' => $guard->typeKey($printable),
                'id' => $printable->getKey(),
                'retryUrl' => $guard->reprintUrl($printable),
                'backUrl' => $backUrl,
                'limit' => ReceiptPrintGuard::LIMIT,
            ]), 'print' => false, 'reprint' => null, 'remaining' => 0];
        }

        return [
            'blocked' => null,
            'print' => true,
            'reprint' => $result['kind'] === 'reprint'
                ? ['count' => $result['reprint_no'], 'at' => now(), 'by' => $user->name]
                : null,
            'remaining' => $result['remaining'],
        ];
    }
}

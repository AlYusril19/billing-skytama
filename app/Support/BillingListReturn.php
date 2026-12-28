<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Kembali ke daftar tagihan yang tadi dibuka (halaman, filter & pencarian tetap) setelah mencatat pembayaran,
 * supaya petugas bisa langsung melanjutkan ke pelanggan berikutnya.
 */
class BillingListReturn
{
    private const SESSION_KEY = 'billings.list_url';

    /** Halaman daftar yang punya tombol "Bayar". */
    private const LIST_ROUTES = [
        'billings.index', 'billings.receivables', 'billings.receivable-aging',
        'customers.billing-history', 'customers.outstanding',
    ];

    /**
     * Ingat daftar yang sedang dibuka. Bila halamannya sudah tidak ada (tagihan terakhir di halaman itu baru
     * dilunasi), arahkan ke halaman terakhir, bukan tabel kosong.
     */
    public static function remember(Request $request, LengthAwarePaginator $page): ?RedirectResponse
    {
        if ($page->currentPage() > $page->lastPage()) {
            $request->session()->reflash();

            return redirect()->to($page->url($page->lastPage()));
        }

        $request->session()->put(self::SESSION_KEY, $request->fullUrl());

        return null;
    }

    /** Daftar terakhir yang dibuka, untuk tombol "Kembali ke Daftar" di detail tagihan. */
    public static function last(): ?string
    {
        return self::valid(session(self::SESSION_KEY));
    }

    /** URL itu sendiri bila benar salah satu daftar tagihan di web ini; selain itu null (cegah open redirect). */
    public static function valid(mixed $url): ?string
    {
        $root = url('/').'/';
        if (! is_string($url) || strlen($url) > 2000 || ! str_starts_with($url, $root)) {
            return null;
        }

        try {
            $route = Route::getRoutes()->match(Request::create('/'.substr($url, strlen($root))));
        } catch (Throwable) {
            return null;
        }

        return in_array($route->getName(), self::LIST_ROUTES, true) ? $url : null;
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\Finance\CashHandoverService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Terima Tunai: admin menerima tunai per hari atau beberapa hari sekaligus; yang lain hanya melihat catatannya sendiri. */
class CashHandoverController extends Controller
{
    public function __construct(private CashHandoverService $cash) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $canReceive = CashHandoverService::canReceive($user);
        $seesAll = $canReceive || $user->isSuperAdmin();
        $tab = $request->query('tab') === 'diterima' ? 'diterima' : 'belum';
        $holder = $seesAll ? null : $user;

        return view('cash-handover.index', [
            'canReceive' => $canReceive,
            'seesAll' => $seesAll,
            'tab' => $tab,
            'groups' => $tab === 'diterima' ? $this->cash->received($holder) : $this->cash->pending($holder),
            'admins' => $seesAll ? $this->cash->recordedByAdmins() : collect(),
        ]);
    }

    public function receive(Request $request): RedirectResponse
    {
        $data = $request->validate(['transaksi' => ['required', 'string', 'max:65000']]);

        return $this->run(fn () => $this->cash->receive($data['transaksi'], $request->user()), 'diterima dan masuk kas finance.');
    }

    public function undo(Request $request): RedirectResponse
    {
        $data = $request->validate(['transaksi' => ['required', 'string', 'max:65000'], 'alasan' => ['required', 'string', 'max:500']],
            ['alasan.required' => 'Alasan pembatalan wajib diisi.']);

        return $this->run(fn () => $this->cash->undo($data['transaksi'], $request->user(), $data['alasan']), 'batal diterima dan kembali menunggu diterima.');
    }

    private function run(callable $action, string $done): RedirectResponse
    {
        try {
            $total = $action();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Rp '.number_format($total, 0, ',', '.').' '.$done);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\CustomerService;
use App\Models\NetworkRouter;
use App\Services\Network\PppoeMatchSuggester;
use Illuminate\Http\Request;

/**
 * Saran pasangan layanan ↔ PPPoE secret berdasarkan kemiripan nama (untuk migrasi awal).
 * Admin mencentang pasangan yang benar lalu memetakan sekaligus. Route: perm network.mapping.
 */
class PppoeMatchController extends Controller
{
    public function __construct(private PppoeMatchSuggester $suggester) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'router_id' => ['nullable', 'integer'],
            'min_score' => ['nullable', 'integer', 'min:40', 'max:100'],
        ]);
        $minScore = (int) ($filters['min_score'] ?? PppoeMatchSuggester::MIN_SCORE);

        return view('network.mappings.suggestions', [
            'result' => $this->suggester->suggest($filters['router_id'] ?? null, $minScore),
            'routers' => NetworkRouter::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'minScore' => $minScore,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'pairs' => ['required', 'array'],
            'pairs.*.apply' => ['nullable', 'boolean'],
            'pairs.*.choice' => ['required', 'string', 'max:120', 'regex:/^\d+\|.+$/'],
            'pairs.*.score' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], [], ['pairs' => 'Pasangan']);

        $chosen = collect($data['pairs'])->filter(fn ($pair) => ! empty($pair['apply']));
        if ($chosen->isEmpty()) {
            return back()->with('error', 'Belum ada pasangan yang dicentang.');
        }
        if ($chosen->count() > PppoeMatchSuggester::MAX_PER_SUBMIT) {
            return back()->with('error', 'Maksimal '.PppoeMatchSuggester::MAX_PER_SUBMIT.' pasangan sekali simpan. Kurangi centangnya lalu simpan lagi.');
        }

        $result = $this->suggester->apply($chosen->map(function ($pair, $serviceId) {
            [$routerId, $username] = explode('|', $pair['choice'], 2);

            return ['service_id' => (int) $serviceId, 'router_id' => (int) $routerId, 'pppoe_username' => $username, 'score' => $pair['score'] ?? null];
        })->values());
        $numbers = CustomerService::whereKey(array_column($result['failed'], 'service_id'))->pluck('service_number', 'id');
        $failed = array_map(fn ($f) => ($numbers[$f['service_id']] ?? '#'.$f['service_id'])." → {$f['pppoe_username']}: {$f['message']}", $result['failed']);
        $mapped = count($result['mapped']);

        $redirect = redirect()->route('network.mappings.suggestions', $request->only(['router_id', 'min_score']));
        if ($mapped > 0) {
            $redirect->with('success', "{$mapped} layanan berhasil dipetakan.");
        }
        if ($failed !== []) {
            $redirect->with('error', count($failed).' pasangan gagal: '.implode(' · ', array_slice($failed, 0, 10)).(count($failed) > 10 ? ' · …' : ''));
        }

        return $redirect;
    }
}

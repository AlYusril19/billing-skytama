<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\CollectionAssignment;
use App\Models\CollectionTeam;
use App\Models\Collector;
use App\Models\User;
use App\Services\Collection\CollectorService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin: menunjuk user existing (termasuk tim Gudang) sebagai petugas kolektif & mengelola tim. */
class CollectorController extends Controller
{
    public function __construct(private CollectorService $collectors) {}

    public function index(): View
    {
        $collectors = Collector::with('user:id,name,email,role', 'team:id,name')->orderByDesc('is_active')->get();

        return view('collection.collectors.index', [
            'collectors' => $collectors,
            'activeCounts' => CollectionAssignment::active()->whereNotNull('collector_user_id')
                ->selectRaw('collector_user_id, COUNT(*) as n')->groupBy('collector_user_id')->pluck('n', 'collector_user_id'),
            'teams' => CollectionTeam::withCount(['collectors' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get(),
            // Admin / operator (bisa mencatat pembayaran langsung) tidak bisa ditunjuk.
            'candidates' => User::whereNotIn('id', $collectors->where('is_active', true)->pluck('user_id'))
                ->where('status', 'aktif')->orderBy('name')->get(['id', 'name', 'email', 'role'])
                ->reject(fn (User $u) => CollectorService::ineligibleReason($u) !== null)->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'team_id' => ['nullable', 'integer', 'exists:collection_teams,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['user_id.required' => 'Pilih user yang akan ditunjuk.']);

        try {
            $collector = $this->collectors->appoint(User::findOrFail($data['user_id']), $data['team_id'] ?? null, $data['notes'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $collector->user->name.' ditunjuk sebagai petugas kolektif.');
    }

    public function update(Request $request, Collector $collector): RedirectResponse
    {
        $data = $request->validate([
            'team_id' => ['nullable', 'integer', 'exists:collection_teams,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->collectors->update($collector, $data['team_id'] ?? null, $data['notes'] ?? null, $request->user());

        return back()->with('success', 'Data petugas diperbarui. Tim baru berlaku untuk penugasan berikutnya.');
    }

    public function deactivate(Request $request, Collector $collector): RedirectResponse
    {
        try {
            $this->collectors->deactivate($collector, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $collector->user->name.' tidak lagi menjadi petugas kolektif. Role user tidak diubah; cabut role di Akses User bila perlu.');
    }

    public function storeTeam(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:collection_teams,name'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $this->collectors->saveTeam(new CollectionTeam(['is_active' => true]), $data, $request->user());

        return back()->with('success', 'Tim '.$data['name'].' dibuat.');
    }

    public function updateTeam(Request $request, CollectionTeam $team): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('collection_teams', 'name')->ignore($team->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);
        $this->collectors->saveTeam($team, $data + ['is_active' => $request->boolean('is_active')], $request->user());

        return back()->with('success', 'Tim diperbarui.');
    }
}

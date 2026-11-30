<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\CollectionVillagePic;
use App\Services\Collection\AssignmentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin: PIC penagihan per desa (beberapa desa untuk satu petugas). */
class VillageController extends Controller
{
    public function __construct(private AssignmentService $assignments) {}

    public function index(): View
    {
        return view('collection.villages.index', [
            'villages' => $this->assignments->villages(),
            'collectors' => $this->assignments->activeCollectors(),
            'history' => CollectionVillagePic::with('collector:id,name', 'assigner:id,name')->orderByDesc('started_at')->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'villages' => ['required', 'array', 'min:1'],
            'villages.*' => ['string', 'max:150'],
            'collector_user_id' => ['required', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['villages.required' => 'Pilih minimal satu desa.', 'collector_user_id.required' => 'Pilih petugas kolektif.']);

        try {
            $result = $this->assignments->setVillagePic($data['villages'], $data['collector_user_id'], $data['notes'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "PIC ditetapkan untuk {$result['villages']} desa; {$result['moved']} penugasan aktif ikut dipindahkan.");
    }

    public function end(Request $request, CollectionVillagePic $pic): RedirectResponse
    {
        try {
            $moved = $this->assignments->endVillagePic($pic, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "PIC desa {$pic->village_name} diakhiri; {$moved} penugasan menjadi belum ada petugas.");
    }
}

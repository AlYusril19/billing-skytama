<?php

namespace App\Http\Controllers;

use App\Services\Search\GlobalSearchService;
use Illuminate\Http\Request;

/** Pencarian menyeluruh di bar atas: JSON untuk hasil langsung, halaman untuk Enter / tanpa JavaScript. */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearchService $search)
    {
        $query = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        if ($request->expectsJson()) {
            return response()->json(['groups' => $search->search($request->user(), $query)])
                ->header('Cache-Control', 'private, no-store');
        }

        return view('search.index', [
            'query' => $query,
            'groups' => $search->search($request->user(), $query, GlobalSearchService::FULL),
        ]);
    }
}

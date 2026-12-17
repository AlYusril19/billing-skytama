<?php

namespace App\Http\Controllers;

use App\Support\UserGuides;
use Illuminate\Http\Request;

/**
 * Panduan pengguna di dalam aplikasi: isi dari docs/user-guide, disaring sesuai hak akses.
 * Pencarian (indeks JSON & halaman hasil) hanya memuat panduan yang boleh dibaca user.
 */
class UserGuideController extends Controller
{
    /** Topik cepat di halaman depan; hanya yang disebut di panduan yang boleh dibaca user yang tampil. */
    public const TOPICS = ['cetak invoice', 'jatuh tempo', 'cetak ulang kwitansi', 'deposit', 'review suspend',
        'setoran', 'app offline', 'biaya admin', 'profil', 'take down', 'versi minimum', 'chat'];

    public function index(Request $request)
    {
        $user = $request->user();

        return view('guide.index', [
            'guides' => UserGuides::for($user),
            'roles' => $user->billingRoleNames(),
            'topics' => array_values(array_filter(self::TOPICS, fn ($topic) => UserGuides::mentions($user, $topic))),
        ]);
    }

    public function show(Request $request, string $guide)
    {
        $item = UserGuides::GUIDES[$guide] ?? abort(404);
        abort_unless(UserGuides::allows($request->user(), $item), 403, 'Panduan ini untuk peran lain.');
        abort_unless(is_file(UserGuides::path($item['file'])), 404);

        $doc = UserGuides::render($guide, $request->user());
        $guides = UserGuides::for($request->user());
        $keys = array_keys($guides);
        $position = array_search($guide, $keys, true);

        return view('guide.show', [
            'key' => $guide,
            'guide' => $item,
            'html' => $doc['html'],
            'toc' => $doc['toc'],
            'minutes' => max(1, (int) round($doc['words'] / 180)),
            'guides' => $guides,
            'previous' => $position > 0 ? $keys[$position - 1] : null,
            'next' => $keys[$position + 1] ?? null,
        ]);
    }

    /** Halaman hasil pencarian (juga dipakai bila JavaScript mati / tombol "Lihat semua hasil"). */
    public function search(Request $request)
    {
        $query = trim((string) $request->query('q', ''));
        $results = UserGuides::search($request->user(), $query);

        return view('guide.search', [
            'query' => $query,
            'terms' => UserGuides::terms($query),
            'results' => $results,
            'guides' => UserGuides::for($request->user()),
        ]);
    }

    /** Indeks pencarian untuk hasil langsung di browser: hanya bagian dari panduan yang boleh dibaca. */
    public function searchIndex(Request $request)
    {
        $user = $request->user();
        $guides = [];
        foreach (UserGuides::for($user) as $key => $guide) {
            $guides[$key] = ['title' => $guide['title'], 'icon' => $guide['icon'], 'url' => route('guide.show', $key)];
        }

        return response()->json([
            'guides' => $guides,
            'sections' => array_map(fn (array $s) => [
                'g' => $s['guide'], 'id' => $s['id'], 'h' => $s['heading'], 'l' => $s['level'], 't' => $s['text'],
            ], UserGuides::searchIndex($user)),
        ])->header('Cache-Control', 'private, no-store');
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\UserGuides;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Panduan pengguna di dalam aplikasi: isi dari docs/user-guide, disaring sesuai hak akses. */
class UserGuideController extends Controller
{
    public function index(Request $request)
    {
        return view('guide.index', [
            'guides' => UserGuides::for($request->user()),
            'roles' => $request->user()->billingRoleNames(),
        ]);
    }

    public function show(Request $request, string $guide)
    {
        $item = UserGuides::GUIDES[$guide] ?? abort(404);
        abort_unless(UserGuides::allows($request->user(), $item), 403, 'Panduan ini untuk peran lain.');

        $path = UserGuides::path($item['file']);
        abort_unless(is_file($path), 404);

        // Isi panduan ditulis tim sendiri, tetapi tetap tanpa HTML mentah.
        $html = Str::markdown(file_get_contents($path), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $guides = UserGuides::for($request->user());
        $keys = array_keys($guides);
        $position = array_search($guide, $keys, true);

        return view('guide.show', [
            'key' => $guide,
            'guide' => $item,
            'html' => $html,
            'guides' => $guides,
            'previous' => $position > 0 ? $keys[$position - 1] : null,
            'next' => $keys[$position + 1] ?? null,
        ]);
    }
}

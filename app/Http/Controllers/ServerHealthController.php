<?php

namespace App\Http\Controllers;

use App\Services\System\ServerHealthService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kesehatan server: paket / ekstensi yang kurang & pengaturan yang perlu dibenahi. Khusus superadmin. */
class ServerHealthController extends Controller
{
    public function __invoke(Request $request, ServerHealthService $health): View
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $groups = $health->groups();

        return view('system.server-health', [
            'groups' => $groups,
            'summary' => $health->summary($groups),
            'checkedAt' => now(),
        ]);
    }
}

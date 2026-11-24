<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Profil user (read-only). Nama, email, dan data lain dikelola di Gudang
 * dan disinkronkan setiap login; ganti password lewat PasswordController.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }
}

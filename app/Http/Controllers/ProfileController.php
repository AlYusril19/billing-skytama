<?php

namespace App\Http\Controllers;

use App\Services\Auth\ApiAuthService;
use App\Services\Auth\GudangRequestException;
use App\Services\Auth\ProfilePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Profil Saya. Tata letak sama dengan profil web Teknisi & Gudang: kartu foto + identitas, tab
 * (?menu=account|notification|security), lalu isi tab. Data tersimpan di Gudang:
 * biodata & ID Telegram lewat PUT /api/user/update, foto lewat /api/user/profile-update,
 * password lewat PasswordController (tidak berubah). Email hanya bisa diubah di Gudang.
 */
class ProfileController extends Controller
{
    public function __construct(private ApiAuthService $auth) {}

    public function edit(Request $request): View
    {
        $menu = in_array($request->query('menu'), ['notification', 'security'], true) ? $request->query('menu') : 'account';

        return view('profile.edit', [
            'user' => $request->user(),
            'menu' => $menu,
        ]);
    }

    /** Biodata (tab Akun) atau ID Telegram (tab Notifikasi); hanya field yang dikirim yang diubah. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:64'],
            'nohp' => ['sometimes', 'nullable', 'string', 'max:13'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tanggal_lahir' => ['sometimes', 'nullable', 'date', 'before:today'],
            'id_telegram' => ['sometimes', 'nullable', 'string', 'max:15'],
        ]);

        try {
            $this->auth->updateProfile($request->user(), $request->session()->get('api_token'), $data);
        } catch (GudangRequestException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'profile-updated');
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate([
            // batas besar hanya pengaman server; foto kamera HP dikecilkan sebelum dikirim ke Gudang
            'photo' => ['required', 'file', 'max:51200'],
        ], ['photo.max' => 'Ukuran foto melebihi 50 MB.']);

        try {
            $jpeg = ProfilePhoto::prepare($request->file('photo'));
            $this->auth->updatePhoto($request->user(), $request->session()->get('api_token'), $jpeg);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['photo' => $e->getMessage()]);
        } catch (GudangRequestException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'photo-updated');
    }
}

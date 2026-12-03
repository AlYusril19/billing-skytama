<?php

namespace App\Http\Middleware;

use App\Support\Presence;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Catat "terakhir terlihat" user web (status online di chat). Ditulis paling sering sekali per
 * menit per session, lewat query langsung (tanpa event model / updated_at).
 */
class TrackPresence
{
    private const SESSION_KEY = 'presence_written_at';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $request->hasSession()) {
            $now = now()->getTimestamp();
            if ($now - (int) $request->session()->get(self::SESSION_KEY, 0) >= Presence::WRITE_EVERY_SECONDS) {
                DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
                $user->setAttribute('last_seen_at', now());
                $request->session()->put(self::SESSION_KEY, $now);
            }
        }

        return $next($request);
    }
}

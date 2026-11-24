<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogQueryService;
use Illuminate\Http\Request;

/**
 * Riwayat aktivitas & riwayat login (hanya baca). Route: perm:audit.view.
 * Tidak ada aksi ubah / hapus — audit trail bersifat append-only.
 */
class AuditLogController extends Controller
{
    public function __construct(
        private AuditLogQueryService $query
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate(AuditLogQueryService::rules());

        return view('audit-logs.index', [
            'logs' => $this->query->filter($filters),
            'users' => $this->users(),
            'loginsOnly' => false,
        ]);
    }

    public function logins(Request $request)
    {
        $filters = $request->validate(AuditLogQueryService::rules());

        return view('audit-logs.index', [
            'logs' => $this->query->filter($filters, loginsOnly: true),
            'users' => $this->users(),
            'loginsOnly' => true,
            'activeSessions' => $this->activeSessions(),
        ]);
    }

    public function show(AuditLog $auditLog)
    {
        return view('audit-logs.show', ['log' => $auditLog]);
    }

    private function users()
    {
        return User::orderBy('name')->get(['id', 'name']);
    }

    /** Sesi web yang masih aktif (driver session database). */
    private function activeSessions()
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        $since = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        return \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))
            ->join('users', 'users.id', '=', 'sessions.user_id')
            ->where('last_activity', '>=', $since)
            ->orderByDesc('last_activity')
            ->get(['users.name', 'sessions.ip_address', 'sessions.user_agent', 'sessions.last_activity']);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail (Phase 10) — append-only.
 *
 * - Tanpa updated_at & tanpa foreign key ke users: baris audit tidak pernah
 *   ikut berubah walaupun data user berubah (nama disimpan sebagai snapshot).
 * - Trigger database menolak UPDATE / DELETE, sehingga catatan tidak dapat
 *   diubah lewat aplikasi maupun query manual dari koneksi aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('actor_type', 20)->default('user'); // user | api_key | system | guest
            $table->string('event', 60);
            $table->string('module', 40);
            $table->string('description')->nullable();
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('method', 10)->nullable();
            $table->text('url')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index(['module', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
            $table->index('event');
        });

        $this->createGuards();
    }

    public function down(): void
    {
        $this->dropGuards();
        Schema::dropIfExists('audit_logs');
    }

    private function createGuards(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            foreach (['UPDATE', 'DELETE'] as $action) {
                DB::unprepared("
                    CREATE TRIGGER audit_logs_no_".strtolower($action)."
                    BEFORE {$action} ON audit_logs
                    FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs bersifat read-only'
                ");
            }
        } elseif ($driver === 'sqlite') {
            foreach (['UPDATE', 'DELETE'] as $action) {
                DB::unprepared("
                    CREATE TRIGGER audit_logs_no_".strtolower($action)."
                    BEFORE {$action} ON audit_logs
                    BEGIN
                        SELECT RAISE(ABORT, 'audit_logs bersifat read-only');
                    END
                ");
            }
        }
    }

    private function dropGuards(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb', 'sqlite'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_delete');
    }
};

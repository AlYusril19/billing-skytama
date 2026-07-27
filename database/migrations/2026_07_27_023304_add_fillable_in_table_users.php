<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nohp')->nullable()->after('password');
            $table->string('id_telegram')->nullable()->after('nohp');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('role')->default('staff');
            $table->string('status')->default('aktif');
            $table->string('photo')->nullable();
            $table->string('alamat')->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->timestamp('last_sync_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('nohp');
            $table->dropColumn('id_telegram');
            $table->dropColumn('last_login_at');
            $table->dropColumn('role');
            $table->dropColumn('status');
            $table->dropColumn('photo');
            $table->dropColumn('alamat');
            $table->dropColumn('tanggal_lahir');
            $table->dropColumn('last_sync_at');
        });
    }
};

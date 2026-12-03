<?php

use App\Services\Chat\ChatFileCipher;
use App\Services\Chat\ChatService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * 1. users.last_seen_at: status online di chat (diperbarui middleware TrackPresence, maks. 1x/menit).
 * 2. Enkripsi chat saat tersimpan (APP_KEY): isi pesan (cast `encrypted`) dan file gambar
 *    (AES-256-GCM biner lewat ChatFileCipher, file di disk tetap <= 250 KB).
 *    Pesan & gambar yang sudah ada dienkripsi di sini. Bila APP_KEY diganti, kunci lama wajib
 *    dimasukkan ke APP_PREVIOUS_KEYS agar chat lama tetap terbaca.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable();
        });

        $cipher = new ChatFileCipher;
        $this->convert(fn (string $plain) => Crypt::encryptString($plain), fn (string $file) => $cipher->encrypt($file));
    }

    public function down(): void
    {
        $cipher = new ChatFileCipher;
        $this->convert(fn (string $text) => Crypt::decryptString($text), fn (string $file) => $cipher->decrypt($file));

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_seen_at');
        });
    }

    private function convert(callable $text, callable $file): void
    {
        $disk = Storage::disk(ChatService::IMAGE_DISK);

        DB::table('chat_messages')->orderBy('id')->chunkById(200, function ($rows) use ($text, $file, $disk) {
            foreach ($rows as $row) {
                if ($row->body !== null) {
                    DB::table('chat_messages')->where('id', $row->id)->update(['body' => $text($row->body)]);
                }
                if ($row->image_path && $disk->exists($row->image_path)) {
                    $disk->put($row->image_path, $file((string) $disk->get($row->image_path)));
                }
            }
        });
    }
};

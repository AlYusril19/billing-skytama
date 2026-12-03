<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu pesan chat privat. Tidak bisa diubah / dihapus dan tidak dicatat di audit (isi privat). */
class ChatMessage extends Model
{
    public const MAX_LENGTH = 2000;

    /** Batas file mentah yang diterima server (KB) sebelum dikompres jadi <= 250 KB. */
    public const MAX_UPLOAD_KB = 20480;

    /** Teks ringkas untuk daftar percakapan. */
    public function preview(): string
    {
        return match (true) {
            $this->body !== null && $this->body !== '' => $this->body,
            (bool) $this->voice_path => 'Pesan suara '.gmdate('i:s', (int) $this->voice_duration),
            (bool) $this->image_path => 'Foto',
            default => 'Pesan',
        };
    }

    protected $fillable = ['conversation_id', 'sender_id', 'reply_to_id', 'ref_type', 'ref_id', 'body', 'image_path', 'image_size', 'image_width', 'image_height',
        'voice_path', 'voice_mime', 'voice_size', 'voice_duration', 'read_at'];

    /** Isi pesan dienkripsi saat tersimpan (APP_KEY): dump/backup DB tidak bisa dibaca langsung. */
    protected $casts = ['body' => 'encrypted', 'read_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** Pesan yang dibalas (di percakapan yang sama). */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }
}

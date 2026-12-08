<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    public const ROLE_OWNER = 'owner';

    public const ROLE_DOCTOR = 'doctor';

    public const ROLE_SYSTEM = 'system';

    protected $fillable = [
        'conversation_id',
        'sender_id',
        'sender_role',
        'body',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Bentuk aman untuk aplikasi. Tidak ada email/telepon pengirim di sini.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            'id' => (int) $this->id,
            'conversation_id' => (int) $this->conversation_id,
            'sender_role' => $this->sender_role,
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}

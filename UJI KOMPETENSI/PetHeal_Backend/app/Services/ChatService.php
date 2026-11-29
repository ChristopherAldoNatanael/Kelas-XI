<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Doctor;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aturan percakapan dokter.
 *
 * Satu tempat untuk membuat percakapan, mengirim pesan, dan menandai sudah
 * dibaca. Endpoint Android, portal dokter, dan stream SSE memakai service ini
 * agar urutan pesan serta penghitung belum dibaca tidak berbeda antar layar.
 */
class ChatService
{
    public function __construct(private readonly FCMService $fcm)
    {
    }

    public function startForOwner(User $owner, Doctor $doctor, Pet $pet, ?Booking $booking = null): ChatConversation
    {
        if (! $doctor->is_active) {
            throw ValidationException::withMessages([
                'doctor_id' => 'Dokter ini sedang tidak menerima pesan.',
            ]);
        }

        if ((int) $pet->user_id !== (int) $owner->id) {
            throw ValidationException::withMessages([
                'pet_id' => 'Hewan tidak ditemukan pada akun Anda.',
            ]);
        }

        if ($booking) {
            if ((int) $booking->user_id !== (int) $owner->id
                || (int) $booking->doctor_id !== (int) $doctor->id
                || (int) $booking->pet_id !== (int) $pet->id) {
                throw ValidationException::withMessages([
                    'booking_id' => 'Booking tidak cocok dengan dokter atau hewan yang dipilih.',
                ]);
            }
        }

        return DB::transaction(function () use ($owner, $doctor, $pet, $booking) {
            $query = ChatConversation::query()
                ->where('owner_id', $owner->id)
                ->where('doctor_id', $doctor->id)
                ->where('pet_id', $pet->id);

            if ($booking) {
                $query->where('booking_id', $booking->id);
            } else {
                $query->whereNull('booking_id');
            }

            $conversation = $query->lockForUpdate()->first();

            if ($conversation) {
                return $conversation;
            }

            return ChatConversation::create([
                'clinic_id' => $doctor->clinic_id,
                'owner_id' => $owner->id,
                'doctor_id' => $doctor->id,
                'pet_id' => $pet->id,
                'booking_id' => $booking?->id,
                'status' => ChatConversation::STATUS_OPEN,
            ]);
        });
    }

    public function send(ChatConversation $conversation, User $sender, string $body): ChatMessage
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages([
                'body' => 'Tulis pesan terlebih dahulu.',
            ]);
        }

        if (mb_strlen($body) > 2000) {
            throw ValidationException::withMessages([
                'body' => 'Pesan maksimal 2.000 karakter.',
            ]);
        }

        $conversation->loadMissing('doctor');
        $role = $this->roleOf($conversation, $sender);

        if ($role === null) {
            abort(404);
        }

        $message = DB::transaction(function () use ($conversation, $sender, $role, $body) {
            $message = ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'sender_role' => $role,
                'body' => $body,
            ]);

            $conversation->forceFill([
                'last_message_at' => $message->created_at,
                'last_message_preview' => mb_substr($body, 0, 157) . (mb_strlen($body) > 157 ? '…' : ''),
                $role === ChatMessage::ROLE_DOCTOR
                    ? 'doctor_last_read_message_id'
                    : 'owner_last_read_message_id' => $message->id,
                $role === ChatMessage::ROLE_DOCTOR
                    ? 'doctor_read_at'
                    : 'owner_read_at' => now(),
            ])->save();

            return $message;
        });

        // Penanda ringan untuk long-poll: klien tidak perlu menembak database
        // setiap 250 ms hanya untuk tahu belum ada pesan baru.
        cache()->put('chat:conversation:' . $conversation->id . ':version', (int) $message->id, now()->addDay());

        if ($role === ChatMessage::ROLE_DOCTOR) {
            // Notifikasi dikirim setelah response supaya balasan dokter tidak
            // menunggu jaringan FCM. Pesan tetap tersimpan lebih dulu.
            $conversation->loadMissing(['pet:id,name', 'doctor:id,name']);
            $ownerId = (int) $conversation->owner_id;
            $conversationId = (int) $conversation->id;
            $petName = (string) ($conversation->pet?->name ?? 'hewan');
            $doctorName = (string) ($conversation->doctor?->name ?? 'Dokter');

            app()->terminating(function () use ($ownerId, $conversationId, $petName, $doctorName, $body) {
                try {
                    $this->fcm->sendChatMessage($ownerId, $conversationId, $petName, $doctorName, $body);
                } catch (\Throwable $e) {
                    \Log::warning('Gagal mengirim notifikasi chat', [
                        'conversation_id' => $conversationId,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        }

        return $message;
    }

    public function markRead(ChatConversation $conversation, User $reader): void
    {
        $role = $this->roleOf($conversation, $reader);
        if ($role === null) {
            return;
        }

        $lastId = (int) $conversation->messages()->max('id');
        if ($lastId === 0) {
            return;
        }

        $column = $role === ChatMessage::ROLE_DOCTOR
            ? 'doctor_last_read_message_id'
            : 'owner_last_read_message_id';
        $readAtColumn = $role === ChatMessage::ROLE_DOCTOR ? 'doctor_read_at' : 'owner_read_at';

        if ((int) $conversation->{$column} < $lastId) {
            $conversation->forceFill([
                $column => $lastId,
                $readAtColumn => now(),
            ])->save();
        }
    }

    /**
     * Status baca untuk lawan bicara.
     *
     * `owner` melihat apakah dokter sudah membaca pesan terakhirnya, dan
     * sebaliknya. Dipakai chat list Android dan long-poll agar tanda "Dibaca"
     * berubah tanpa memuat ulang layar.
     *
     * @return array<string, mixed>
     */
    public function readState(ChatConversation $conversation, string $readerRole, ?int $lastId = null): array
    {
        $lastId ??= (int) ($conversation->lastMessage?->id ?? 0);

        $peerReadColumn = $readerRole === ChatMessage::ROLE_DOCTOR
            ? 'owner_last_read_message_id'
            : 'doctor_last_read_message_id';
        $peerReadAtColumn = $readerRole === ChatMessage::ROLE_DOCTOR
            ? 'owner_read_at'
            : 'doctor_read_at';

        $peerReadId = (int) ($conversation->{$peerReadColumn} ?? 0);
        $peerReadAt = $conversation->{$peerReadAtColumn};

        return [
            'last_message_id' => $lastId,
            'peer_last_read_message_id' => $peerReadId,
            'peer_read_at' => $peerReadAt?->toIso8601String(),
            'read' => $lastId > 0 && $peerReadId >= $lastId,
        ];
    }

    public function unreadCount(ChatConversation $conversation, string $role): int
    {
        $column = $role === ChatMessage::ROLE_DOCTOR
            ? 'doctor_last_read_message_id'
            : 'owner_last_read_message_id';
        $lastRead = (int) ($conversation->{$column} ?? 0);

        return $conversation->messages()
            ->where('id', '>', $lastRead)
            ->where('sender_role', '!=', $role)
            ->count();
    }

    /**
     * Role pengirim berdasarkan data percakapan, bukan input client.
     */
    public function roleOf(ChatConversation $conversation, User $user): ?string
    {
        if ((int) $conversation->owner_id === (int) $user->id) {
            return ChatMessage::ROLE_OWNER;
        }

        $conversation->loadMissing('doctor');

        if ($conversation->doctor && (int) $conversation->doctor->user_id === (int) $user->id) {
            return ChatMessage::ROLE_DOCTOR;
        }

        return null;
    }
}

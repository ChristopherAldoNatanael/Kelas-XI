<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Doctor;
use App\Models\Pet;
use App\Services\ChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Percakapan dokter dari sisi pemilik hewan.
 *
 * Pemilik hanya bisa membuka percakapan miliknya. Pengasuh tidak diberi akses:
 * percakapan dokter berisi konteks medis yang bukan bagian izin pengasuh.
 */
class ChatController extends Controller
{
    public function __construct(private readonly ChatService $chat)
    {
    }

    public function index(Request $request)
    {
        $owner = $request->user();

        $conversations = ChatConversation::query()
            ->where('owner_id', $owner->id)
            ->with([
                'doctor:id,name,specialization,photo,clinic_id',
                'clinic:id,name,slug',
                'pet:id,name,species,photo',
                'lastMessage',
            ])
            ->withCount(['messages as unread_for_owner' => function ($query) {
                $query->whereRaw('chat_messages.id > COALESCE(chat_conversations.owner_last_read_message_id, 0)')
                    ->where('sender_role', '!=', ChatMessage::ROLE_OWNER);
            }])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $conversations->map(fn (ChatConversation $conversation) => $this->conversationPayload($conversation, ChatMessage::ROLE_OWNER))->values(),
        ]);
    }

    public function start(Request $request)
    {
        $owner = $request->user();

        $validated = $request->validate([
            'doctor_id' => 'required|integer',
            'pet_id' => 'required|integer',
            'booking_id' => 'nullable|integer',
        ]);

        $doctor = Doctor::where('is_active', true)->find($validated['doctor_id']);
        abort_unless($doctor, 404);

        $pet = Pet::where('user_id', $owner->id)->find($validated['pet_id']);
        abort_unless($pet, 404);

        $booking = null;
        if (! empty($validated['booking_id'])) {
            $booking = Booking::where('user_id', $owner->id)->find($validated['booking_id']);
            abort_unless($booking, 404);
        }

        $conversation = $this->chat->startForOwner($owner, $doctor, $pet, $booking);

        $conversation->load([
            'doctor:id,name,specialization,photo,clinic_id',
            'clinic:id,name,slug',
            'pet:id,name,species,photo',
            'lastMessage',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Percakapan siap.',
            'data' => $this->conversationPayload($conversation, ChatMessage::ROLE_OWNER),
        ], 201);
    }

    public function messages(Request $request, int $id)
    {
        $conversation = $this->ownedConversation($request, $id);
        $this->chat->markRead($conversation, $request->user());

        $afterId = $request->integer('after_id', 0);
        $query = $conversation->messages();

        if ($afterId > 0) {
            $messages = $query->where('id', '>', $afterId)->orderBy('id')->limit(100)->get();
        } else {
            $messages = $query->orderByDesc('id')->limit(100)->get()->reverse()->values();
        }

        $conversation->loadMissing(['doctor:id,name,specialization,photo,clinic_id', 'clinic:id,name,slug', 'pet:id,name,species,photo']);

        return response()->json([
            'success' => true,
            'data' => [
                'conversation' => $this->conversationPayload($conversation, ChatMessage::ROLE_OWNER),
                'messages' => $messages->map(fn (ChatMessage $message) => $message->toPayload())->values(),
                'last_id' => (int) ($messages->last()?->id ?? $afterId),
            ],
        ]);
    }

    public function send(Request $request, int $id)
    {
        $conversation = $this->ownedConversation($request, $id);

        $validated = $request->validate([
            'body' => 'required|string|max:2000',
        ]);

        $message = $this->chat->send($conversation, $request->user(), $validated['body']);
        $this->chat->markRead($conversation, $request->user());

        return response()->json([
            'success' => true,
            'data' => $message->toPayload(),
        ], 201);
    }


    /**
     * Long-poll pesan baru.
     *
     * Menggantikan SSE untuk klien Android: request berumur pendek (maksimal
     * ~0,9 dtk), langsung kembali begitu ada pesan baru, dan tidak menahan
     * worker PHP selama 25 detik. Pada server pembangunan satu worker
     * (`php artisan serve`), ini yang membuat halaman lain tetap responsif.
     */
    public function poll(Request $request, int $id)
    {
        $conversation = $this->ownedConversation($request, $id);
        $afterId = max(0, $request->integer('after_id', 0));
        $deadline = microtime(true) + 0.9;
        $versionKey = 'chat:conversation:' . $conversation->id . ':version';
        $fetch = function () use ($conversation, $afterId) {
            return $conversation->messages()
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit(50)
                ->get();
        };

        $messages = $fetch();

        while ($messages->isEmpty() && microtime(true) < $deadline) {
            if ((int) cache()->get($versionKey, 0) > $afterId) {
                $messages = $fetch();
                break;
            }

            usleep(250_000);
        }

        if ($messages->isNotEmpty()) {
            $this->chat->markRead($conversation, $request->user());
        }

        $lastId = (int) ($messages->last()?->id ?? $afterId);

        return response()->json([
            'success' => true,
            'data' => [
                'messages' => $messages->map(fn (ChatMessage $message) => $message->toPayload())->values(),
                'last_id' => $lastId,
                'read_state' => $this->chat->readState($conversation, ChatMessage::ROLE_OWNER, $lastId),
            ],
        ]);
    }

    public function streamToken(Request $request, int $id)
    {
        $conversation = $this->ownedConversation($request, $id);
        $token = Str::random(48);

        cache()->put('chat-stream:' . $token, [
            'conversation_id' => (int) $conversation->id,
            'user_id' => (int) $request->user()->id,
        ], now()->addMinutes(5));

        return response()->json([
            'success' => true,
            'token' => $token,
            'expires_in' => 300,
        ]);
    }

    private function ownedConversation(Request $request, int $id): ChatConversation
    {
        return ChatConversation::query()
            ->where('owner_id', $request->user()->id)
            ->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function conversationPayload(ChatConversation $conversation, string $readerRole): array
    {
        $readState = $this->chat->readState($conversation, $readerRole);

        return [
            'id' => (int) $conversation->id,
            'status' => $conversation->status,
            'booking_id' => $conversation->booking_id ? (int) $conversation->booking_id : null,
            'doctor' => $conversation->doctor ? [
                'id' => (int) $conversation->doctor->id,
                'name' => $conversation->doctor->name,
                'specialization' => $conversation->doctor->specialization,
                'photo_url' => $conversation->doctor->photo_url ?? null,
            ] : null,
            'clinic' => $conversation->clinic ? [
                'id' => (int) $conversation->clinic->id,
                'name' => $conversation->clinic->name,
                'slug' => $conversation->clinic->slug,
            ] : null,
            'pet' => $conversation->pet ? [
                'id' => (int) $conversation->pet->id,
                'name' => $conversation->pet->name,
                'species' => $conversation->pet->species,
                'photo_url' => $conversation->pet->photo_url ?? null,
            ] : null,
            'last_message' => $conversation->lastMessage ? $conversation->lastMessage->toPayload() : null,
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'last_message_read' => $readState['read'],
            'peer_last_read_message_id' => $readState['peer_last_read_message_id'],
            'peer_read_at' => $readState['peer_read_at'],
            'unread_count' => $conversation->unread_for_owner_count ?? $this->chat->unreadCount($conversation, $readerRole),
        ];
    }
}

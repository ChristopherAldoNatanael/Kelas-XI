<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Doctor;
use App\Services\ChatService;
use Illuminate\Http\Request;

/**
 * Kotak masuk dokter.
 *
 * Semua query memakai `doctor_id` dari akun yang login dan `clinic_id` yang
 * sama. Tidak ada id percakapan yang bisa dibuka lintas dokter/klinik.
 */
class DoctorChatController extends Controller
{
    public function __construct(private readonly ChatService $chat) {}

    public function index(Request $request)
    {
        $doctor = $request->user()->doctor;
        abort_unless($doctor instanceof Doctor, 404);

        $search = trim((string) $request->query('q', ''));

        $conversations = ChatConversation::query()
            ->where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->whereHas('messages')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('owner', fn ($owner) => $owner->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('pet', fn ($pet) => $pet->where('name', 'like', "%{$search}%"))
                        ->orWhere('last_message_preview', 'like', "%{$search}%");
                });
            })
            ->with([
                'owner:id,name,photo',
                'pet:id,name,species,photo',
                'lastMessage',
            ])
            ->withCount(['messages as unread_for_doctor' => function ($query) {
                $query->whereRaw('chat_messages.id > COALESCE(chat_conversations.doctor_last_read_message_id, 0)')
                    ->where('sender_role', '!=', ChatMessage::ROLE_DOCTOR);
            }])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $conversations->getCollection()->transform(function (ChatConversation $conversation) {
            // Jumlah belum dibaca sudah dihitung lewat withCount, tanpa query per baris.
            $conversation->read_state_for_doctor = $this->chat->readState($conversation, ChatMessage::ROLE_DOCTOR);

            return $conversation;
        });

        return view('doctor.chats.index', [
            'conversations' => $conversations,
            'search' => $search,
            'clinicName' => $doctor->clinic?->name,
        ]);
    }

    public function show(Request $request, int $id)
    {
        $conversation = $this->conversationForDoctor($request, $id);
        $this->chat->markRead($conversation, $request->user());

        $messages = $conversation->messages()
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->reverse()
            ->values();

        $conversation->load(['owner:id,name,photo', 'pet:id,name,species,photo', 'clinic:id,name']);

        return view('doctor.chats.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'readState' => $this->chat->readState($conversation, ChatMessage::ROLE_DOCTOR),
        ]);
    }

    public function send(Request $request, int $id)
    {
        $conversation = $this->conversationForDoctor($request, $id);

        $validated = $request->validate([
            'body' => 'required|string|max:2000',
        ], [
            'body.required' => 'Tulis pesan terlebih dahulu.',
            'body.max' => 'Pesan maksimal 2.000 karakter.',
        ]);

        $message = $this->chat->send($conversation, $request->user(), $validated['body']);
        $this->chat->markRead($conversation, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'data' => $message->toPayload(),
            ], 201);
        }

        return back()->with('success', 'Pesan terkirim.');
    }

    /**
     * Jumlah pesan pemilik yang belum dibaca dokter ini.
     *
     * Dipakai lencana sidebar "Pesan Pemilik". Angka SELALU dihitung server:
     * klien tidak boleh menaikkan penghitung sendiri, karena lencana yang
     * tidak sinkron dengan status baca di database menyesatkan dokter (mis.
     * setelah tab lain membaca percakapan yang sama).
     *
     * Batas data: `doctor_id` akun yang login + `clinic_id` dokter tersebut.
     * Pesan yang dikirim dokter sendiri tidak pernah dihitung.
     */
    public function unreadTotal(Request $request)
    {
        $doctor = $request->user()->doctor;
        abort_unless($doctor instanceof Doctor, 404);

        $conversations = ChatConversation::query()
            ->where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->select('id')
            ->withCount(['messages as unread_for_doctor' => function ($query) {
                $query->whereRaw('chat_messages.id > COALESCE(chat_conversations.doctor_last_read_message_id, 0)')
                    ->where('sender_role', '!=', ChatMessage::ROLE_DOCTOR);
            }])
            ->orderByDesc('id')
            ->get();

        // Satu query agregat untuk semua percakapan: tidak ada N+1 walau
        // dokter punya ratusan percakapan.
        $unread = (int) $conversations->sum('unread_for_doctor');

        return response()->json([
            'success' => true,
            'unread' => $unread,
            // `unread_for_doctor` adalah agregat withCount (bukan kolom), jadi
            // dibaca lewat getAttribute agar tetap lolos analisis statis.
            'conversations' => $conversations
                ->filter(fn (ChatConversation $conversation) => (int) $conversation->getAttribute('unread_for_doctor') > 0)
                ->map(fn (ChatConversation $conversation) => [
                    'id' => (int) $conversation->id,
                    'unread' => (int) $conversation->getAttribute('unread_for_doctor'),
                ])
                ->values(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Long-poll untuk portal dokter. Request selesai segera setelah ada pesan
     * baru atau setelah ~0,9 detik, sehingga tab lain dan pengiriman balasan
     * tidak tertahan di server satu-worker.
     */
    public function poll(Request $request, int $id)
    {
        $conversation = $this->conversationForDoctor($request, $id);
        $afterId = max(0, $request->integer('after_id', 0));
        $deadline = microtime(true) + 0.9;
        $versionKey = 'chat:conversation:'.$conversation->id.':version';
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
                'read_state' => $this->chat->readState($conversation, ChatMessage::ROLE_DOCTOR, $lastId),
            ],
        ]);
    }

    private function conversationForDoctor(Request $request, int $id): ChatConversation
    {
        $doctor = $request->user()->doctor;
        abort_unless($doctor instanceof Doctor, 404);

        return ChatConversation::where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->findOrFail($id);
    }
}

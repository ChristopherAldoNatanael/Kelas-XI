<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use App\Services\ChatService;
use Illuminate\Http\Request;

/**
 * Server-Sent Events untuk percakapan dokter.
 *
 * Dipakai web (sesi dokter) dan Android (token pendek). Loop berjalan maksimal
 * 25 detik lalu menutup; klien menyambung ulang. Ini sengaja bukan polling
 * dari klien: pesan baru dikirim begitu tersimpan di database.
 */
class ChatSseController extends Controller
{
    public function __construct(private readonly ChatService $chat)
    {
    }

    public function web(Request $request, ChatConversation $conversation)
    {
        $doctor = $request->user()->doctor;
        abort_unless($doctor && (int) $conversation->doctor_id === (int) $doctor->id, 404);
        abort_unless((int) $conversation->clinic_id === (int) $doctor->clinic_id, 404);

        // Jangan menahan session lock selama stream: portal dokter tetap bisa
        // membuka halaman lain di tab yang sama.
        $request->session()->save();

        return $this->stream($conversation, $request->integer('after_id', 0), $request->user(), 'doctor');
    }

    public function api(Request $request)
    {
        $token = (string) $request->query('token', '');
        $context = $token !== '' ? cache('chat-stream:' . $token) : null;

        abort_unless(is_array($context), 401);
        $conversation = ChatConversation::find($context['conversation_id'] ?? 0);
        $user = User::find($context['user_id'] ?? 0);
        abort_unless($conversation && $user, 404);

        $role = $this->chat->roleOf($conversation, $user);
        abort_unless($role !== null, 403);

        return $this->stream($conversation, $request->integer('after_id', 0), $user, $role);
    }

    private function stream(
        ChatConversation $conversation,
        int $afterId,
        User $reader,
        string $role
    ) {
        $lastId = max(0, $afterId);

        return response()->stream(function () use ($conversation, $lastId, $reader, $role) {
            @set_time_limit(0);
            ignore_user_abort(true);

            echo ": connected\n\n";
            $this->flushOutput();

            $deadline = microtime(true) + 25;

            while (microtime(true) < $deadline) {
                if (connection_aborted()) {
                    break;
                }

                $messages = ChatMessage::query()
                    ->where('conversation_id', $conversation->id)
                    ->where('id', '>', $lastId)
                    ->orderBy('id')
                    ->limit(50)
                    ->get();

                foreach ($messages as $message) {
                    $lastId = max($lastId, (int) $message->id);
                    echo 'id: ' . $message->id . "\n";
                    echo "event: message\n";
                    echo 'data: ' . json_encode($message->toPayload(), JSON_UNESCAPED_UNICODE) . "\n\n";
                }

                if ($messages->isNotEmpty()) {
                    $this->chat->markRead($conversation, $reader);
                }

                echo ": ping\n\n";
                $this->flushOutput();
                sleep(2);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    private function flushOutput(): void
    {
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @ob_flush();
        flush();
    }
}

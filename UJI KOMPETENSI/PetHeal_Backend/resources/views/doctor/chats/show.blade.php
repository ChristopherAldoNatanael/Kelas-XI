@extends('layouts.admin')

@section('title', 'Pesan — ' . ($conversation->owner?->name ?? 'Pemilik'))
@section('header', 'Pesan Pemilik')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ route('doctor.chats.index') }}" class="admin-btn-ghost !px-2.5 !py-2" aria-label="Kembali ke kotak masuk">
                <span class="material-symbols-outlined text-[20px]" aria-hidden="true">arrow_back</span>
            </a>
            <div class="flex h-11 w-11 flex-shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary/10 text-sm font-bold text-primary ring-2 ring-white dark:ring-slate-900">
                @if($conversation->owner?->photo_url)
                    <img alt="" src="{{ $conversation->owner->photo_url }}" alt="Foto {{ $conversation->owner->name }}" class="h-full w-full object-cover">
                @else
                    {{ mb_strtoupper(mb_substr($conversation->owner?->name ?? 'P', 0, 1)) }}
                @endif
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-slate-400">Percakapan dengan</p>
                <h1 class="text-lg font-bold text-slate-900 dark:text-white">{{ $conversation->owner?->name ?? 'Pemilik' }}</h1>
            </div>
        </div>
        @if($conversation->booking_id)
            <a href="{{ route('doctor.bookings.show', $conversation->booking_id) }}" class="admin-btn-secondary !py-2 text-xs">
                Buka booking
            </a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_300px]">
        <x-admin.panel flush>
            <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3.5 dark:border-slate-800">
                <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center overflow-hidden rounded-xl bg-primary/10 text-sm font-bold text-primary">
                    @if($conversation->pet?->photo_url)
                        <img alt="" src="{{ $conversation->pet->photo_url }}" alt="" class="h-full w-full object-cover">
                    @else
                        {{ mb_strtoupper(mb_substr($conversation->pet?->name ?? 'P', 0, 1)) }}
                    @endif
                </div>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $conversation->pet?->name ?? 'Hewan' }}</p>
                    <p class="truncate text-[11px] text-slate-500 dark:text-slate-400">
                        {{ $conversation->pet?->species ?? '' }}
                        @if($conversation->clinic?->name) · {{ $conversation->clinic->name }} @endif
                    </p>
                </div>
                <span class="ml-auto inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                    Terhubung langsung
                </span>
            </div>

            <div id="chat-thread"
                 class="h-[min(62vh,560px)] space-y-3 overflow-y-auto bg-slate-50/60 px-5 py-5 dark:bg-slate-950/30"
                 data-last-id="{{ $messages->last()?->id ?? 0 }}"
                 data-poll-url="{{ route('doctor.chats.poll', $conversation->id) }}"
                 aria-live="polite">
                @forelse($messages as $message)
                    @php $fromDoctor = $message->sender_role === 'doctor'; @endphp
                    <div class="flex {{ $fromDoctor ? 'justify-end' : 'justify-start' }}" data-message-id="{{ $message->id }}">
                        <div class="max-w-[85%] sm:max-w-[72%]">
                            <div class="rounded-2xl px-4 py-2.5 text-sm leading-relaxed whitespace-pre-line break-words shadow-sm
                                {{ $fromDoctor
                                    ? 'rounded-br-md bg-emerald-600 text-white'
                                    : 'rounded-bl-md border border-slate-200 bg-white text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200' }}">
                                {{ $message->body }}
                            </div>
                            <p class="chat-message-meta mt-1 text-[10px] text-slate-400 {{ $fromDoctor ? 'text-right' : '' }}">
                                {{ $fromDoctor ? 'Anda' : ($conversation->owner?->name ?? 'Pemilik') }}
                                · {{ $message->created_at?->translatedFormat('d M · H:i') }}
                            </p>
                        </div>
                    </div>
                @empty
                    <div id="chat-empty" class="flex h-full flex-col items-center justify-center text-center">
                        <span class="material-symbols-outlined text-3xl text-slate-300 dark:text-slate-600" aria-hidden="true">chat_bubble</span>
                        <p class="mt-2 text-sm font-semibold text-slate-600 dark:text-slate-300">Belum ada pesan.</p>
                        <p class="mt-1 max-w-xs text-xs text-slate-500 dark:text-slate-400">Balas dengan tenang dan jelas. Pemilik menerima pesan di aplikasi.</p>
                    </div>
                @endforelse
            </div>

            <form id="chat-form" method="POST" action="{{ route('doctor.chats.messages', $conversation->id) }}"
                  class="border-t border-slate-100 px-4 py-3 dark:border-slate-800">
                @csrf
                <div class="flex items-end gap-2">
                    <label for="chat-body" class="sr-only">Tulis pesan</label>
                    <textarea id="chat-body" name="body" rows="1" maxlength="2000" required
                              placeholder="Tulis pesan untuk pemilik…"
                              class="admin-input min-h-[44px] max-h-32 flex-1 resize-none !py-2.5"></textarea>
                    <button id="chat-send" type="submit" class="admin-btn-primary !px-4 !py-2.5" aria-label="Kirim pesan">
                        <span class="material-symbols-outlined text-[19px]" aria-hidden="true">send</span>
                    </button>
                </div>
                <p id="chat-error" class="mt-2 hidden text-xs font-medium text-rose-600" role="alert"></p>
                <p class="mt-1.5 text-[10px] text-slate-400">Pesan tersimpan sebagai bagian dari riwayat komunikasi klinik. Jangan kirim data yang tidak perlu.</p>
            </form>
        </x-admin.panel>

        <div class="space-y-4">
            <x-admin.panel title="Konteks" subtitle="Data yang dibutuhkan untuk menjawab">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Pemilik</dt>
                        <dd class="mt-0.5 font-medium text-slate-800 dark:text-slate-200">{{ $conversation->owner?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Hewan</dt>
                        <dd class="mt-0.5 font-medium text-slate-800 dark:text-slate-200">
                            {{ $conversation->pet?->name ?? '—' }}
                            <span class="font-normal text-slate-500">· {{ $conversation->pet?->species ?? '' }}</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Klinik</dt>
                        <dd class="mt-0.5 font-medium text-slate-800 dark:text-slate-200">{{ $conversation->clinic?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Booking</dt>
                        <dd class="mt-0.5 text-slate-600 dark:text-slate-300">
                            @if($conversation->booking_id)
                                <a href="{{ route('doctor.bookings.show', $conversation->booking_id) }}" class="font-semibold text-primary hover:underline">Lihat detail kunjungan</a>
                            @else
                                Percakapan umum
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-admin.panel>

            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-relaxed text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
                <p class="font-bold">Batasi isi pesan</p>
                <p class="mt-1">Jangan mengirim diagnosis lengkap, hasil laboratorium mentah, atau data pembayaran lewat chat. Arahkan pemilik ke rekam medis dan tagihan di aplikasi.</p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const thread = document.getElementById('chat-thread');
    const form = document.getElementById('chat-form');
    const body = document.getElementById('chat-body');
    const send = document.getElementById('chat-send');
    const error = document.getElementById('chat-error');
    const pollUrl = thread.dataset.pollUrl;
    let lastId = Number(thread.dataset.lastId || 0);
    let activePoll = null;
    let sendInFlight = false;
    let stopped = false;
    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    const nearBottom = () => thread.scrollHeight - thread.scrollTop - thread.clientHeight < 120;
    const scrollToBottom = () => { thread.scrollTop = thread.scrollHeight; };

    if (nearBottom()) scrollToBottom();

    function appendMessage(message) {
        if (!message || !message.id || thread.querySelector('[data-message-id="' + message.id + '"]')) return;
        const empty = document.getElementById('chat-empty');
        if (empty) empty.remove();

        const fromDoctor = message.sender_role === 'doctor';
        const row = document.createElement('div');
        row.className = 'flex ' + (fromDoctor ? 'justify-end' : 'justify-start');
        row.dataset.messageId = message.id;
        row.dataset.senderRole = message.sender_role || '';

        const wrap = document.createElement('div');
        wrap.className = 'max-w-[85%] sm:max-w-[72%]';

        const bubble = document.createElement('div');
        bubble.className = 'rounded-2xl px-4 py-2.5 text-sm leading-relaxed whitespace-pre-line break-words shadow-sm ' +
            (fromDoctor
                ? 'rounded-br-md bg-emerald-600 text-white'
                : 'rounded-bl-md border border-slate-200 bg-white text-slate-700');
        bubble.textContent = message.body || '';

        const meta = document.createElement('p');
        meta.className = 'chat-message-meta mt-1 text-[10px] text-slate-400' + (fromDoctor ? ' text-right' : '');
        meta.textContent = (fromDoctor ? 'Anda' : @json($conversation->owner?->name ?? 'Pemilik')) +
            ' · ' + (message.created_at ? new Date(message.created_at).toLocaleString('id-ID', {day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit'}) : '');

        wrap.appendChild(bubble);
        wrap.appendChild(meta);
        row.appendChild(wrap);
        thread.appendChild(row);

        if (nearBottom()) scrollToBottom();
        lastId = Math.max(lastId, Number(message.id));

        // Pesan baru sudah ditandai dibaca di server oleh long-poll, jadi
        // lencana sidebar (chat-badge.js) perlu diminta menyegarkan angka
        // otoritatif — tidak cukup menebak dari penghitung lokal.
        window.dispatchEvent(new CustomEvent('petheal:chat-sync'));
    }

    /**
     * Long-poll: request menunggu maksimal ~0,9 detik di server dan langsung
     * kembali saat ada pesan baru. Tidak menahan worker 25 detik seperti SSE,
     * jadi halaman dokter tetap responsif di server satu-worker.
     */
    /**
     * Tanda baca hanya pada pesan terakhir milik dokter. Memakai jam baca
     * sebenarnya dari server, bukan waktu pesan.
     */
    function updateReadReceipt(state) {
        if (!state || !state.last_message_id) return;

        const rows = thread.querySelectorAll('[data-sender-role="doctor"]');
        const lastRow = rows[rows.length - 1];
        if (!lastRow || lastRow.dataset.messageId !== String(state.last_message_id)) return;

        const meta = lastRow.querySelector('.chat-message-meta');
        if (!meta) return;

        let receipt = meta.querySelector('.chat-read-receipt');
        if (!receipt) {
            receipt = document.createElement('span');
            receipt.className = 'chat-read-receipt ml-1 font-semibold';
            meta.appendChild(receipt);
        }

        if (state.read) {
            receipt.textContent = '✓✓ Dibaca' + (state.peer_read_at ? ' · ' + new Date(state.peer_read_at).toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit'}) : '');
            receipt.className = 'chat-read-receipt ml-1 font-semibold text-emerald-600 dark:text-emerald-400';
        } else {
            receipt.textContent = '✓ Terkirim';
            receipt.className = 'chat-read-receipt ml-1 text-slate-400';
        }
    }

    async function pollLoop() {
        while (!stopped) {
            if (document.hidden) {
                await wait(1200);
                continue;
            }
            if (sendInFlight) {
                await wait(100);
                continue;
            }

            const controller = new AbortController();
            activePoll = controller;
            try {
                const response = await fetch(pollUrl + '?after_id=' + encodeURIComponent(lastId), {
                    headers: { 'Accept': 'application/json' },
                    signal: controller.signal,
                    cache: 'no-store',
                });
                if (!response.ok) throw new Error('poll');
                const payload = await response.json();
                const messages = payload?.data?.messages || [];
                messages.forEach(appendMessage);
                updateReadReceipt(payload?.data?.read_state);
            } catch (err) {
                if (err.name === 'AbortError') continue;
                await wait(900);
            } finally {
                if (activePoll === controller) activePoll = null;
            }
        }
    }
    pollLoop();

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const text = body.value.trim();
        if (!text) return;

        sendInFlight = true;
        activePoll?.abort();
        send.disabled = true;
        error.classList.add('hidden');
        const original = body.value;
        body.value = '';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ body: text }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(data.message || 'Pesan gagal dikirim.');
            appendMessage(data.data);
            scrollToBottom();
        } catch (err) {
            body.value = original;
            error.textContent = err.message || 'Pesan gagal dikirim. Coba lagi.';
            error.classList.remove('hidden');
        } finally {
            sendInFlight = false;
            send.disabled = false;
            body.focus();
        }
    });

    body.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });
})();
</script>
@endpush

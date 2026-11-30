<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Notification;
use App\Models\PrivacyRequest;
use App\Models\ProductOrder;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Notifikasi internal untuk staf klinik.
 *
 * Sebelum ini, FCM hanya dikirim ke pemilik hewan; staf tidak pernah tahu ada
 * booking, pembayaran, permintaan layanan, atau permintaan PDP baru kecuali
 * membuka menunya (audit P1-10, N-3, O-2). Fungsi di sini menulis baris pada
 * tabel `notifications` yang sudah ada (kolom user_id, clinic_id, title, body,
 * type, data, read_at) — tidak ada tabel baru, jadi tidak ada migrasi tambahan.
 *
 * Penting untuk performa: satu event = SATU query insert massal untuk semua
 * staf klinik, bukan satu query per orang. Pelaku aksi tidak menerima
 * notifikasi atas pekerjaannya sendiri.
 */
class AdminNotificationService
{
    /** Jenis yang dipakai JS untuk memilih ikon. */
    public const TYPE_BOOKING = 'booking';

    public const TYPE_PAYMENT = 'payment';

    public const TYPE_SERVICE_REQUEST = 'service_request';

    public const TYPE_PRIVACY = 'privacy';

    public const TYPE_PET_SHOP = 'pet_shop';

    public const TYPE_STAFF = 'staff';

    public const TYPE_SYSTEM = 'system';

    /**
     * Kirim notifikasi ke semua staf aktif di satu klinik.
     *
     * @param  array<string,mixed>  $data  mis. ['url' => '...', 'booking_id' => 12]
     */
    public function notifyClinicStaff(
        ?int $clinicId,
        string $title,
        string $body,
        string $type = self::TYPE_SYSTEM,
        array $data = [],
        ?int $exceptUserId = null
    ): int {
        if (!$clinicId) {
            return 0;
        }

        $recipients = User::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('role', ['clinic_admin', 'admin'])
            ->whereNull('disabled_at')
            ->when($exceptUserId, fn ($query) => $query->whereKeyNot($exceptUserId))
            ->pluck('id');

        if ($recipients->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = $recipients->map(fn ($userId) => [
            'user_id' => $userId,
            'clinic_id' => $clinicId,
            'title' => mb_substr($title, 0, 160),
            'body' => mb_substr($body, 0, 500),
            'type' => $type,
            'data' => $data === [] ? null : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::table('notifications')->insert($rows);

        return count($rows);
    }

    /** Booking baru dibuat (dari aplikasi, walk-in, atau panel admin). */
    public function bookingCreated(Booking $booking): void
    {        // Load penuh, bukan kolom terpilih: relasi yang sudah dimuat parsial
        // oleh pemanggil (mis. `pet:id,name`) tidak boleh ditimpa model tanpa
        // `user_id`, karena pemanggil berikutnya bisa membaca null.
        $booking->loadMissing(['pet', 'user', 'doctor']);

        $pet = $booking->pet?->name ?? 'Hewan';
        $owner = $booking->user?->name ?? 'Pemilik';
        $doctor = $booking->doctor?->name ?? 'dokter';
        $when = $booking->booking_date
            ? \Carbon\Carbon::parse($booking->booking_date)->translatedFormat('d M') . ' ' . $booking->booking_time
            : '';

        $this->notifyClinicStaff(
            $booking->clinic_id,
            'Booking baru · ' . $pet,
            trim("{$owner} memesan {$pet} dengan {$doctor} ({$when}). Konfirmasi agar pasien mendapat kepastian."),
            self::TYPE_BOOKING,
            [
                'url' => $booking->getKey() ? route('admin.bookings.show', $booking->getKey()) : null,
                'booking_id' => $booking->getKey(),
            ],
            auth()->id()
        );
    }

    /** Pembayaran masuk (online/offline) untuk sebuah booking. */
    public function bookingPaid(Booking $booking, string $status): void
    {
        $booking->loadMissing(['pet']);

        $label = $status === 'paid' ? 'lunas' : ($status === 'dp_paid' ? 'DP diterima' : 'pembayaran sebagian');

        $this->notifyClinicStaff(
            $booking->clinic_id,
            'Pembayaran ' . $label . ' · ' . ($booking->pet?->name ?? 'Booking #' . $booking->id),
            'Booking #' . $booking->id . ' menerima pembayaran '
                . 'Rp ' . number_format((float) $booking->paid_amount, 0, ',', '.')
                . '. Sisa tagihan Rp ' . number_format((float) $booking->remaining_amount, 0, ',', '.') . '.',
            self::TYPE_PAYMENT,
            [
                'url' => route('admin.bookings.show', $booking->getKey()) . '#pembayaran',
                'booking_id' => $booking->getKey(),
            ],
            auth()->id()
        );
    }

    /** Notifikasi untuk satu akun dokter (portal dokter). */
    public function notifyDoctor(
        ?int $clinicId,
        ?int $doctorUserId,
        string $title,
        string $body,
        string $type = self::TYPE_SYSTEM,
        array $data = []
    ): int {
        if (!$clinicId || !$doctorUserId) {
            return 0;
        }

        Notification::create([
            'user_id' => $doctorUserId,
            'clinic_id' => $clinicId,
            'title' => mb_substr($title, 0, 160),
            'body' => mb_substr($body, 0, 500),
            'type' => $type,
            // Model punya cast `data => array`; kirim array, jangan string JSON
            // (string akan di-encode dua kali sehingga `data['url']` hilang).
            'data' => $data === [] ? null : $data,
            'read_at' => null,
        ]);

        return 1;
    }

    /**
     * Booking baru untuk dokter yang ditugaskan.
     *
     * Dipisah dari `bookingCreated` karena tautan tujuannya berbeda
     * (/doctor/bookings/{id}) dan hanya satu dokter yang perlu tahu.
     */
    public function bookingAssignedToDoctor(Booking $booking): void
    {
        $booking->loadMissing(['pet', 'user', 'doctor.user']);

        $doctorUserId = $booking->doctor?->user_id;

        if (!$doctorUserId) {
            return;
        }

        $pet = $booking->pet?->name ?? 'Hewan';
        $owner = $booking->user?->name ?? 'Pemilik';
        $when = $booking->booking_date
            ? \Carbon\Carbon::parse($booking->booking_date)->translatedFormat('d M') . ' ' . substr((string) $booking->booking_time, 0, 5)
            : '';

        $this->notifyDoctor(
            $booking->clinic_id,
            $doctorUserId,
            'Booking baru · ' . $pet,
            trim("{$owner} memesan {$pet} ({$when}). Konfirmasi atau pindahkan jadwal bila perlu."),
            self::TYPE_BOOKING,
            [
                'url' => $booking->getKey() ? route('doctor.bookings.show', $booking->getKey()) : null,
                'booking_id' => $booking->getKey(),
            ]
        );
    }

    /** Pesan baru dari pemilik hewan untuk dokter. */
    public function chatMessageForDoctor(\App\Models\ChatConversation $conversation, \App\Models\ChatMessage $message): void
    {
        if ($message->sender_role !== \App\Models\ChatMessage::ROLE_OWNER) {
            return;
        }

        $conversation->loadMissing(['owner', 'pet', 'doctor.user']);

        $doctorUserId = $conversation->doctor?->user_id;

        if (!$doctorUserId) {
            return;
        }

        $owner = $conversation->owner?->name ?? 'Pemilik';
        $pet = $conversation->pet?->name ?? 'hewan';

        $this->notifyDoctor(
            $conversation->clinic_id,
            $doctorUserId,
            'Pesan baru · ' . $owner,
            mb_substr(trim($pet . ': ' . (string) $message->body), 0, 180),
            self::TYPE_SYSTEM,
            ['url' => route('doctor.chats.show', $conversation->getKey())]
        );
    }

    /** Permintaan layanan yang ditugaskan ke dokter. */
    public function serviceRequestForDoctor(ServiceRequest $serviceRequest): void
    {
        $serviceRequest->loadMissing(['pet', 'user', 'doctor.user']);

        $doctorUserId = $serviceRequest->doctor?->user_id;

        if (!$doctorUserId) {
            return;
        }

        $this->notifyDoctor(
            $serviceRequest->clinic_id,
            $doctorUserId,
            'Permintaan layanan · ' . ($serviceRequest->pet?->name ?? 'Hewan'),
            'Pemilik meminta evaluasi medis. Buka untuk melihat keluhan dan lampiran.',
            self::TYPE_SERVICE_REQUEST,
            ['url' => route('doctor.service-requests.show', $serviceRequest->getKey())]
        );
    }

    /** Permintaan layanan baru dari pemilik hewan. */
    public function serviceRequested(ServiceRequest $serviceRequest): void
    {
        $this->notifyClinicStaff(
            $serviceRequest->clinic_id,
            'Permintaan layanan baru',
            'Ada pengajuan layanan yang menunggu pemeriksaan admin/dokter.',
            self::TYPE_SERVICE_REQUEST,
            [
                'url' => route('admin.service-requests.show', $serviceRequest->getKey()),
                'service_request_id' => $serviceRequest->getKey(),
            ],
            auth()->id()
        );
    }

    /** Permintaan privasi (UU PDP) baru. */
    public function privacyRequested(PrivacyRequest $privacyRequest): void
    {
        $this->notifyClinicStaff(
            $privacyRequest->clinic_id,
            'Permintaan privasi baru',
            'Permintaan data pribadi harus diverifikasi dan ditanggapi sebelum tenggat.',
            self::TYPE_PRIVACY,
            [
                'url' => route('admin.privacy-requests.show', $privacyRequest->getKey()),
                'privacy_request_id' => $privacyRequest->getKey(),
            ],
            auth()->id()
        );
    }

    /** Pesanan Pet Shop baru (online). */
    public function petShopOrdered(ProductOrder $order): void
    {
        $this->notifyClinicStaff(
            $order->clinic_id,
            'Pesanan Pet Shop baru',
            'Pesanan #' . $order->id . ' masuk dan perlu disiapkan atau diverifikasi pembayarannya.',
            self::TYPE_PET_SHOP,
            [
                'url' => route('admin.pet-shop.orders.show', $order->getKey()),
                'order_id' => $order->getKey(),
            ],
            auth()->id()
        );
    }

    public function unreadCount(User $user): int
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->when($user->clinic_id, fn ($query) => $query->where('clinic_id', $user->clinic_id))
            ->count();
    }

    /** @return array<int,array<string,mixed>> */
    public function feed(User $user, int $limit = 8): array
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->when($user->clinic_id, fn ($query) => $query->where('clinic_id', $user->clinic_id))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Notification $notification) => [
                'id' => $notification->id,
                'title' => $notification->title,
                'body' => $notification->body,
                'type' => $notification->type,
                'url' => $notification->data['url'] ?? null,
                'time' => $notification->created_at?->diffForHumans(short: true),
                'created_at' => $notification->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /** Tandai satu notifikasi milik pengguna sebagai dibaca. */
    public function markRead(User $user, int $id): bool
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->whereKey($id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]) > 0;
    }

    public function markAllRead(User $user): int
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->when($user->clinic_id, fn ($query) => $query->where('clinic_id', $user->clinic_id))
            ->update(['read_at' => now()]);
    }
}

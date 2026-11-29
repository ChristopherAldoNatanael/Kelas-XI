# Chat Dokter Real-Time

Status: 29 November 2026  
Platform: Android (pemilik) + portal dokter web  
Mekanisme aktif: **long-poll** (request pendek yang kembali segera saat ada pesan).

---

## 1. Keputusan desain

- **Long-poll, bukan WebSocket/SSE untuk klien.** Server menahan satu request
  maksimal ~0,9 detik, memeriksa pesan setiap 250 ms, dan langsung membalas
  begitu ada pesan baru. Latensi yang dirasakan biasanya **0,2–0,9 detik**.
- **Kenapa bukan SSE lagi.** SSE menahan worker PHP 25 detik. Pada server
  pembangunan satu worker (`php artisan serve`), ini membuat kirim pesan,
  pindah halaman, dan tab lain terasa macet. Long-poll tidak menahan koneksi
  panjang sehingga web dokter tetap responsif.
- **Pesan selalu tersimpan di database.** Tidak ada pesan yang hanya hidup di
  perangkat.
- **Satu percakapan = satu pemilik + satu dokter + satu hewan.** Bila dimulai
  dari booking, `booking_id` disimpan.
- **Pemilik memulai dari detail booking.** Ini memberi konteks hewan dan
  kunjungan.
- **Dokter membalas dari portal web.**
- **Pengasuh tidak diberi akses.**
- **Tanpa lampiran.** Foto/dokumen tetap lewat Permintaan Layanan agar ada
  alur persetujuan dan penyimpanan yang benar.

---

## 2. Alur

### Pemilik (Android)

1. **Booking → Detail booking → Chat dokter di aplikasi**.
2. `POST /api/chat/conversations` membuat atau memakai percakapan.
3. Layar memuat 100 pesan terakhir (lama di atas, baru di bawah).
4. Long-poll berjalan otomatis selama layar terbuka.
5. Saat mengirim, long-poll dibatalkan dulu agar POST tidak mengantre,
   lalu long-poll dimulai lagi.
6. Daftar percakapan ada di **Profil → Pesan dokter**.

### Dokter (web)

1. Sidebar **Praktik → Pesan Pemilik** (`/doctor/chats`).
2. Kotak masuk menampilkan pemilik, hewan, cuplikan pesan, dan belum dibaca.
3. Membuka percakapan menandai dibaca.
4. Long-poll berjalan selama tab terlihat; saat tab disembunyikan, poll
   melambat agar tidak membebani server.
5. Kirim balasan lewat fetch; long-poll yang sedang berjalan dibatalkan dulu.
6. **Urutan pesan: lama di atas, terbaru di bawah.** Container scroll ke bawah
   saat pesan baru masuk hanya bila pengguna sedang berada dekat bawah.

---

## 3. Realtime

### Server

`Api\ChatController::poll` dan `Doctor\DoctorChatController::poll`

- Request maksimal ~0,9 detik.
- Query `id > after_id`, urut naik, batas 50 pesan per balasan.
- Begitu ada pesan, response langsung dikirim.
- Penanda baca diperbarui setelah pesan terkirim.
- Jika tidak ada pesan, response kosong setelah ~0,9 detik; klien langsung
  meminta lagi.

Endpoint SSE lama (`/chat/stream`, `/doctor/chats/{id}/stream`) masih ada
untuk kompatibilitas, tetapi **bukan jalur yang dipakai klien**. Jangan
menambah fitur baru di sana.

### Android

`ChatRepository.pollMessages` + `ChatConversationViewModel.startPolling`

- Loop berjalan hanya selama layar chat terbuka dan Activity terlihat
  (`ON_START`/`ON_STOP`); di background tidak ada request.
- Tidak ada SSE, token stream, atau reconnect 25 detik.
- Saat mengirim pesan, loop dihentikan sementara lalu dilanjutkan.
- Pesan duplikat disaring berdasarkan `id`.
- Pesan diurutkan berdasarkan `id`; terbaru selalu di bawah.

### Web

`resources/views/doctor/chats/show.blade.php`

- `fetch` long-poll berulang, `AbortController` untuk menghentikan request
  saat mengirim.
- Tab tersembunyi → jeda 1,2 detik, tidak ada polling agresif.
- Saat mengirim, request poll yang sedang berjalan di-abort agar balasan
  tidak mengantre di belakang long-poll.
- Pesan ditambahkan dengan `textContent`, bukan `innerHTML` (aman XSS).
- Tidak memakai EventSource lagi.

---

## 3a. Foto profil dan tanda dibaca

- Chat list Android menampilkan **foto dokter** (bukan foto hewan). Bila dokter
  belum punya foto, tampil huruf awal nama.
- Chat list web dokter menampilkan **foto pemilik hewan**.
- Pesan terakhir milik sendiri menampilkan:
  - `✓ Terkirim` bila lawan bicara belum membaca;
  - `✓✓ Dibaca · HH:mm` bila sudah dibaca, memakai `peer_read_at` dari server.
- Baca dicatat saat lawan membuka percakapan atau long-poll menerima pesan.
- Tanda baca diperbarui lewat `read_state` pada long-poll, tanpa reload.
- Long-poll memakai penanda versi di cache. Database hanya dibaca sekali di awal
  dan sekali lagi saat ada pesan baru, bukan setiap 250 ms.
- Jumlah belum dibaca di chat list dihitung dengan `withCount`, bukan query per
  baris.
- Di ruang chat Android, tanda baca muncul di bawah pesan terakhir milik
  pemilik. Di web, tanda baca muncul di meta pesan terakhir milik dokter.
- Jam baca adalah waktu baca sebenarnya, bukan waktu pesan dikirim.

Field percakapan:

```json
{
  "last_message_read": true,
  "peer_last_read_message_id": 31,
  "peer_read_at": "2026-11-29T20:17:00+07:00"
}
```

`read_state` pada long-poll:

```json
{
  "last_message_id": 31,
  "peer_last_read_message_id": 31,
  "peer_read_at": "2026-11-29T20:17:00+07:00",
  "read": true
}
```

Kolom database: `owner_read_at`, `doctor_read_at`.

---

## 4. API Android

Semua di bawah `auth:sanctum`.

| Method | Path | Fungsi |
|---|---|---|
| GET | `/api/chat/conversations` | Daftar percakapan pemilik |
| POST | `/api/chat/conversations` | Mulai/pakai percakapan |
| GET | `/api/chat/conversations/{id}/messages` | Riwayat + `after_id` |
| GET | `/api/chat/conversations/{id}/poll` | Long-poll pesan baru |
| POST | `/api/chat/conversations/{id}/messages` | Kirim pesan |

`POST /api/chat/conversations`:

```json
{ "doctor_id": 12, "pet_id": 1700, "booking_id": 693 }
```

`booking_id` opsional. Bila diisi, server memastikan booking milik pemilik,
dokter, dan hewan yang sama.

Respons long-poll:

```json
{
  "success": true,
  "data": {
    "messages": [
      {
        "id": 31,
        "conversation_id": 4,
        "sender_role": "doctor",
        "body": "Bawa kontrol minggu ini ya.",
        "created_at": "2026-11-29T20:15:00+07:00"
      }
    ],
    "last_id": 31
  }
}
```

### Keamanan

- Pemilik hanya mencari percakapan `owner_id = user login`.
- Dokter hanya mencari `doctor_id = user->doctor->id` **dan** `clinic_id`
  yang sama.
- `sender_role` ditentukan server, bukan client.
- Notifikasi hanya berisi nama dokter/hewan, bukan isi pesan atau diagnosis.
- Tabel chat tidak menyimpan data pembayaran.

---

## 5. File

Backend:

- `database/migrations/2026_11_29_160000_create_chat_tables.php`
- `app/Models/ChatConversation.php`, `app/Models/ChatMessage.php`
- `app/Services/ChatService.php`
- `app/Http/Controllers/Api/ChatController.php` (`index`, `start`, `messages`,
  `poll`, `send`)
- `app/Http/Controllers/Doctor/DoctorChatController.php` (`index`, `show`,
  `poll`, `send`)
- `app/Http/Controllers/ChatSseController.php` (jalur lama, dipertahankan)
- `app/Services/FCMService.php` (`sendChatMessage`)
- `routes/api.php`, `routes/web.php`
- `resources/views/doctor/chats/index.blade.php`
- `resources/views/doctor/chats/show.blade.php`
- `resources/views/layouts/admin.blade.php` (nav “Pesan Pemilik”)

Android:

- `data/model/ChatModels.kt`
- `data/remote/ApiService.kt`
- `data/repository/ChatRepository.kt`
- `ui/screens/chat/ChatListViewModel.kt`, `ChatListScreen.kt`
- `ui/screens/chat/ChatConversationViewModel.kt`,
  `ChatConversationScreen.kt`
- `ui/navigation/Screen.kt`, `PetHealNavHost.kt`
- `ui/screens/profile/ProfileScreen.kt`
- `ui/screens/booking/BookingsScreen.kt`
- `ui/screens/notification/NotificationsScreen.kt`
- `service/PetHealFirebaseService.kt`, `MainActivity.kt` (tap notifikasi chat)

Tes:

- `tests/Feature/ChatConversationTest.php` — 7 tes:
  - mulai percakapan + kirim pesan;
  - balasan dokter dihitung belum dibaca;
  - pemilik lain tidak bisa membuka/mengirim;
  - token stream lama hanya untuk percakapan sendiri;
  - inbox + ruang chat portal dokter dirender;
  - long-poll mengembalikan pesan setelah cursor;
  - tanda dibaca + jam baca muncul untuk pemilik setelah dokter membuka chat.

---

## 6. Deployment

Long-poll tidak membutuhkan konfigurasi nginx khusus dan tidak menahan worker
lama. Namun:

- Pastikan PHP-FPM punya worker cukup untuk jumlah dokter/klien aktif.
  Satu request long-poll memakai satu worker maksimal 0,9 detik.
- Jangan menaikkan batas 0,9 detik tanpa memantau worker; lebih baik tetap
  pendek dan biarkan klien meminta lagi.
- Jalankan `php artisan migrate` untuk tabel chat.
- `php artisan config:cache` setelah mengubah konfigurasi.

Blok nginx SSE lama boleh dipertahankan, tetapi tidak dipakai klien baru.

---

## 7. Uji manual

1. Login pemilik Android → Booking → Detail → **Chat dokter**.
2. Kirim pesan; harus muncul di kanan bawah.
3. Login dokter web → **Pesan Pemilik**; buka percakapan yang sama.
4. Balas dari web; pesan harus muncul di Android dalam <1 detik tanpa reload.
5. Kirim dari Android; pesan harus muncul di web dalam <1 detik tanpa reload.
6. Pastikan pesan lama tetap di atas dan pesan terbaru di bawah.
7. Scroll ke atas untuk membaca riwayat; pesan baru tidak boleh memaksa
   scroll ke bawah saat pengguna sedang membaca pesan lama.
8. Tutup aplikasi lalu buka lagi: riwayat tetap ada.
9. Login akun pemilik lain: percakapan tidak terlihat, URL langsung 404.
10. Buka tab lain di portal dokter saat chat terbuka: halaman lain harus tetap
    responsif.

---

## 8. Batas yang tidak boleh dilanggar

- Jangan mengganti long-poll dengan SSE 25 detik lagi tanpa mengukur dampak
  worker. Itu penyebab utama web terasa macet di server satu-worker.
- Jangan menambahkan `sender_role` dari client.
- Jangan membuka chat untuk pengasuh.
- Jangan menaruh isi pesan medis di notifikasi.
- Jangan menghapus pesan secara permanen; riwayat komunikasi klinik adalah
  bagian audit.
- Jangan menambahkan lampiran chat tanpa alur penyimpanan, pemindaian, dan
  persetujuan yang setara Permintaan Layanan.
- Jangan membalik urutan pesan web. Lama di atas, baru di bawah.

---

## 9. Sisa pekerjaan yang disarankan

- WebSocket/Reverb bila jumlah dokter online besar dan latensi <100 ms wajib.
  Long-poll sekarang dipilih karena tidak menambah server realtime dan tetap
  responsif pada server satu-worker.
- Indikator “dokter online” hanya jika ada heartbeat nyata; jangan status palsu.
- Lampiran chat bila produk menyetujui, lewat storage privat dan batas ukuran.
- Pencarian pesan lama dan arsip percakapan.
- Kebijakan retensi pesan yang selaras dengan retensi rekam medis.

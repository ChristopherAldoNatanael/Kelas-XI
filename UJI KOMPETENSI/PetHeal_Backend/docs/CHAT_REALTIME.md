# Lencana Pesan Pemilik (Sidebar Dokter) & Mekanisme Real-Time

Dokumen ini menjelaskan cara kerja lencana belum-dibaca pada menu
**Pesan Pemilik** di portal dokter, alasan teknis pemilihan mekanisme, dan
batas keamanannya. Baca ini sebelum mengubah siapa pun yang menyentuh
`doctor.chats.*`.

## 1. Ringkasan

| Bagian | Berkas |
| --- | --- |
| Angka otoritatif | `GET doctor/chats/unread-count` → `Doctor\DoctorChatController::unreadTotal` |
| Penanda dibaca | `App\Services\ChatService::markRead()` (dipakai `show()`, `poll()`, `send()`) |
| Tampilan | `resources/views/layouts/admin.blade.php` (`[data-chat-nav]`, `[data-chat-badge]`) |
| Perilaku klien | `resources/js/admin/chat-badge.js` (`initDoctorChatBadge`) |
| Gaya | `.sidebar-badge` di `resources/css/app.css` |
| Long-poll pesan | `DoctorChatController::poll` + `resources/views/doctor/chats/show.blade.php` |

## 2. Kenapa polling, bukan WebSocket

Proyek ini **tidak** memakai Laravel Broadcasting, Reverb, Pusher, atau Echo
(tidak ada `config/broadcasting.php`, tidak ada `routes/channels.php`, tidak
ada `BROADCAST_CONNECTION`). Menambah layanan realtime baru berarti menambah
proses/jasa yang harus hidup terus — bertentangan dengan batasan proyek
(100% gratis, satu worker di lokal).

Karena itu:

1. **Angka** diambil lewat satu endpoint JSON agregat (bukan per percakapan).
   Query-nya memakai indeks yang sudah ada: `chat_conversations_doctor_inbox`
   dan `chat_messages_conversation_cursor`.
2. **Pesan** di halaman percakapan tetap memakai long-poll yang sudah ada
   (`~0,9 detik` per request), jadi percakapan terasa realtime tanpa WebSocket.
3. **Lencana** disegarkan:
   - tiap 15 detik saat tab terlihat,
   - saat tab kembali aktif (`visibilitychange`), `pageshow`, `focus`,
   - saat koneksi pulih (`online`),
   - saat halaman percakapan memberi sinyal `petheal:chat-sync` setelah pesan
     baru tampil (pesan itu juga sudah ditandai dibaca di server),
   - saat tab lain mengabarkan perubahan lewat `BroadcastChannel`
     (`petheal-doctor-chat`).

Konsekuensi jujur: **bukan** push murni. Jeda maksimum lencana pada tab yang
sedang terlihat adalah 15 detik; pada tab yang sedang tidak terlihat klien
berhenti bertanya ke server (hemat CPU/baterai) dan menyegarkan diri begitu
tab dibuka lagi.

## 3. Aturan angka (jangan dilanggar)

- Angka **selalu** hasil hitung server. Klien tidak menaikkan/menurunkan
  penghitung sendiri; stale state diperbaiki oleh request berikutnya.
- Hanya pesan dengan `sender_role != 'doctor'` yang dihitung. Pesan dokter
  sendiri tidak pernah masuk hitungan.
- Pembatasan data: `chat_conversations.doctor_id = users.doctor.id` **dan**
  `chat_conversations.clinic_id = doctor.clinic_id`. Satu dokter tidak bisa
  melihat angka dokter lain; percakapan klinik lain tidak ikut dihitung.
- Menandai dibaca hanya lewat `ChatService::markRead()` supaya daftar
  percakapan, long-poll, dan lencana memakai definisi "dibaca" yang sama
  (`*_last_read_message_id`).
- Angka `0` menyembunyikan lencana; di atas `99` ditampilkan `99+`.
- `aria-label` lencana memakai katalog bahasa (`doctor.chat_unread_badge`,
  `id` + `en`) sehingga pembaca layar membacakan jumlahnya. Saat sidebar
  diciutkan, lencana disembunyikan dan diganti titik kecil
  (`.nav-link.has-unread::after`) agar tidak menutupi ikon.

## 4. Verifikasi

```bash
# Butuh sesi dokter (cookie). Angka harus sama dengan hitungan manual:
curl -s http://127.0.0.1:8000/doctor/chats/unread-count \
  -H 'Accept: application/json' -b cookies.txt
# {"success":true,"unread":3,"conversations":[{"id":12,"unread":3}],...}

php vendor/bin/phpunit --filter=DoctorChatUnreadBadgeTest
```

Test yang menjaga: `tests/Feature/DoctorChatUnreadBadgeTest.php`
(7 test) — pesan pemilik dihitung, pesan dokter tidak, lintas percakapan,
turun setelah percakapan dibuka, isolasi dokter & klinik, markup sidebar.

## 5. Kalau nanti menambah WebSocket

Boleh, asal aturan berikut tetap:

1. Endpoint `doctor.chats.unread-count` tetap ada sebagai sumber kebenaran
   (dipakai saat reconnect, refresh, dan uji).
2. Channel privat harus mengotorisasi `doctor_id` pemilik sesi, bukan hanya
   `clinic_id`.
3. Event hanya boleh membawa sinyal "ada perubahan", lalu klien mengambil
   angka dari endpoint — jangan mengirim angka final lewat broadcast yang bisa
   datang tidak berurutan.

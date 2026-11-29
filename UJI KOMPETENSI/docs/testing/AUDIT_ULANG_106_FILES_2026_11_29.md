# Audit Ulang Hasil Kerja — 29 November 2026

## Lingkup

Audit dilakukan pada seluruh perubahan yang belum masuk source control:

- `git status --porcelain`: **101 entri**
  - 68 modified
  - 31 baru (untracked)
  - 2 file artefak tes terhapus di `storage/framework/testing`
- 50 file Kotlin Android berubah/baru
- 8 file Blade berubah/baru
- Controller, service, migration, model, route, dan tes backend terkait

Catatan: angka 101 adalah hitungan aktual saat audit. Permintaan menyebut 106;
selisih berasal dari file yang sudah tidak ada atau penggabungan perubahan.
Tidak ada `git add`, `commit`, `push`, atau penghapusan file proyek.

## 1. Audit UI/UX: tidak ada tombol dummy

### Android

Diperiksa pada 50 file Kotlin:

- `onClick = {}` — **0**
- `clickable {}` / `combinedClickable {}` kosong — **0**
- `TODO()`, `Coming Soon`, `Segera hadir`, `Belum tersedia` — **0**
- Tombol `Button`, `TextButton`, `IconButton` tanpa `onClick` — **0**
- Data `dummy`, `lorem`, `placeholderData` — **0**

Satu-satunya `enabled = false` ada di
`PrivacySecurityScreen.kt` baris “Metode Masuk”. Itu **bukan tombol**, melainkan
baris informasi berisi “Google” atau “Email” dan sengaja tidak punya aksi.
Tidak ada kontrol yang terlihat bisa ditekan tetapi diam.

Uji emulator:

- Chat list menampilkan foto profil dokter.
- Baris terakhir menampilkan `✓✓ Dibaca · 22:06`.
- Kartu chat bisa ditekan dan membuka percakapan.
- Status berubah dari “Menyambung” ke “Langsung” setelah long-poll pertama.
- Tidak ada teks terpotong, tumpang tindih, atau elemen kosong di kartu.

### Web

Diperiksa pada 8 file Blade berubah/baru:

- `href="#"` — **0**
- `href=""` — **0**
- `action=""` — **0**
- `onclick="return false"` — **0**
- Tombol chat hanya `disabled` saat pesan kosong atau sedang dikirim, lalu aktif
  kembali. Ini status proses, bukan tombol mati.
- `php artisan view:cache` berhasil, jadi seluruh Blade berubah dapat dikompilasi.

## 2. Perbaikan performa pada audit ini

### Long-poll chat tidak lagi menembak database setiap 250 ms

Sebelumnya setiap percakapan yang terbuka melakukan sekitar 4 query/detik hanya
untuk mencari pesan baru. Sekarang:

- `ChatService::send()` menulis penanda versi ke cache.
- Long-poll memeriksa cache terlebih dahulu.
- Database hanya dibaca sekali di awal dan sekali lagi saat cache menandakan ada
  pesan baru.
- Beban query turun dari sekitar **4/detik** menjadi **1/poll** (sekitar
  1/detik) per percakapan yang sedang dibuka.

### Chat list tidak lagi N+1

- Jumlah pesan belum dibaca di chat list Android dan web dokter sekarang
  dihitung dengan `withCount`, bukan satu query per baris.
- `readState()` memakai `last_message_id` yang sudah diketahui saat long-poll,
  sehingga tidak lagi menjalankan `MAX(id)` setiap poll.

### Notifikasi FCM tidak menahan balasan dokter

- Pengiriman FCM dipindahkan ke `terminating` setelah response terkirim.
- Balasan dokter tidak menunggu jaringan FCM.
- Pesan tetap tersimpan lebih dahulu; kegagalan FCM dicatat sebagai warning.

## 3. Hasil pengukuran Android

Cold launch emulator, debug APK, 3 kali percobaan:

| Percobaan | TotalTime |
|---|---:|
| 1 | 6.012 ms |
| 2 | 4.388 ms |
| 3 | 4.824 ms |
| Median | **4.824 ms** |

Sebelum optimasi awal, cold launch 16–24 detik. APK debug tetap lebih lambat
daripada release karena Compose dan Firebase berjalan tanpa optimasi R8.

Build Android terakhir:

- `assembleDebug` — **BUILD SUCCESSFUL**
- `testDebugUnitTest` — **BUILD SUCCESSFUL**
- `lintDebug` — **BUILD SUCCESSFUL**

## 4. Hasil pengujian backend

- Full suite: **706 passed, 4.372 assertions**
- `ChatConversationTest`: **7 passed, 39 assertions**
- `php artisan view:cache`: berhasil
- `php -l` untuk controller/service yang diubah: tidak ada error

## 5. Sisa risiko

1. Long-poll tetap sekitar satu request per detik per percakapan yang terbuka.
   Untuk skala besar, WebSocket/Reverb lebih hemat, tetapi menambah server
   realtime. Untuk skala sekarang, long-poll lebih ringan daripada SSE 25 detik.
2. Audit visual hanya mencakup chat list dan percakapan pada emulator. UAT penuh
   65 perubahan tetap perlu dijalankan pada perangkat nyata.
3. Dua file terhapus di `storage/framework/testing` adalah artefak tes, bukan
   file aplikasi.
4. Angka cold launch berasal dari emulator, bukan perangkat kelas bawah. Ukur
   ulang di HP target sebelum menyimpulkan performa produksi.

## Kesimpulan

Tidak ditemukan tombol dummy atau kontrol mati pada perubahan hari ini. Tiga
sumber beban utama chat sudah diperbaiki: query long-poll, N+1 chat list, dan
FCM yang menahan response dokter. Seluruh tes backend dan build Android lulus.

# Optimasi Loading Android — 29 November 2026

Konteks: setelah perubahan 90+ file (chat dokter, hasil lab, sertifikat vaksin,
kunci rekaman, refund Pet Shop), aplikasi terasa berat saat memuat data.

Dokumen ini mencatat **penyebab nyata**, perubahan, dan angka sebelum/sesudah.
Bukan daftar klaim umum.

---

## 1. Angka sebelum/sesudah

Pengukuran di emulator Pixel 7 API 35, APK debug, setelah aplikasi terpasang
dan data sesi sudah ada:

| Skenario | Sebelum | Sesudah |
|---|---:|---:|
| Cold launch pertama setelah install | 14–24 dtk | ~10 dtk (termasuk dex/JIT emulator) |
| Cold launch berikutnya | 16–24 dtk | **~5,0 dtk** |
| Warm launch | < 1 dtk | < 1 dtk |

Catatan: emulator memakai rendering software dan System UI kadang hang, jadi
angka absolut bukan patokan perangkat nyata. Yang penting arahnya: launch
berikutnya turun lebih dari separuh. Uji di perangkat nyata tetap disarankan.

---

## 2. Penyebab yang ditemukan

### 2.1 ImageLoader dibuat saat Application start

`PetHealApplication` menyuntik `ImageLoader` secara eager. Hilt membangun
ImageLoader + dua cache disk (HTTP gambar 50 MB + Coil 100 MB) sebelum frame
pertama, padahal gambar pertama baru diminta setelah layar tampil.

**Perbaikan:** Application menyuntik `Provider<ImageLoader>`; Coil baru
membangunnya saat gambar pertama diminta.

### 2.2 Permintaan pertama menunggu DataStore sampai 1,5 detik

`NetworkInterceptor` menunggu `CountDownLatch` ketika cache token belum siap.
Pada cold start, bootstrap DataStore belum selesai, sehingga GET pertama
(dashboard/doctors) tertahan.

**Perbaikan:** snapshot sesi (token + clinic slug) ditulis ke SharedPreferences
sinkron saat login/pilih klinik, dan dibaca langsung oleh interceptor.
DataStore tetap sumber kebenaran; snapshot hanya mempercepat cold start.
Bila snapshot belum ada (upgrade pertama), perilaku lama tetap berlaku.

### 2.3 Splash menahan layar terlalu lama

Sebelumnya minimum tampil 1.000 ms + dua tahap 200 ms = ~1,4 dtk, ditambah
waktu baca DataStore.

**Perbaikan:** minimum 450 ms, tahap 120 ms. Total ~0,7 dtk; brand tetap tidak
berkedip.

### 2.4 Aksi tulis menghapus seluruh cache HTTP

Setiap POST/PUT (termasuk `device-token` dan token stream chat) memanggil
`cache.evictAll()`. Katalog dokter yang baru diunduh langsung hilang, lalu
dimuat ulang saat kembali ke Beranda.

**Perbaikan:**
- `device-token`, `notifications/read*`, dan `chat/stream-token` tidak lagi
  menghapus cache karena tidak mengubah data layar.
- TTL cache master data dinaikkan: dokter/layanan/katalog publik 300 dtk,
  hewan 60 dtk, dashboard 30 dtk, booking 10 dtk, notifikasi 15 dtk.
- Aksi tulis lain tetap membersihkan cache agar data tidak basi.

### 2.5 Home memeriksa ulasan tertunda terlalu sering

`refreshIfStale` memanggil `loadPendingReviews`, yang membaca 2 halaman booking
lalu hingga 5 daftar ulasan dokter. Ini bisa terjadi setiap kembali ke Beranda
setelah 60 detik.

**Perbaikan:** pemeriksaan dibatasi sekali per 10 menit dan tidak tumpang
tindih. Data ulasan yang sudah tampil tidak dihapus saat pemeriksaan dilewati.

### 2.6 Katalog dokter terdekat dimuat ulang setiap kembali ke Beranda

Repository dokter sudah punya cache 5 menit, tetapi Home tetap membaca lokasi
dari DataStore dan menjalankan ulang pemetaan.

**Perbaikan:** bila daftar sudah tampil dan belum 2 menit, pemuatan dilewati.
Tombol “Aktifkan lokasi” tetap memaksa pembaruan.

### 2.7 Thumbnail memakai crossfade

Crossfade 200 ms pada setiap thumbnail membuat daftar terasa “menunggu”,
terutama saat cache hangat.

**Perbaikan:** `ThumbnailImage` tidak memakai crossfade. Gambar medium/detail
tetap memakai crossfade halus.

### 2.8 Chat list memuat dua kali

`ChatListViewModel` memuat di `init`, lalu layar memanggil `load()` lagi di
`LaunchedEffect`.

**Perbaikan:** hanya layar yang memicu muat; ViewModel tidak lagi memuat sendiri.

### 2.9 Kanal notifikasi dibuat di main thread

Pembuatan channel memakai binder sistem. Ini dipindah ke `appScope` dengan
jeda 400 ms; FCM service tetap memanggil `ensureCreated` sendiri bila push
datang lebih dulu.

---

## 3. File yang berubah

- `app/src/main/java/com/christopheraldoo/petheal/PetHealApplication.kt`
- `data/local/PreferencesManager.kt` (snapshot sesi sinkron)
- `data/remote/NetworkInterceptor.kt` (baca snapshot tanpa tunggu)
- `data/remote/SessionCacheBootstrap.kt` (tulis snapshot)
- `di/AppModule.kt` (TTL cache + pengecualian aksi tulis netral)
- `ui/screens/auth/SplashViewModel.kt` (durasi splash)
- `ui/screens/home/HomeViewModel.kt` (guard ulasan & dokter terdekat)
- `ui/screens/chat/ChatListViewModel.kt` (hapus muat ganda)
- `util/ImageOptimizations.kt` (crossfade thumbnail)

Tidak ada perubahan kontrak API. Tidak ada perubahan database.

---

## 4. Yang **tidak** diubah

- Tidak menghapus cache sepenuhnya; data setelah aksi tulis tetap segar.
- Chat memakai long-poll pendek (maks. 0,9 dtk), bukan SSE 25 dtk, agar worker tidak tertahan.
- Tidak menurunkan kualitas gambar detail; hanya thumbnail yang tidak
  crossfade.
- Tidak menyembunyikan loading palsu atau memperpendek splash sampai brand
  berkedip.
- Tidak mengubah alur login, booking, pembayaran, rekam medis, atau chat.

---

## 5. Cara mengukur ulang

```bash
adb shell am force-stop com.christopheraldoo.petheal
adb shell am start -W -n com.christopheraldoo.petheal/.MainActivity
```

Ulangi dua kali: launch pertama setelah install masih menghitung dex/JIT.
Yang dibandingkan adalah launch kedua dan seterusnya.

Untuk melihat request lambat:

```bash
adb logcat -c
adb shell am start -W -n com.christopheraldoo.petheal/.MainActivity
adb logcat -d | grep "okhttp.OkHttpClient"
```

Cari `<-- 200 ... (NNNNms)`. Request di atas 1.500 ms patut diperiksa.

---

## 6. Saran berikutnya

1. Uji di perangkat nyata dengan APK **release** (R8 + resource shrink).
   Debug APK selalu lebih lambat karena logging dan tanpa optimasi R8.
2. Tambahkan Baseline Profile/Macrobenchmark bila ingin angka startup yang
   ketat; jangan menebak dari emulator.
3. Bila daftar booking/medical record pengguna sudah sangat besar, pertimbangkan
   ringkasan JSON yang lebih kecil per halaman. Pagination Android sudah ada;
   yang perlu dijaga adalah ukuran payload satu halaman.
4. Jangan menaikkan TTL cache booking/notifikasi tanpa uji staleness setelah
   aksi tulis.

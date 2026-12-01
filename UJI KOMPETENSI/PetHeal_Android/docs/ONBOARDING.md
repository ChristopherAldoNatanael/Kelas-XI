# ONBOARDING.md — Alur perkenalan 5 langkah

Tampil **sekali** saat aplikasi pertama kali dibuka. Disimpan lewat
`PreferencesManager.setOnboardingSeen()`; setelah "Lewati" atau "Mulai Sekarang",
`NavGate` langsung membuka layar Login.

Kode:

| Berkas | Isi |
|---|---|
| `ui/screens/auth/OnboardingScreen.kt` | Kerangka layar: header, isi per halaman, footer, progres langkah |
| `ui/screens/auth/OnboardingArtwork.kt` | Ilustrasi + mockup UI yang digambar dengan Compose |
| `res/values/strings.xml` | Seluruh teks (`onboarding_*`) |

## Isi tiap langkah

| # | Eyebrow | Judul | Ilustrasi |
|---|---|---|---|
| 1 | Selamat datang | Satu aplikasi untuk seluruh **kesehatan hewan** Anda | Diagram hub: logo + 4 satelit (Klinik, Booking, Rekam, Chat) |
| 2 | Temukan klinik | Temukan **klinik & dokter** terdekat | Kartu klinik: rating, jarak, dokter, estimasi biaya, "Bandingkan harga" |
| 3 | Pesan jadwal | Pesan jadwal dalam **hitungan detik** | Kalender + slot jam + dokter + tombol konfirmasi |
| 4 | Simpan riwayat | Riwayat kesehatan **selalu tersimpan** | Linimasa rekam medis + grafik berat badan |
| 5 | Tetap terhubung | Tetap terhubung, **tanpa lupa**. | Chat dokter + pengingat vaksin + produk Petshop |

## Keputusan desain

- **Ilustrasi digambar, bukan foto jaringan.** Sebelumnya layar memuat 3 foto stok
  dari URL eksternal; saat offline muncul kotak kosong + ikon pengganti. Sekarang
  semua ilustrasi dibuat dari `Box`/`Canvas`, jadi selalu tampil dan ikut warna brand.
- **Satu bahasa visual.** Halaman 2–5 memakai bingkai "layar aplikasi" yang sama
  (`AppFrame`) sehingga terlihat satu keluarga; halaman 1 memakai diagram hub
  karena belum ada layar aplikasi yang perlu ditunjukkan.
- **Animasi masuk berjenjang.** Satu `Animatable` per halaman menggerakkan 5 elemen
  (ilustrasi → eyebrow → judul → deskripsi → chip) dengan jeda 0,11. Tidak ada
  animasi per elemen yang saling bertabrakan, dan hanya berjalan sekali per halaman.
- **Parallax antarhalaman.** `AnimatedContent` menggeser konten baru sepertiga lebih
  lambat dari konten lama (arah mengikuti maju/mundur), sehingga terasa seperti
  halaman yang benar-benar berpindah.
- **Progres tersegmentasi.** 5 blok di kanan teks "Langkah N dari 5"; angka langkah
  hanya ada di footer supaya tidak bertabrakan dengan label eyebrow.
- **Tanpa gradien dekoratif.** Glow radial tipis hanya di belakang ilustrasi; tombol,
  header, dan kartu tetap satu warna solid sesuai `docs/UI_CONVENTIONS.md`.
- **Aksesibilitas.** "Lewati", tombol kembali, dan CTA minimal 48dp; ikon navigasi
  punya `contentDescription`; teks memakai `strings.xml`.

## Verifikasi

```bash
cd PetHeal_Android && ./gradlew assembleDebug
adb install -r app/build/outputs/apk/debug/app-debug.apk
adb shell pm clear com.christopheraldoo.petheal   # agar onboarding muncul lagi
adb shell am start -n com.christopheraldoo.petheal/.MainActivity
```

Tangkapan layar: `docs/screenshots/onboarding/01–05.png`,
ringkasan `00-overview.png`, versi siap presentasi `00-presentasi.png`.

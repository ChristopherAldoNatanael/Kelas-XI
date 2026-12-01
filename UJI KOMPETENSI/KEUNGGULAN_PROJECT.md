# KEUNGGULAN PROJECT — PetHeal

> Versi **mudah dihafal**. Kalimat pendek, satu ide per baris.
> Angka dan klaim tetap diambil dari kode di repo ini.

---

## 1. Hafalkan ini dulu (5 detik)

> **PetHeal menyambung HP pemilik hewan dengan meja kerja klinik.**
> Satu data. Dua sisi. Banyak klinik.

Kalau lupa semuanya, tiga kalimat ini cukup:

1. **Bukan cuma booking.** Sampai rekam medis, obat, lab, dan bayar.
2. **Satu APK, banyak klinik.** Branding ikut klinik, tanpa build ulang.
3. **Aman bawaan.** Tenant tidak jelas → akses ditolak, bukan bocor.

---

## 2. Tiga angka yang wajib hafal

| Angka | Artinya |
|---|---|
| **1 APK** | Satu aplikasi untuk semua klinik |
| **120 endpoint** | Kontrak API yang dibekukan dan diuji |
| **755 tes** | Pembuktian otomatis, bukan klaim |

Angka pendukung (boleh dilihat, tidak wajib hafal):

| Aspek | Angka |
|---|---|
| Android | 63.368 baris Kotlin, 35 layar, 21 repository |
| Backend | Laravel 12, 26 controller API, 85 model, 126 migrasi |
| Kode total | ±190.000 baris |
| Teks UI | 152 string resource (bukan hardcode) |
| Pembatas request | 19 rate limiter |
| Dokumentasi | 16 dokumen teknis + 6 laporan audit |

---

## 3. Kenapa saya memilih project ini

**Tiga kata: nyata, dalam, terasa.**

- **Nyata** — saya lihat sendiri di klinik, bukan asumsi.
- **Dalam** — ada uang, data medis, dan aturan. Bukan CRUD biasa.
- **Terasa** — kalau jalan, ada klinik yang benar-benar terbantu.

### 3.1 Lima hal yang saya lihat di klinik

1. Jadwal ditulis di buku. Dikonfirmasi ulang lewat telepon.
2. Riwayat vaksin ditanya balik ke pemilik.
3. DP tunai, sisa bayar dicatat di kertas.
4. Hasil lab dikirim sebagai foto WhatsApp. Lalu hilang.
5. Hewan dibawa keluarga lain? Tidak ada akses riwayat.

**Kesimpulan saya:**
Masalahnya bukan kurang aplikasi booking.
Masalahnya **data terpotong** di antara orang, meja, dan kertas.

### 3.2 Kenapa hewan, bukan toko online

- **Saya penggunanya.** Saya tahu mana yang mengganggu.
- **Domainnya punya aturan.** Rekam medis ada versi, konsen, audit.
- **Dua audiensnya beda.** Pemilik butuh 3 ketukan. Admin butuh tabel.

### 3.3 Kenapa tetap saya buat, padahal sudah ada aplikasi sejenis

Yang sudah ada menyelesaikan **potongan berbeda**:

| Sudah ada di pasar | Masih kosong | Saya isi |
|---|---|---|
| Booking dokter | Operasional klinik | Keduanya, satu data |
| Web admin klinik | Aplikasi pemilik | Android + web, satu data |
| Katalog produk | DP, pelunasan, refund | Rantai bayar penuh |
| Satu brand | Banyak klinik | Multi-tenant + branding dinamis |

Jadi bukan "membuat ulang". Ini **menutup celah di antaranya**.

### 3.4 Ide yang saya tolak (dan alasannya)

| Ide | Alasan ditolak |
|---|---|
| Booking dokter umum | Pesaing besar, teknis sempit, banyak API pihak ketiga |
| Toko online | Padat. Nilainya di marketing, bukan rekayasa |
| Absensi / payroll | Datanya dangkal. Tidak ada proses lintas peran |
| Kasir (POS) | Selesai cepat. Setelah transaksi, ceritanya berhenti |
| **PetHeal** | Alur panjang, 4 peran + caregiver, ada uang, ada data medis |

**Kalimat hafalan:** *"Saya tidak cari yang cepat selesai. Saya cari yang punya cerita panjang."*

---

## 4. Beda dengan aplikasi lain di luar sana

### 4.1 Rumus 1–2–3

- **1 APK** — satu aplikasi untuk semua klinik.
- **2 sisi** — pemilik hewan dan klinik, satu data.
- **3 jaminan** — aman tenant, uang tuntas, rekam medis ber-audit.

### 4.2 Posisi pasar

| Kategori | Kuat di | Lemah di |
|---|---|---|
| App booking hewan | Cari dokter, promo | Tidak sentuh operasional klinik |
| SaaS klinik (PIMS) | Rekam medis, stok | Mahal per klinik, web-only |
| App petshop lokal | Katalog produk | Booking & rekam medis terpisah |

**PetHeal ada di irisan yang jarang diisi:** pemilik dan klinik, satu data.

### 4.3 Beda arsitektur (ini yang tidak terlihat saat demo)

| Hal | Umumnya | PetHeal |
|---|---|---|
| Distribusi | 1 app per klinik | **1 APK** untuk semua |
| Branding | Hardcode | Dari API (nama, logo, warna) |
| Isolasi data | Filter di UI | Scope server **fail-closed** |
| Kontrak API | Ikut UI | **Dibekukan + diuji** |
| Status uang | "Sudah bayar" | DP → lunas → refund, **monoton** |
| Rekam medis | Teks bebas | Versi, amandemen, audit |
| Jejak perubahan | Tidak ada | `audit_logs` + status history |
| Notifikasi | Satu channel | Per kategori + deep link |

### 4.4 Sebelum vs sesudah (ilustrasi alur)

| Situasi | Tanpa sistem | Dengan PetHeal |
|---|---|---|
| Mau periksa | Telepon, tulis di buku | Pilih klinik → dokter → jam |
| Konfirmasi | Telepon ulang | Status + notifikasi |
| Bayar | Tunai, DP di kertas | Snap / DP, sisa tercatat |
| Vaksin | Ditanya ke pemilik | Terbaca di rekam medis |
| Hasil lab | Foto WhatsApp | Tersimpan permanen |
| Kontrol ulang | Sering terlewat | Pengingat otomatis |
| Dibawa keluarga | Tidak ada akses | Akses caregiver |

### 4.5 Yang tidak kelihatan di demo

Tujuh hal ini yang paling banyak makan waktu:

1. **Isolasi tenant** — klinik A tidak boleh baca klinik B.
2. **Uang monoton** — webhook telat tidak boleh membatalkan lunas.
3. **Anti double-booking** — dua orang, satu slot, satu detik.
4. **Sesi 401** — keluar sesi, tapi jangan hapus proses login.
5. **Ketukan dobel** — dua layar menumpuk → `NavGate` 400 ms.
6. **Data basi** — booking baru harus muncul di semua layar.
7. **Error 500** — jangan bocorkan stack trace ke klien.

---

## 5. Lima pembeda utama (paling sering ditanya)

| # | Keyword | Satu kalimat |
|---|---|---|
| 1 | **Satu APK** | Klinik baru tidak perlu aplikasi baru |
| 2 | **Satu data** | Booking di HP langsung jadi kerjaan klinik |
| 3 | **Aman bawaan** | Tenant tidak jelas = akses ditolak |
| 4 | **Uang tuntas** | DP, pelunasan, sisa, refund — bukan cuma "bayar" |
| 5 | **Bukti, bukan klaim** | 755 tes dan dokumen fase |

**Cara hafal:** **A–D–A–U–B**
**A**PK · **D**ata · **A**man · **U**ang · **B**ukti

---

## 6. Dua belas keunggulan teknis (versi ringkas)

Satu baris per poin. Kalau ditanya, tambah satu detail bukti.

1. **Satu APK, banyak klinik** — branding dari API (`ClinicTheme.kt`).
2. **Isolasi fail-closed** — tenant kosong = ditolak (`applyClinicScope`).
3. **Rekam medis ber-audit** — versi, amandemen, snapshot kredensial.
4. **Bayar lengkap** — DP, sisa, refund, riwayat status.
5. **Anti double-booking** — kunci transaksi (`lockForUpdate`).
6. **Kontrak API beku** — envelope seragam, UI bisa paralel.
7. **19 rate limiter** — endpoint sensitif tidak berbagi kuota.
8. **Sesi tahan jaringan buruk** — 401 menutup sesi, retry sekali.
9. **Data segar lintas layar** — `BookingRefreshManager`.
10. **UI system, bukan layar lepas** — token warna, sentuh 48dp, 152 string.
11. **Tanpa library chart** — grafik berat pakai `Canvas`.
12. **Notifikasi paham konteks** — per kategori + `petheal://open/...`.

---

## 7. Keunggulan untuk pengguna (tanpa istilah teknis)

Enam kalimat, semuanya bisa dipakai saat demo:

1. **Bahasanya bahasa klinik**, bukan bahasa developer.
2. **Onboarding 5 langkah** menjelaskan aplikasi sekali di awal.
3. **Branding milik klinik** — nama, logo, warna ikut klinik.
4. **Satu hewan bisa diakses keluarga** lewat fitur caregiver.
5. **Status ditulis manusiawi** — "menunggu pembayaran", bukan kode.
6. **Internet buruk tidak bikin layar putih.** Ada skeleton dan coba lagi.

---

## 8. Bukti: satu baris, satu perintah

| Klaim | Cara buktikan |
|---|---|
| Tenant aman | `php artisan test --filter=TenantIsolation` |
| API stabil | `php artisan test --filter=ApiContract` |
| Alur lintas modul | `php artisan test --filter=Integration` |
| Matriks keamanan | `php artisan test --filter=SecurityMatrix` |
| Aplikasi jalan | `cd PetHeal_Android && ./gradlew assembleDebug` |
| UI konsisten | `docs/UI_CONVENTIONS.md` |
| Onboarding baru | `docs/ONBOARDING.md` + `docs/screenshots/onboarding/` |

**Angka bukti terakhir:** 97/97 pengujian integrasi hijau, build debug berhasil.

**Aturan yang saya pegang** (tertulis di `UIUX_ROADMAP.md`):
tidak ada data palsu di UI · tidak ada tombol tanpa aksi · tidak ada flow setengah jadi.

---

## 9. Jujur soal kekurangan

Tujuh poin, satu baris masing-masing:

1. **Belum ada telemedicine video.** Chat masih polling token.
2. **Belum ada tagihan langganan.** Multi-klinik jalan, billing belum.
3. **Database bersama**, bukan per klinik. Batasnya terdokumentasi.
4. **Light mode saja.** Keputusan desain, bukan bug.
5. **Belum diuji pengguna nyata** dalam skala besar.
6. **i18n admin masih campur** Indonesia/Inggris.
7. **Demo pakai ngrok.** Produksi butuh domain tetap.

**Kalimat hafalan:** *"Yang belum selesai saya tulis, bukan saya sembunyikan."*

---

## 10. Untuk siapa ini bernilai

| Pihak | Untungnya |
|---|---|
| Pemilik hewan | Satu app: booking, rekam medis, vaksin, chat, belanja |
| Klinik kecil | Naik dari buku ke sistem, tanpa beli server |
| Dokter | Riwayat pasien terbaca sebelum periksa |
| Pemilik multi-klinik | Satu dashboard untuk banyak cabang |
| Penilai | Bukti mobile + backend + keamanan + UX + dokumentasi |

---

## 11. Elevator pitch — tiga versi

**Versi 10 detik (sapa orang):**
> "PetHeal: satu aplikasi untuk booking, rekam medis, dan belanja hewan —
> dipakai banyak klinik sekaligus."

**Versi 30 detik (presentasi):**
> "PetHeal menyambung HP pemilik hewan dengan meja kerja klinik.
> Pemilik booking dan lihat riwayat. Klinik kelola jadwal, rekam medis, obat,
> lab, dan pembayaran. Semuanya satu data, dalam satu APK untuk banyak klinik."

**Versi 60 detik (wawancara):**
> "Kebanyakan aplikasi hewan berhenti di booking. PetHeal lanjut sampai rekam
> medis yang bisa diaudit, resep dan stok obat, lab, dan pembayaran DP.
> Dibangun dengan Kotlin Compose, Laravel, dan MySQL: ±190 ribu baris kode,
> 120 endpoint dengan kontrak yang dibekukan, dan 755 tes otomatis.
> Yang paling sulit bukan UI, tapi isolasi data antar klinik dan kebenaran
> status pembayaran — dua hal yang tidak terlihat saat demo, tapi fatal kalau
> salah. Itu sebabnya saya pilih pendekatan aman bawaan: tenant tidak jelas,
> akses ditolak."

---

## 12. Kartu hafalan (tanya–jawab)

| Pertanyaan | Jawaban singkat |
|---|---|
| Apa itu PetHeal? | Sistem kesehatan hewan: app pemilik + web klinik, satu data |
| Bedanya? | Bukan cuma booking. Sampai rekam medis, obat, lab, bayar |
| Kenapa satu APK? | Klinik baru tidak perlu rilis app baru |
| Bagaimana data aman? | `clinic_id` + scope server fail-closed |
| Bagian tersulit? | Isolasi tenant & status pembayaran monoton |
| Buktinya apa? | 755 tes, 97/97 integrasi hijau, build sukses |
| Kenapa hewan? | Saya penggunanya; domainnya dalam; dampaknya terasa |
| Kalau klinik baru? | Tambah data klinik, tanpa ubah kode |
| Yang belum ada? | Telemedicine video, billing langganan |
| Selanjutnya apa? | Uji klinik nyata → billing → telemedicine |

---

## 13. Kalau hanya boleh hafal satu slide

**Lima baris ini:**

1. **Masalah:** data klinik terpotong di buku, kertas, dan chat.
2. **Solusi:** satu data untuk pemilik hewan dan klinik.
3. **Pembeda:** 1 APK, banyak klinik; aman bawaan; uang tuntas.
4. **Bukti:** 120 endpoint, 755 tes, 97/97 hijau.
5. **Arah:** uji klinik nyata → langganan → telemedicine.

**Cara latihan (3 hari):**
Hari 1: hafal bagian 1, 2, 13. Hari 2: bagian 3, 5, 11.
Hari 3: bagian 12 tanpa melihat teks.

---

## 14. Referensi cepat

- `PetHeal_Backend/docs/PROJECT_CONTEXT.md` — stack & status tenant
- `PetHeal_Backend/docs/TENANCY_RULES.md` — batas data antar klinik
- `PetHeal_Backend/docs/API_CONTRACT.md` — aturan API
- `PetHeal_Backend/docs/UIUX_ROADMAP.md` — 5 fase + backlog
- `PetHeal_Android/docs/UI_CONVENTIONS.md` — warna, ukuran, state
- `PetHeal_Android/docs/ONBOARDING.md` — alur perkenalan (baru)
- `APPLICATION_AUDIT_REPORT.md` — audit independen

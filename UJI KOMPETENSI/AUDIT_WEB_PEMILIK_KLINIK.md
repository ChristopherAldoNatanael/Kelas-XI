# AUDIT WEB PEMILIK KLINIK (clinic_admin) — PetHeal

**Tanggal audit:** 29 November 2026
**Sudut pandang:** pemilik / admin klinik (`role = clinic_admin`). Super admin dan dokter **sengaja dikeluarkan** dari penilaian flow, kecuali disebut sebagai ketergantungan (dependency).
**Mode:** audit baca-saja. **Tidak ada satu file kode pun yang diubah.**
**Status akhir:** daftar temuan + rekomendasi perbaikan (belum dieksekusi).

---

## 0. Ringkasan cepat

| Area | Nilai | Catatan singkat |
|---|---|---|
| Web awal (landing `/`) | **6/10** | Kelihatan rapi dan jujur, tapi CTA utama untuk calon pemilik klinik tidak jelas, dan halaman ini **membocorkan kredensial super admin**. |
| Login | **5/10** | Login jalan (remember-me, throttle 5/menit), **tetapi tidak ada "Lupa kata sandi"**. Pemilik yang lupa sandi terkunci permanen. |
| Registrasi & persetujuan klinik | **4/10** | Form 3 langkah + OTP sudah bagus, tetapi setelah submit **flow-nya putus**: tidak ada notifikasi ke pemilik klinik saat disetujui (jalur "gabung klinik"), tidak ada status yang bisa dicek dari halaman login, dan klinik langsung tayang di aplikasi sebelum siap. |
| Onboarding hari pertama | **2/10** | Tidak ada checklist/panduan. Klinik baru = dashboard nol, tanpa satu pun arahan "isi ini dulu". |
| Operasional harian (booking, antrian, walk-in) | **5/10** | Fondasi transaksi kuat, tetapi resepsionis **tidak bisa membuat booking terjadwal atau memindahkan jadwal** dari web; tidak ada notifikasi masuk ke staf. |
| Klinis (rekam medis, ruang klinis) | **6/10** | Modul dalam dan lengkap, tetapi booking bisa "Selesai" tanpa rekam medis, dan pemilik klinik bisa mem-void rekam medis tanpa penjaga legal hold. |
| Keuangan (pembayaran, refund, Midtrans) | **5/10** | Halaman pembayaran bagus, tetapi status "Midtrans belum diatur" **tidak pernah diberitahukan** di luar halaman pengaturan. |
| Tim / staf | **1/10** | **Tidak ada manajemen staf sama sekali.** Tambah/berhentikan admin hanya bisa lewat super admin. |
| Pet Shop | **6/10** | Alur pesanan/pickup/laporan ada, tetapi kesiapan pembayaran online tidak terlihat oleh pemilik klinik. |
| Audit & kepatuhan | **5/10** | Log audit ada, **tanpa filter/tanggal/pengguna/ekspor** sehingga tidak praktis dipakai. |

**Kesimpulan satu paragraf.**
Rangka teknisnya sudah kuat: 28 URL admin yang saya buka sebagai `clinic_admin` (27 halaman merespons 200, 1 redirect lama yang memang disengaja) semuanya tanpa error, scoping `clinic_id` konsisten, dan hampir semua modul punya aksi (bukan halaman pajangan). Masalahnya bukan pada "apakah halamannya ada", melainkan pada **tiga sambungan yang hilang**: (1) sambungan **akun** — pemilik tidak bisa memulihkan sandi dan tidak bisa mengelola stafnya sendiri; (2) sambungan **informasi** — tidak ada satu pun kanal yang memberi tahu staf klinik bahwa ada booking/pembayaran/permintaan baru, dan status kesiapan klinik (Midtrans, izin, jam buka) tidak pernah ditagih; (3) sambungan **kesiapan** — klinik langsung aktif di aplikasi sebelum punya dokter, layanan, dan izin, tanpa onboarding yang memandu.

---

## 1. Metode & bukti

### 1.1 Yang benar-benar dilakukan

1. **Membaca kode** dari titik masuk sampai modul: `routes/web.php`, `app/Http/Controllers/Admin/*`, `app/Http/Middleware/AdminAuth.php`, `resources/views/welcome.blade.php`, `resources/views/admin/auth/*`, `resources/views/layouts/admin.blade.php`, `resources/views/admin/**`.
2. **Login nyata sebagai clinic_admin** (`petheal.klinik@gmail.com`, klinik `Klinik PetHeal Pusat`, `clinic_id = 1`) lewat HTTP, lalu **membuka 28 URL** yang muncul di sidebar dan sub-tabnya.
3. **Membaca state database** (read-only, via tinker) untuk membuktikan klaim: jumlah dokter/layanan/booking, status Midtrans, kelengkapan profil klinik.
4. **Membandingkan klaim halaman publik** dengan kenyataan kode (mis. "diverifikasi < 24 jam", "server demo menyala", kredensial demo).

### 1.2 Hasil crawl (bukti halaman hidup)

Semua 200, tidak ada exception (`Whoops`/`SQLSTATE` = 0):

```
200 /admin                    200 /admin/queue            200 /admin/walk-ins
200 /admin/service-requests   200 /admin/users            200 /admin/bookings
200 /admin/schedule           200 /admin/doctors          200 /admin/services
200 /admin/medicines          200 /admin/medicines/expiry 200 /admin/medicines/mutations
200 /admin/medical-records    200 /admin/clinical         200 /admin/privacy-requests
200 /admin/payments           200 /admin/pet-shop         200 /admin/pet-shop/products
200 /admin/pet-shop/orders    200 /admin/pet-shop/pickups 200 /admin/pet-shop/pickups/history
200 /admin/pet-shop/sales     200 /admin/audit-logs       200 /admin/payment-settings
200 /admin/settings?tab=akun  200 /admin/settings?tab=keamanan
200 /admin/settings?tab=klinik
302 /admin/clinic-profile  ->  /admin/settings?tab=klinik   (redirect legacy, benar)
```

State klinik yang dipakai sebagai sampel:

```
clinic_id=1  doctors=5  services=10  bookings=43
pickup_enabled=true  opening_time=10:50  operating_days=NULL
license_number=NULL  city=NULL
payment_account: status=not_configured, environment=NULL, current_credential=NULL
```

Artinya: klinik ini **sudah punya 43 booking** tetapi **belum pernah** mengatur pembayaran online, belum punya nomor izin, dan belum punya kota. Ini bukan data karangan — ini kondisi nyata yang dipakai untuk menilai apakah sistem "menagih" kelengkapan tersebut. Jawabannya: **tidak**.

### 1.3 Yang TIDAK diuji (jujur)

- Pengiriman email sungguhan (OTP, undangan dokter, email keputusan) — SMTP aktif (`MAIL_MAILER=smtp`), tetapi saya tidak mengirim email agar tidak mengotori inbox.
- Midtrans Sandbox end-to-end (klinik sampel belum punya kredensial).
- Push notification FCM ke perangkat nyata.
- Uji visual/responsif browser/emulator (audit ini berbasis HTML ter-render + kode).
- Portal dokter dan area super admin (di luar scope).

---

## 2. Peta perjalanan pemilik klinik (J1–J18)

Legenda: ✅ jalan · ⚠️ jalan tapi ada gesekan · ❌ berhenti / belum ada

| # | Perjalanan | Status | Titik putus |
|---|---|---|---|
| J1 | Buka web awal, pahami produk, cari cara mendaftar | ⚠️ | CTA hero menuju **login**, bukan pendaftaran; tidak ada penjelasan langkah/harga untuk pemilik klinik |
| J2 | Ajukan klinik baru (form 3 langkah + OTP email) | ✅ | — |
| J3 | Menunggu persetujuan & tahu statusnya | ❌ | Halaman status hilang setelah redirect ke login; login saat pending = "kredensial salah" |
| J4 | Disetujui → tahu harus login | ⚠️ | Email hanya dikirim untuk **klinik baru**; jalur "gabung klinik" tidak dapat email |
| J5 | Login pertama | ✅ | — |
| J6 | Lupa kata sandi | ❌ | Tidak ada jalur apa pun di web |
| J7 | Login pertama → tahu langkah selanjutnya | ❌ | Tidak ada onboarding/checklist; dashboard nol tanpa CTA |
| J8 | Lengkapi profil klinik (jam, izin, lokasi, pickup) | ⚠️ | Formulir lengkap, tetapi tidak ada penanda "wajib sebelum melayani" |
| J9 | Atur pembayaran online (Midtrans) | ⚠️ | Bisa, tetapi tidak pernah ditagih/diingatkan; tidak ada panduan di UI |
| J10 | Tambah dokter + jadwal + undang portal | ✅ | Alur undangan jelas, resend & revoke ada |
| J11 | Tambah layanan & tarif | ✅ | — |
| J12 | Terima booking dari aplikasi | ⚠️ | Masuk, tetapi **tanpa notifikasi**; harus refresh manual |
| J13 | Konfirmasi / selesaikan / batalkan booking | ✅ | Nominal, tetapi tidak ada **reschedule** dan tidak ada pembuatan booking oleh resepsionis |
| J14 | Antrian & walk-in | ✅ | Pembuatan walk-in selalu "hari ini, jam sekarang" |
| J15 | Rekam medis & resume | ⚠️ | Bisa dibuat dari booking; tetapi booking boleh selesai tanpa rekam medis |
| J16 | Tagihan tambahan, pelunasan, refund | ✅ | Refund manual + Midtrans; butuh kredensial yang sering belum ada |
| J17 | Pet Shop (produk → pesanan → pickup → laporan) | ⚠️ | Pickup butuh `pickup_enabled` + merchant super admin; status online tidak terlihat |
| J18 | Tambah/berhentikan staf (resepsionis, admin kedua) | ❌ | Tidak ada fitur; keputusan di super admin |

Skor perjalanan: **7 jalan penuh, 7 jalan dengan gesekan, 4 berhenti.**

---

## 3. AREA A — Web awal (`/`)

**Berkas:** `resources/views/welcome.blade.php` (542 baris).

### A-1 (P0, keamanan) Kredensial super admin dipublikasikan di landing page

`welcome.blade.php:456-462` menampilkan blok "Masuk sebagai admin demo" berisi `admin@petheal.com` / `admin123`, lalu diulang lagi di footer `welcome.blade.php:495` sebagai tautan. Di database **sekarang**, akun itu adalah `super_admin` (`role=super_admin`, `clinic_id=NULL`) — jadi bukan admin klinik, melainkan akun lintas-klinik.

Dampak: siapa pun yang membuka halaman publik mendapat pintu masuk ke seluruh data semua klinik. Untuk demo lokal ini "cuma" masalah kenyamanan, tetapi berkas ini adalah halaman yang akan dibuka dosen/penguji dan akan disalahgunakan jika di-deploy. Selain itu, sandi `admin123` tidak memenuhi aturan sandi minimum yang dipakai saat membuat akun dan mengganti sandi (8 karakter — `AdminAuthController:141` untuk pendaftaran, dan validasi `updatePassword` di controller yang sama) — jadi kredensial itu **tidak konsisten** dengan kebijakan yang dipaksakan ke pemilik klinik.

Rekomendasi: hapus blok kredensial dari halaman publik; ganti dengan tombol "Minta akun demo" (kirim ke email) atau tampilkan hanya pada `APP_ENV=local` lewat `@if(app()->environment('local'))`.

### A-2 (P2) Klaim "Server demo menyala" bersifat hardcode

`welcome.blade.php:96-99` menulis "Server demo menyala" sebagai teks statis dengan titik hijau berdenyut. Tidak ada pemanggilan `/api/health`. Kalau API mati, halaman tetap mengklaim hidup. Ini bertentangan dengan gaya halaman yang menjual "angka asli, bukan ilustrasi" (`welcome.blade.php:129-131`).

Rekomendasi: ambil status dari `HealthController` sekali (cache 60 detik), atau hapus klaim status.

### A-3 (P2) Statistik dijalankan sebagai query di dalam Blade dan bersifat global

`welcome.blade.php:76-90` menjalankan lima query `::count()` langsung di view (`Booking`, `Doctor`, `User`, `MedicalRecord`, `Clinic`, `Service`) dengan `try/catch`. Tiga masalah:

1. **Performa**: setiap kunjungan halaman publik = 5 query tambahan; tidak ada cache.
2. **Kebenaran**: angka menjumlahkan **semua klinik**, sehingga "Booking hari ini" dan "Pengguna" bukan angka klinik mana pun. Untuk calon pemilik klinik yang membaca halaman ini, angkanya jadi tidak relevan.
3. **Ketahanan**: kalau tabel belum dimigrasi, halaman menampilkan `—` tanpa penjelasan.

Rekomendasi: pindahkan ke controller + `Cache::remember(60)`, dan beri label eksplisit "total seluruh jaringan" bila memang agregat.

### A-4 (P1) CTA utama tidak mengarahkan calon pemilik klinik

Di hero, dua tombol utama adalah "Buka dashboard" dan "Lihat panel admin" (`welcome.blade.php:116-117, 143`), keduanya menuju `/admin` → redirect ke `/admin/login`. Satu-satunya jalan mendaftar adalah tautan sekunder di seksi bawah (`welcome.blade.php:462-463`) dan di dalam halaman login. Untuk halaman yang menjual sistem ke pemilik klinik, alur "saya mau daftar klinik" tenggelam.

Rekomendasi: tombol sekunder hero → "Daftarkan klinik" (`/admin/register`), dan pertahankan "Masuk" untuk yang sudah punya akun.

### A-5 (P2) Tidak ada halaman publik untuk pemilik hewan maupun pemilik klinik

Tidak ada direktori klinik publik (padahal API `GET /public/clinics` ada — `routes/api.php:62`), tidak ada halaman kebijakan privasi/ketentuan yang ditautkan, tidak ada kanal kontak/bantuan (WhatsApp/email) untuk calon mitra. Klinik yang ingin menunjukkan "kami ada di PetHeal" tidak punya URL untuk dibagikan.

Rekomendasi minimal: tautan kebijakan privasi (view `privacy/` sudah ada) + satu alamat kontak.

---

## 4. AREA B — Login (`/admin/login`)

**Berkas:** `resources/views/admin/auth/login.blade.php` (557 baris), `AdminAuthController@login` (`app/Http/Controllers/Admin/AdminAuthController.php:53-99`).

### B-1 (P0) Tidak ada "Lupa kata sandi" — pemilik klinik bisa terkunci permanen

Seluruh berkas login tidak memuat tautan lupa sandi (pencarian `lupa|forgot|reset` = 0 hasil). Satu-satunya cara mengganti sandi adalah **sudah login** lalu memakai tab Keamanan dengan kode OTP ke email (`routes/web.php:118-121`, `AdminAuthController:944`). API reset sandi memang ada, tetapi hanya dipakai aplikasi Android (`routes/api.php:32-51`) — bukan web, dan bukan untuk peran staf.

Skenario nyata: pemilik klinik mengganti ponsel, lupa sandi, dan email pemulihan tidak lagi bisa diakses → **tidak ada jalan masuk sama sekali**, termasuk untuk membaca 43 booking yang sedang berjalan. Ini satu-satunya temuan yang membuat seluruh sistem tidak bisa dipakai lagi oleh seorang pelanggan.

Rekomendasi: halaman `/admin/forgot-password` + `/admin/reset-password` yang memakai `OtpService::PURPOSE_RESET` yang sudah ada (jangan bikin mekanisme baru). Tambahkan juga tombol "Kirim ulang tautan" dan pesan netral ("jika email terdaftar...").

### B-2 (P1) Login saat permintaan masih pending hanya berbunyi "kredensial salah"

`AdminAuthController@login:53-99` hanya mencari di tabel `users`. Akun belum dibuat sebelum disetujui (`approveJoinRequest`, baris 591+). Jadi pendaftar yang mencoba login sambil menunggu akan melihat pesan generik `auth.invalid_credentials`.

Dampak: pengguna menyimpulkan "pendaftaran saya gagal" lalu mendaftar ulang → ditolak `clinics.email_pending` (`AdminAuthController:166-171`) → makin bingung. Ini dead-end ganda.

Rekomendasi: sebelum mengembalikan error, cek `ClinicJoinRequest` untuk email tersebut dan tampilkan status (pending / ditolak + alasan / disetujui).

### B-3 (P3) Login dokter berbagi view yang sama, tanpa jalur pemulihan

`login.blade.php` dipakai dua portal (`$portal`). Dokter punya OTP ganti sandi di profil, tetapi juga tidak punya lupa sandi dari halaman login. Bukan scope utama, tetapi akar masalahnya sama dengan B-1.

### B-4 (positif) Kontrol keamanan login yang sudah benar

Throttle `5/menit` per email+IP (`app/Providers/AppServiceProvider.php:93-95`), remember-me berfungsi (`AdminAuthController:84`), dan middleware menolak staf tanpa klinik / klinik nonaktif (`app/Http/Middleware/AdminAuth.php:47-60`). Ini patut dipertahankan.

---

## 5. AREA C — Registrasi & persetujuan klinik

**Berkas:** `resources/views/admin/auth/join-request.blade.php` (1.333 baris), `AdminAuthController:107-560, 591-780`, `routes/web.php:74-91`.

### Alur yang ada (dan cukup baik)

1. `/admin/register` menampilkan dua mode: **bergabung ke klinik yang ada** atau **daftarkan klinik baru** (`join-request.blade.php:724-737`).
2. Mode "klinik baru" meminta data klinik (nama, slug, alamat, telepon, email, warna, deskripsi) lalu data pemilik + sandi.
3. Kode 6 digit dikirim ke email (`requestJoinOtp`, baris 131). Belum ada baris `clinic_join_requests` sebelum email terbukti.
4. Verifikasi kode → permintaan `pending` dibuat (`verifyJoinOtp`, baris 240; `verifyNewClinicOtp`, baris 338).
5. Super admin menyetujui/menolak (`routes/web.php:89-91`). Untuk klinik baru: klinik + user `clinic_admin` dibuat (`AdminAuthController:604-668`).

Secara teknis alur ini rapi (idempoten, cek duplikat slug/nama/telepon, sandi disimpan sebagai hash). Masalahnya ada di **sambungan setelah submit**.

### C-1 (P1) Tidak ada notifikasi ke pemilik klinik saat "gabung klinik" disetujui

`AdminAuthController@approveJoinRequest:706-716`:

```php
if ($joinRequest->isNewClinic()) {
    $this->sendClinicDecisionMail($joinRequest, approved: true);
    return back()->with('success', ...);
}

return back()->with('success', __('clinics.approved_success', ...)); // <-- tanpa email
```

Komentar di `sendClinicDecisionMail:748-753` menyebut ini disengaja ("alur gabung klinik sengaja tidak berubah"). Konsekuensi praktis: pendaftar tidak pernah tahu kapan aksesnya aktif; satu-satunya cara tahu adalah mencoba login berulang kali. Penolakan pada jalur ini juga tidak mengirim email (baris 737-740 hanya untuk `isNewClinic`).

Rekomendasi: kirim email "akses disetujui/ditolak" untuk **kedua** jalur; isi email dapat memakai template `ClinicRegistrationApprovedMail` yang sudah ada.

### C-2 (P1) Klaim "diverifikasi < 24 jam" tidak punya mekanisme

`login.blade.php:526` menulis "diverifikasi < 24 jam". Kenyataannya: tidak ada email/notifikasi apa pun ke super admin saat permintaan baru masuk (`requestJoinOtp` hanya mengirim OTP ke pendaftar), tidak ada timer/SLA, tidak ada daftar "menunggu lebih dari 24 jam". Kalau super admin tidak login, permintaan menggantung selamanya — dan pemilik klinik tidak punya jalan lain.

Rekomendasi: (a) email/ringkasan harian ke super admin, (b) badge "menunggu > 24 jam" di daftar permintaan, (c) ubah copy menjadi "diproses manual, biasanya < 24 jam" atau sediakan kontak.

### C-3 (P0, keamanan/otorisasi) Siapa pun bisa mengajukan menjadi `clinic_admin` klinik mana pun, dan pemilik klinik tidak punya suara

Formulir mode "gabung" menampilkan **semua klinik aktif** (`AdminAuthController:110` + `join-request.blade.php:739-769`) dan tidak ada bukti afiliasi yang diminta (tidak ada domain email, tidak ada kode undangan, tidak ada unggahan surat tugas). Persetujuan sepenuhnya ada di super admin (`routes/web.php:89-91`), sementara **pemilik klinik tidak bisa melihat, menyetujui, atau menolak** permintaan yang menyangkut datanya sendiri.

Ini bukan hanya UX: hasil akhirnya adalah akses penuh ke rekam medis, pembayaran, dan data pasien sebuah klinik, diberikan oleh pihak ketiga (super admin) tanpa persetujuan pemilik data. Untuk konteks UU PDP, ini titik lemah yang serius.

Rekomendasi (pilih salah satu, jangan dua-duanya):
- **Model undangan**: pemilik klinik mengundang email staf; tautan undangan ber-token; super admin tidak perlu terlibat.
- **Model persetujuan ganda**: permintaan "gabung" harus disetujui pemilik klinik (bukan super admin), dengan super admin hanya untuk kasus sengketa.

### C-4 (P1) Klinik baru langsung aktif dan tayang, sebelum siap

`AdminAuthController:628-638` membuat `Clinic::create([... 'is_active' => true])`. Tidak ada dokter, layanan, jam buka, izin, atau kota yang diisi (form pendaftaran tidak meminta izin/kota/jam — lihat `join-request.blade.php:776-833`). Begitu disetujui:

- klinik muncul di `GET /public/clinics` (aplikasi Android) sebagai klinik aktif,
- pemilik hewan bisa membuka klinik itu dan menemukan katalog kosong,
- tidak ada status "draft" atau "belum siap menerima booking".

Rekomendasi: tambahkan status publikasi klinik (`draft` → `active`) yang diaktifkan pemilik sendiri setelah checklist minimum terpenuhi, atau minimal sembunyikan klinik dari katalog publik sampai punya >=1 dokter aktif dan >=1 layanan.

### C-5 (P2) Data legal tidak dikumpulkan saat pendaftaran

Nomor izin klinik (`license_number`) dan masa berlaku (`license_expiry`) hanya bisa diisi setelah login, di tab Profil Klinik. Di sampel nyata, `license_number = NULL` padahal klinik sudah menerima 43 booking. Ini penting karena nomor izin dipakai pada kop resume medis (`klinik.blade.php:91-93`).

Rekomendasi: minta nomor izin pada formulir pendaftaran klinik (opsional tapi ditandai), dan tampilkan peringatan di dashboard selama kosong.

### C-6 (P3) Tidak ada batas jumlah admin per klinik / tidak ada audit yang terlihat pemilik

Tidak ada batas maupun daftar "staf klinik ini" saat super admin menyetujui. `AuditLog::log` mencatat approval (`AdminAuthController:659-666`), tetapi audit log baru terlihat lewat halaman yang tidak difilter (Area R).

---

## 6. AREA D — Onboarding hari pertama

**Bukti:** tidak ada istilah/konsep onboarding untuk klinik di kode. `grep -rn "onboarding|checklist" app resources` hanya menemukan onboarding **merchant Pet Shop** (`PetShopMerchantController`, `ClinicMerchantConfig`) — bukan onboarding klinik.

### D-1 (P0 untuk adopsi) Dashboard nol tanpa satu pun arahan

`DashboardController@index:30-330` menyiapkan 25+ variabel, dan `resources/views/admin/dashboard.blade.php` menampilkan kartu angka, grafik, dan tabel. Untuk klinik baru semuanya nol/kosong. Empty state yang dipakai **tidak punya CTA**:

```blade
{{-- dashboard.blade.php:498-503 --}}
<x-admin.empty-state :title="__('dashboard.no_recent_bookings')" icon="event_note" tone="slate" />
```

Komponen `empty-state` mendukung slot `actions` (`resources/views/components/admin/empty-state.blade.php:32-34`), tetapi dashboard tidak pernah mengisinya. Jadi klinik baru melihat "Tidak ada booking terbaru" tanpa tombol "Tambah dokter" / "Tambah layanan" / "Atur pembayaran".

Urutan yang sebenarnya dibutuhkan agar aplikasi bisa dipakai pasien:

```
(1) isi profil + jam buka  -> (2) tambah >=1 dokter + jadwal  -> (3) tambah >=1 layanan + harga
-> (4) atur Midtrans (untuk DP/online)  -> (5) undang akun dokter  -> (6) uji 1 booking
```

Tidak satu pun langkah di atas ditampilkan sebagai progres. Pemilik harus menebak dari sidebar 20+ menu.

Rekomendasi: satu panel "Persiapan klinik" di dashboard dengan 6 item, status ✅/—, tautan langsung ke form terkait, dan hilang otomatis setelah selesai. Ini perbaikan dengan rasio dampak/biaya tertinggi di seluruh audit.

### D-2 (P1) Tidak ada panduan Midtrans, padahal panduannya sudah ditulis

`docs/MIDTRANS_CLINIC_ADMIN_GUIDE.md` ada di repo, tetapi tidak ada satu tautan pun ke dokumen itu (atau ringkasannya) di halaman `admin/payment-settings` (`grep -in "panduan|guide" resources/views/admin/payment-settings/index.blade.php` = 0 hasil). Pemilik klinik harus mengerti sendiri istilah Server Key, Client Key, Snap URL, sandbox vs production, aktivasi versi kredensial, dan approval production.

Rekomendasi: sisipkan 4 langkah ringkas + tautan panduan + contoh letak kredensial, tepat di atas form kredensial.

### D-3 (P2) Tidak ada "mode uji" / data contoh aman

Klinik baru yang ingin mencoba alur booking harus membuat booking nyata (dan mengotori laporan). Tidak ada tombol "buat 1 booking contoh".

---

## 7. AREA E — Profil klinik & jam operasional

**Berkas:** `resources/views/admin/settings/partials/klinik.blade.php` (255 baris) + `admin/clinics/partials/location-fields.blade.php`, `ClinicController@updateProfile:301-360`.

### E-1 (positif) Formulir profil klinik sudah lengkap

Setelah diverifikasi di HTML ter-render, tab Klinik memuat: nama, slug (read-only), alamat, deskripsi, telepon, email, nomor izin + masa berlaku, **lokasi/peta + latitude/longitude**, kota/kecamatan/kode pos, jam buka/tutup, hari operasional, website, toggle pickup, logo, warna tema, plus pratinjau sidebar/kartu.

Catatan penting: saya sempat menduga field lokasi/jam hilang karena `klinik.blade.php` tidak memuatnya secara literal — ternyata di-include di baris 98 (`@include('admin.clinics.partials.location-fields')`). Field-nya **ada**. Ini contoh kenapa audit harus diverifikasi ke HTML, bukan hanya grep.

### E-2 (P2) Tidak ada penanda "wajib sebelum melayani"

Tidak ada indikator di dashboard/sidebar bila `license_number`, `opening_time`, `operating_days`, `city`, atau koordinat kosong. Padahal:

- `city` kosong membuat klinik tidak terjaring filter kota pada pencarian, dan tanpa koordinat jarak "terdekat" tidak bisa dihitung (`app/Services/ClinicDiscoveryService.php:46-47, 76-91`),
- `license_number` kosong melemahkan resume medis,
- `operating_days = NULL` membuat klinik dianggap buka **setiap hari** (`location-fields.blade.php:24-25`: "null = belum pernah diatur → semua hari dicentang").

Rekomendasi: kelengkapan profil sebagai kartu skor di dashboard ("Profil klinik 60% lengkap — 3 field penting kosong").

### E-3 (P3) Pemilik tidak bisa mengubah slug dan status aktif — dan itu benar

`ClinicController@updateProfile:331-337` hanya menerima subset field; slug dan `is_active` tetap wewenang super admin. Ini keputusan tenancy yang konsisten. Namun tidak ada penjelasan di UI **mengapa** slug terkunci, sehingga pemilik bisa mengira form-nya rusak. Tambahkan hint singkat.

### E-4 (P1) Tidak ada cara menutup klinik sementara (libur massal)

Tidak ada field "tutup sementara" di `clinics` (lihat `app/Models/Clinic.php:10-36`) dan tidak ada aksi massal. Untuk libur nasional/renovasi, pemilik harus membuat cuti **satu per satu per dokter** (`DoctorScheduleException`, `DoctorScheduleController@store`) lalu menangani booking yang sudah masuk secara manual. Risiko: booking tetap masuk di hari klinik tutup.

Rekomendasi: tombol "Tutup klinik pada tanggal …" yang (a) membuat exception untuk semua dokter aktif, (b) menampilkan daftar booking yang bentrok, (c) menawarkan aksi batal + notifikasi ke pemilik hewan.

---

## 8. AREA F — Tim & staf (temuan terbesar)

**Berkas:** `app/Http/Controllers/Admin/UserController.php`, `routes/web.php:141`, `resources/views/layouts/admin.blade.php`.

### F-1 (P0) Tidak ada manajemen staf: pemilik tidak bisa menambah atau memberhentikan admin

Fakta dari kode:

- Kedua jalur yang bisa menciptakan `clinic_admin` sama-sama milik **super admin**: (a) approval join request (`AdminAuthController@approveJoinRequest`, route `routes/web.php:89-91`), (b) pembuatan klinik baru oleh super admin yang otomatis membuat akun admin default dengan sandi acak 12 karakter yang **hanya ditampilkan sekali** ke super admin, tanpa email ke admin tersebut (`ClinicController@store:162-186`).
- `UserController@store:110-140` **hanya** membuat `role = 'user'` (pasien). Tidak ada field role di form (`users/create.blade.php`).
- `UserController@edit/update` menolak mengelola akun staf selain diri sendiri: `canManageAccount()` di baris 168-177 → pesan `admin.cannot_edit_staff`.
- `UserController@destroy:236-241` menolak admin klinik menghapus admin lain; hanya super admin boleh (`destroyClinicAdmin`).

Konsekuensi nyata:

1. **Resepsionis baru tidak bisa dibuat** oleh pemilik. Harus mengirim orang itu ke `/admin/register` (yang secara desain adalah "minta bergabung ke klinik"), lalu menunggu super admin.
2. **Karyawan yang berhenti tetap punya akses penuh** ke rekam medis, pembayaran, dan data pasien sampai super admin menghapusnya. Tidak ada tombol "nonaktifkan staf", tidak ada masa berlaku akses, tidak ada daftar sesi aktif.
3. Pemilik tidak punya satu layar khusus "siapa saja yang punya akses ke klinik saya". Halaman `admin/users` mencampur pasien dan staf (filter `role=admin` di `UserController@index:46-52`) tanpa info login terakhir.

Rekomendasi minimum (tanpa mengubah model tenancy):

- Tab **Staf** di Pengaturan (khusus `clinic_admin`): daftar staf klinik, undang lewat email (token, bukan join request), ubah peran terbatas (`admin`/`clinic_admin`), nonaktifkan (`disabled_at`), catat ke audit log.
- Middleware `AdminAuth` menolak staf nonaktif.
- Larang pemilik menonaktifkan dirinya sendiri sebagai satu-satunya admin klinik.

### F-2 (P1) Undangan dokter bagus — jadikan contoh untuk staf

Modul dokter sudah punya pola yang benar: token acak 60 menit, kirim ulang, cabut akses tanpa menghapus riwayat (`DoctorController@invite:212-277`, `@revokeAccount:279-310`, UI `doctors/show.blade.php:161-179`). Pola ini bisa dipakai ulang untuk staf dan menghilangkan ketergantungan pada super admin.

### F-3 (P3) Tidak ada informasi login terakhir / status keamanan per staf

Tidak ada `last_login_at` maupun daftar perangkat. Untuk klinik dengan beberapa admin, pemilik tidak punya cara mendeteksi akun yang dipakai bersama.

---
## 9. AREA G — Dokter & jadwal praktik

**Berkas:** `app/Http/Controllers/Admin/DoctorController.php`, `DoctorScheduleController.php`, `app/Services/DoctorScheduleService.php`, `resources/views/admin/doctors/*`.

### G-1 (positif) Modul dokter adalah modul paling matang

- CRUD dokter lengkap: nama, spesialisasi, STR/SIP + masa berlaku, telepon, email, foto, hari praktik, jam mulai/selesai, aktif/nonaktif (`doctors/edit.blade.php`).
- Pemilih hari berupa komponen `day-picker` dengan preset (semua hari, hari kerja, akhir pekan), ringkasan hidup, dan penjaga sisi klien (`resources/views/components/admin/day-picker.blade.php`).
- Cuti/jam khusus per tanggal + hitung **booking yang bentrok** per tanggal (`DoctorScheduleController@show:58-62`), plus daftar booking mendatang di halaman yang sama.
- Undangan portal dokter: token 60 menit, hanya sekali pakai, bisa dikirim ulang dan dicabut tanpa menghapus riwayat (`DoctorController:212-310`).

### G-2 (P2) Jadwal mingguan hanya "satu rentang jam per dokter", tidak per hari

`Doctor::available_days` + `start_time` + `end_time` berarti jam praktik berlaku **sama** untuk semua hari yang dipilih. Tidak ada cara menyatakan "Senin 09:00-12:00, Rabu 15:00-19:00" kecuali membuat dua profil dokter (yang salah secara data). Untuk klinik nyata, ini pembatas yang cepat terasa.

Rekomendasi: tabel `doctor_weekly_hours` (doctor_id, day, start, end) atau perluas jadwal per tanggal dengan pola berulang.

### G-3 (P2) Interval slot, kuota, dan durasi kunjungan tidak bisa diatur

`DoctorScheduleService::SLOT_INTERVAL_MINUTES = 30` (`app/Services/DoctorScheduleService.php:23`) dan satu slot = satu booking (`validateSlot` + cek duplikat `BookingController@store` API). Tidak ada setting per klinik untuk:

- panjang slot (15/30/45/60 menit),
- jumlah pasien per slot,
- durasi default per layanan,
- jeda istirahat.

Untuk klinik yang butuh vaksinasi 15 menit vs operasi 60 menit, semua dipaksa 30 menit.

### G-4 (P3) Tidak ada peringatan STR/SIP kedaluwarsa di dashboard

STR/SIP punya tanggal kedaluwarsa (`doctors/edit.blade.php:61-81`), dan ada `ProfessionalCredential` + `ListCredentialReview` command, tetapi pemilik klinik tidak melihat peringatan di dashboard saat STR/SIP dokter hampir habis. Ini risiko kepatuhan yang murah untuk dimonitor (sudah ada datanya).

### G-5 (P3) Booking yang bentrok dengan cuti hanya dihitung, tidak ditawarkan tindakan

`DoctorScheduleController@show:58-62` menghitung `bookingsOutsideSchedule` per tanggal, dan view menampilkannya — tetapi tidak ada aksi massal "batalkan & beri tahu pasien" dari halaman cuti. Admin harus membuka booking satu per satu.

---

## 10. AREA H — Layanan & tarif

**Berkas:** `app/Http/Controllers/Admin/ServiceController.php`, `resources/views/admin/services/*`.

### H-1 (positif) CRUD + impor/ekspor lengkap

Ada template CSV/XLSX, impor dengan laporan error yang bisa diunduh, serta CRUD layanan dengan kategori (`routes/web.php:230-235`). Kategori layanan bersifat global dan hanya super admin (`routes/web.php:130-137`) — keputusan yang masuk akal untuk perbandingan harga antar klinik.

### H-2 (P2) Tidak ada penanda layanan "belum siap" untuk aplikasi

`Service` punya `is_active`; layanan nonaktif tidak muncul di aplikasi. Namun tidak ada pemeriksaan "klinik punya >=1 layanan aktif dan >=1 dokter aktif" yang ditampilkan ke pemilik. Klinik bisa merasa "sudah selesai" padahal kombinasi dokter+layanan belum memungkinkan booking.

### H-3 (P2) Tidak ada riwayat perubahan harga

Perubahan tarif layanan tidak memiliki jejak khusus (hanya audit log generik). Untuk klinik yang ingin menjelaskan "kenapa harga kunjungan bulan lalu beda", tidak ada tampilan riwayat harga efektif per tanggal. Ini bukan blocker, tetapi sering diminta pemilik.

---

## 11. AREA I — Booking (dari masuk sampai selesai)

**Berkas:** `app/Http/Controllers/Admin/BookingController.php`, `resources/views/admin/bookings/*`, `routes/web.php:171-179`.

### I-1 (P0 operasional) Resepsionis tidak bisa membuat booking terjadwal dari web

Daftar route booking admin hanya: `index`, `show`, `confirm`, `complete`, `cancel`, `send-reminder`, `export` (`routes/web.php:171-179`). Tidak ada `create/store` untuk booking.

Satu-satunya jalur membuat booking dari panel adalah **Walk-in**, dan itu selalu "hari ini, jam sekarang":

```php
// WalkInController@store:209-210
'booking_date' => today()->toDateString(),
'booking_time' => now()->format('H:i:s'),
```

Skenario yang gagal: pasien menelepon "saya mau booking besok jam 10 dengan dr. Sarah". Resepsionis tidak punya layar untuk itu; harus menyuruh pasien memakai aplikasi, atau mencatat manual di luar sistem. Ini kesenjangan yang akan langsung terasa di klinik mana pun dengan resepsionis.

Rekomendasi: form "Buat janji temu" di panel yang memakai `DoctorScheduleService` yang sudah ada (pilih pemilik/hewan → dokter → tanggal → slot tersedia → layanan → catat sebagai sumber `admin`), dengan konfirmasi otomatis.

### I-2 (P1) Tidak ada reschedule dari panel

Tidak ada route `reschedule`; pembatalan hanya menutup booking (`BookingController@cancel:340+`) dan aplikasi membatasi reschedule hanya untuk status `pending` (disebut di landing `welcome.blade.php:267`). Jadi saat pasien minta pindah jadwal, admin harus: batalkan → minta pasien booking ulang. Riwayat menjadi dua baris terpisah dan slot lama/baru tidak terhubung.

Rekomendasi: aksi "Pindahkan jadwal" yang memvalidasi slot baru, menyimpan riwayat perubahan (BookingStatusHistory/AuditLog), dan mengirim notifikasi ke pemilik hewan.

### I-3 (P1) Booking bisa "Selesai" tanpa rekam medis, tanpa peringatan

`BookingController@complete:275-340` hanya memblokir bila tagihan belum lunas (dengan checkbox `confirm_unpaid`). Tidak ada pemeriksaan `medicalRecord`. Di UI, tombol "Buat Rekam Medis" dan "Selesaikan" tampil berdampingan (`bookings/show.blade.php:59-88`); admin bisa menyelesaikan kunjungan tanpa dokumentasi klinis apa pun.

Dampak: data kunjungan hilang (tidak ada diagnosis/tindakan), sedangkan status "completed" membuat baris itu terlihat beres. Untuk klinik, ini kehilangan rekam medis yang justru alasan utama memakai sistem.

Rekomendasi: (a) jika belum ada rekam medis, tampilkan konfirmasi keras ("Kunjungan ini belum punya rekam medis. Selesaikan tetap?") dan catat alasannya di audit log, atau (b) wajibkan rekam medis untuk menyelesaikan (kecuali walk-in tanpa layanan).

### I-4 (P1) Tidak ada notifikasi ke staf saat booking baru masuk

Tidak ada email, push, maupun lonceng notifikasi untuk staf. Bukti:

- `FCMService` seluruh method mengirim ke **pemilik** (`sendToUser`, `sendBookingStatusUpdate`, dst.) — tidak ada penerima staf.
- Layout admin tidak memiliki komponen lonceng/inbox notifikasi; kemunculan kata "notification" di layout hanya label toast dan tautan **pengaturan template** notifikasi milik super admin (`resources/views/layouts/admin.blade.php:60, 496-500`).
- Dokumentasi internal juga mencatatnya: `docs/PROGRESS.md:679` — "notifikasi ke petugas klinik (admin/dokter) belum ada, FCM saat ini hanya ke pemilik".

Konsekuensi: booking baru hanya terlihat kalau ada orang yang membuka `/admin/bookings` atau me-refresh dashboard. Di jam sibuk, ini berarti konfirmasi terlambat dan pasien menunggu.

Rekomendasi: (a) lonceng notifikasi internal (tabel `admin_notifications` sederhana atau turunan dari `audit_logs`), (b) badge angka di menu, (c) opsional: email ringkasan setiap 15 menit / push ke PWA admin.

### I-5 (P2) Antrian & papan jadwal tidak realtime

Halaman `/admin/queue` dan `/admin/schedule` tidak memiliki polling/refresh otomatis (jumlah `setInterval` pada HTML ter-render = 0). Dokumentasi juga mencatat "schedule board belum realtime/drag-drop" (`docs/PROGRESS.md:317`). Untuk papan yang dipakai di depan ruang tunggu, data yang harus di-refresh manual adalah gesekan nyata.

Rekomendasi: polling ringan 15-30 detik pada papan antrian (bukan WebSocket), plus tombol refresh manual yang jelas.

### I-6 (P2) Filter & aksi massal minim

Halaman booking punya filter tanggal/status/pencarian dan ekspor PDF, tetapi tidak ada aksi massal (konfirmasi/batal beberapa booking sekaligus) dan tidak ada filter dokter pada daftar (hanya di papan jadwal). Untuk klinik dengan 40+ booking/hari, ini memperlambat pekerjaan.

### I-7 (P3) Label KPI dashboard tidak sesuai isi query

- Kartu **"Total Hewan"/"Total Pets"** (`dashboard.blade.php:79-84`, lang `resources/lang/id/dashboard.php:65`) diisi `$totalPatients` yang **menghitung akun pemilik**, bukan hewan (`DashboardController:60-62`, dengan komentar eksplisit "Hitung akun, bukan hewan").
- Kartu **"Staf Aktif"/"Active Staff"** (`dashboard.blade.php:86-91`) diisi `$totalDoctors` yang hanya menghitung **dokter aktif** (`DashboardController:63`), bukan seluruh staf.
- Kartu **"Daftar Tunggu"/"Waitlist"** diisi jumlah booking berstatus `pending` (`DashboardController:55`), bukan pasien yang sedang menunggu di antrian.

Ketiganya bukan bug angka (nilainya konsisten dengan query), tetapi **menyesatkan pemilik klinik** yang membaca dashboard sebagai ringkasan operasional. Perbaiki label atau query-nya.

---

## 12. AREA J — Antrian & Walk-in/Darurat

**Berkas:** `app/Http/Controllers/Admin/QueueController.php`, `WalkInController.php`, `app/Services/QueueService.php`, views `admin/queue`, `admin/walk-ins`.

### J-1 (positif) Antrian & walk-in sudah operasional

- Papan antrian per tanggal + filter dokter, status `waiting → called → in_service → done/no_show` dengan transisi yang dijaga (`QueueService:58-62`).
- Check-in dari papan untuk booking yang belum punya nomor (`QueueController@index:73-83`).
- Riwayat perubahan status diambil dari audit log (`QueueController:90-96`).
- Walk-in/darurat memakai `Booking` yang sama sehingga nomor antrian, papan, dan form rekam medis bekerja tanpa jalur kedua (`WalkInController` docblock).
- Nomor antrian unik per klinik per hari.

### J-2 (P2) Walk-in "pasien baru" membuat akun yang tidak bisa dipakai pasien

`WalkInController@store:181-196` membuat `User` dengan email acak (`walkin.xxxx@petheal.local`) dan sandi acak, tanpa undangan/aktivasi. Pasien itu tidak akan pernah bisa login ke aplikasi untuk melihat rekam medis atau riwayat. Kalau nanti pasien mendaftar sendiri di aplikasi dengan email asli, akunnya menjadi **dua** (satu tanpa akses, satu baru) dan riwayat medisnya terbelah.

Rekomendasi: setelah walk-in, tawarkan "kirim tautan aktivasi akun ke email/WhatsApp pasien" (pakai pola undangan dokter), atau minimal tampilkan peringatan bahwa akun ini belum punya akses aplikasi.

### J-3 (P2) Walk-in tidak bisa memilih layanan/tarif

Form walk-in meminta `amount` manual bila `needs_payment` dicentang (`WalkInController@store:150-151, 199-200`), bukan memilih `Service` sehingga harga otomatis. Akibatnya tarif tidak konsisten dan tidak bisa dianalisis per layanan. Sementara booking dari aplikasi memakai `service_id`.

### J-4 (P3) Tidak ada display "nomor dipanggil" untuk layar ruang tunggu

Tidak ada halaman publik/TV yang menampilkan nomor sedang dipanggil. Papan antrian hanya untuk staf yang login. Ini nilai tambah yang mudah (satu halaman read-only per klinik).

---

## 13. AREA K — Pemeriksaan & rekam medis

**Berkas:** `app/Http/Controllers/Admin/MedicalRecordController.php`, `resources/views/admin/medical-records/*`, `ClinicalWorkspaceController.php`.

### K-1 (positif) Modul klinis dalam dan serius

Rekam medis mendukung diagnosis, tindakan, obat + resep terstruktur (pemotongan stok), berat badan, vaksinasi, alergi, lampiran terenkripsi, resume medis PDF ber-kop klinik + identitas dokter, versi/revisi, retensi, arsip, legal hold, consent darurat, triage, rawat inap, rujukan, lab. Untuk proyek UKK ini jauh di atas rata-rata.

### K-2 (P1) Rekam medis bisa di-void pemilik klinik tanpa penjaga legal hold

`MedicalRecordController@destroy:724-760` melakukan void dengan alasan (`void_reason`), mengembalikan stok resep, dan mencatat revisi — bagus. Namun tidak ada pemeriksaan `legal_hold` sebelum void, padahal `LegalHoldService` tersedia dan dipakai untuk arsip/retensi. Artinya pemilik bisa membatalkan rekam medis yang sedang dalam sengketa/hold.

Rekomendasi: tolak void bila `legal_hold` aktif (pesan jelas), dan wajibkan alasan minimal X karakter.

### K-3 (P2) Entry point rekam medis hanya dari detail booking

`admin/medical-records/index` tidak punya tombol "Buat"; route `create` membutuhkan `bookingId` (`routes/web.php:195`). Ini desain yang benar (satu kunjungan = satu rekam medis), tetapi tidak dijelaskan di UI, sehingga admin yang membuka menu Rekam Medis akan bingung "kenapa tidak ada tombol tambah". Tambahkan empty-state/aksi yang mengarah ke daftar booking hari ini.

### K-4 (P2) Peran pemilik klinik vs data klinis tidak dibatasi

Semua route rekam medis ada di grup `admin.auth` tanpa pembedaan peran; `clinic_admin` bisa membuat, mengubah, dan mem-void rekam medis. Secara bisnis ini bisa diterima (pemilik = penanggung jawab), tetapi tidak ada pemisahan "hanya dokter yang boleh mengubah isi klinis". Untuk audit kepatuhan, minimal catat dan tampilkan siapa yang mengubah apa (sudah ada revisi + audit log — tinggal dipakai sebagai kebijakan tertulis).

### K-5 (P3) Ruang Klinis penuh istilah teknis tanpa penjelasan

`/admin/clinical` memuat tab Laboratorium, Rawat Inap, Rujukan, Template klinis, Template consent. Untuk pemilik non-dokter, tidak ada deskripsi singkat "kapan memakai tab ini". Tambahkan satu baris konteks per tab.

---
## 14. AREA L — Keuangan: pembayaran, Midtrans, refund

**Berkas:** `app/Http/Controllers/Admin/PaymentController.php`, `PaymentSettingsController.php`, `resources/views/admin/payments/*`, `payment-settings/*`.

### L-1 (P1) Status "Midtrans belum diatur" tidak pernah diberitahukan di luar halaman pengaturan

Sampel nyata: klinik sudah punya **43 booking** tetapi `ClinicPaymentAccount.status = not_configured` dan belum ada kredensial sama sekali.

Tidak ada satu pun penanda di:

- dashboard (`/admin` — hanya statistik "Midtrans · 20" tanpa status kesiapan),
- halaman pembayaran (`/admin/payments` — grep `Midtrans|Belum diatur` pada HTML ter-render = 0),
- sidebar (menu "Pengaturan Pembayaran" tidak diberi badge).

Akibatnya: pemilik mengira pembayaran online berjalan, lalu pasien gagal membayar DP (`PaymentRoutingException` dengan kode `clinic_not_configured`, pesan "Klinik ini belum mengatur pembayaran online."). Pemilik baru tahu setelah ada komplain. Booking sendiri tetap bisa dibuat (status `pending`/`dp_pending`) sehingga antrian "belum dibayar" menumpuk.

Rekomendasi: banner di dashboard + halaman pembayaran selama `status != active`: "Pembayaran online belum aktif — pasien hanya bisa bayar di klinik. Atur sekarang". Ini satu query (`PaymentConfigurationService::summary`) yang sudah tersedia.

### L-2 (P1) Tidak ada pengingat/tagihan untuk melengkapi kredensial

Tidak ada email/scheduled job yang mengingatkan klinik yang belum menyelesaikan Midtrans, padahal sistem punya scheduler (`routes/console.php`) dan mailer. Klinik bisa beroperasi berbulan-bulan tanpa pembayaran online.

Rekomendasi: email onboarding H+1 dan H+7 selama status belum aktif (maksimal 2 email).

### L-3 (positif) Alur versi kredensial sudah baik

`PaymentSettingsController` mendukung versi kredensial per environment, tes koneksi, aktivasi, penonaktifan, approval production oleh super admin, plus panel kegagalan routing/notifikasi (scoped per klinik, baris 77-118). Ini desain yang matang — masalahnya hanya **penemuan** (discoverability), bukan mekanismenya.

### L-4 (P2) Refund bergantung pada konfigurasi yang sama

Refund manual tersedia (`routes/web.php:271`, UI `bookings/show.blade.php:265-390`), dan refund via Midtrans hanya aktif bila kredensial ada. Tanpa kredensial, klinik harus refund tunai dan mencatat manual — alurnya ada, tetapi tidak dijelaskan di UI saat tombol Midtrans tidak muncul.

### L-5 (P2) Tidak ada laporan keuangan per periode yang bisa diunduh

Dashboard punya filter tanggal dan kartu pendapatan; pembayaran punya ekspor PDF. Tidak ada satu laporan "pendapatan klinik bulan ini (booking + tindakan + pet shop)" yang bisa diunduh sebagai satu berkas untuk pembukuan. Pemilik harus menjumlahkan manual dari beberapa halaman.

### L-6 (P3) Cache dashboard 5 menit bisa membingungkan

`DashboardController` menyimpan statistik 5 menit (`Cache::remember($cacheKey, 300, ...)`) dan komentar menyebut filter tanggal dihitung live. Tidak ada label "data per …" di UI, sehingga setelah konfirmasi pembayaran, angka dashboard bisa terlihat "tidak berubah" dan admin mengira aksinya gagal. Tambahkan waktu terakhir dihitung.

---

## 15. AREA M — Obat & stok

**Berkas:** `app/Http/Controllers/Admin/MedicineController.php`, `MedicineStockController.php`, `app/Services/MedicineStockService.php`, `resources/views/admin/medicines/*`.

### M-1 (positif) Modul stok paling lengkap di panel

CRUD obat, impor CSV/XLSX dengan laporan error, ekspor, stok masuk/koreksi, pemusnahan + berita acara, monitoring kedaluwarsa per batch, mutasi stok berstatus (create → process → complete/cancel/reverse) dengan dokumen pendukung, dan peringatan stok rendah/kedaluwarsa di dashboard (`routes/web.php:236-262`; `dashboard.blade.php:95-125`). Untuk klinik ini sudah lebih dari cukup.

### M-2 (P2) Peringatan hanya muncul di dashboard, tidak di halaman obat

Peringatan "Stok obat perlu perhatian" muncul sebagai panel di dashboard dan tombol menuju `medicines?low_stock=1` / `?expired=1`. Di halaman obat sendiri tidak ada banner serupa; kalau admin langsung membuka menu Obat, peringatan itu tidak terlihat. Tambahkan badge angka di menu.

### M-3 (P3) Tidak ada laporan pemakaian obat per dokter/layanan

Stok dipotong lewat resep, tetapi tidak ada laporan "obat paling banyak dipakai bulan ini" atau "pemakaian per dokter". Berguna untuk pengadaan, bukan blocker.

---

## 16. AREA N — Permintaan layanan (owner → dokter → admin)

**Berkas:** `app/Http/Controllers/Admin/ServiceRequestController.php`, `app/Models/ServiceRequest.php`, `app/Services/ServiceRequestService.php`, views `admin/service-requests/*`.

### N-1 (positif) Alur dua arah sudah dirancang benar

Status lengkap (`submitted → under_review → waiting_doctor_review → waiting_offer → offered → accepted → converted_to_booking`), admin bisa melewati review dokter (`UNDER_REVIEW → OFFERED`, `ServiceRequest::TRANSITIONS:46`), dan saat pemilik menerima penawaran, booking dibuat otomatis di dalam transaksi (`ServiceRequestService:280-320`) lengkap dengan notifikasi.

### N-2 (P1) Penawaran kedaluwarsa tidak pernah diubah statusnya

`offer_valid_until` disimpan dan `ServiceRequest::isOfferExpired()` ada (`app/Models/ServiceRequest.php:205-210`), tetapi:

- tidak ada scheduler yang mengubah `offered → expired` (tidak ada di `routes/console.php`),
- API hanya memakai `isOfferExpired()` untuk menghitung `can_respond` di sisi aplikasi (`Api/ServiceRequestController:277, 318`),
- daftar admin tetap menampilkan status "Ditawarkan" selamanya; hanya halaman detail yang menampilkan tanggal (`service-requests/show.blade.php:148`).

Akibatnya daftar "Permintaan Layanan" menumpuk dengan penawaran mati, dan admin tidak bisa membedakan mana yang masih hidup. Template FCM `offer_expiring` (`FCMService:629`) juga tidak pernah dipakai.

Rekomendasi: command `service-requests:expire-offers` tiap 15 menit + badge "kedaluwarsa" di daftar + filter status.

### N-3 (P2) Tidak ada notifikasi ke staf saat permintaan baru masuk

Sama seperti booking: hanya pemilik hewan yang menerima FCM (`sendServiceRequestEvent` ke `$request->user_id`). Admin tidak tahu ada permintaan baru kecuali membuka menu. Tambahkan ke lonceng notifikasi internal (lihat I-4).

### N-4 (P3) Lampiran & catatan dokter tidak bisa dicari

Tidak ada pencarian/filter berdasarkan tanggal atau dokter pada daftar permintaan; hanya status dan pencarian teks. Untuk klinik dengan volume tinggi, ini kurang.

---

## 17. AREA O — Permintaan privasi (UU PDP)

**Berkas:** `app/Http/Controllers/Admin/PrivacyRequestController.php`, `resources/views/admin/privacy-requests/*`.

### O-1 (positif) Alur PDP lengkap untuk ukuran proyek ini

Verifikasi → mulai proses → selesai/tolak, lampiran tanggapan, dan **generator tanggapan** (`routes/web.php:206-224`). Ada juga command `ListOverduePrivacyRequests` untuk memantau yang lewat tenggat.

### O-2 (P1) Tidak ada peringatan tenggat di panel

Permintaan PDP punya batas waktu (UU 27/2022), dan command pemantau ada, tetapi tidak ada badge/banner di dashboard untuk permintaan yang mendekati/melewati tenggat. Pemilik harus membuka menu dan memeriksa sendiri.

Rekomendasi: tampilkan "Permintaan PDP lewat tenggat: N" di panel peringatan dashboard, memakai query yang sama dengan command.

### O-3 (P2) Tidak ada panduan singkat "apa yang harus dilakukan"

Halaman detail berisi tombol aksi, tetapi tidak menjelaskan konsekuensi hukum/tahapan (verifikasi identitas, batas 3×24 jam, dsb.). Satu paragraf konteks akan sangat membantu pemilik non-teknis.

---

## 18. AREA P — Pet Shop (produk, pesanan, pickup, laporan)

**Berkas:** `app/Http/Controllers/Admin/PetShop*`, `resources/views/admin/pet-shop/*`, `app/Http/Controllers/Api/PetShopClinicController.php`.

### P-1 (positif) Domain terpisah dengan alur lengkap

Dashboard ringkasan (produk, varian, stok, status pesanan, grafik 7 hari), CRUD produk + varian + stok, impor/ekspor, pesanan dengan transisi status, verifikasi pickup (QR/kode manual/nomor pesanan) + riwayat, penjualan + ekspor CSV, refund, dan kategori/merchant khusus super admin (`routes/web.php:300-345`).

### P-2 (P1) Pemilik klinik tidak bisa mengaktifkan pickup sendiri, dan tidak tahu statusnya

`pickup_enabled` hanya ada di form super admin (`resources/views/admin/clinics/partials/location-fields.blade.php:156-161`), dan **dipakai juga** di tab Profil Klinik milik pemilik (via include di `klinik.blade.php:98`) — jadi field ini sebenarnya bisa diubah pemilik. Namun:

- `Api/PetShopClinicController:104` menolak pickup bila `!$clinic->pickup_enabled` → klinik tidak muncul sebagai lokasi pengambilan;
- di halaman Pet Shop tidak ada indikator "pickup nonaktif" maupun tautan ke pengaturan.

Rekomendasi: badge status pickup di dashboard Pet Shop + tautan satu klik ke Profil Klinik.

### P-3 (P1) Status pembayaran online Pet Shop (merchant) tidak terlihat

Pembayaran online Pet Shop bergantung pada `ClinicMerchantConfig` yang diatur **super admin** (`PetShopMerchantController`). Pemilik klinik tidak melihat apakah merchant-nya `not_started`, `pending`, atau `active`. Akibatnya pesanan online bisa gagal tanpa penjelasan di sisi klinik. Sama seperti L-1: tambahkan status kesiapan + instruksi.

### P-4 (P2) Tidak ada peringatan stok produk menipis

Berbeda dari obat (yang punya peringatan di dashboard), stok produk Pet Shop tidak punya ambang/peringatan. Produk bisa habis padahal masih tampil di aplikasi.

### P-5 (P3) Ekspor penjualan baru CSV

Disebut juga di dokumentasi internal (`docs/PROGRESS.md:595`). Untuk pembukuan, PDF/Excel akan lebih sering diminta.

---

## 19. AREA Q — Ulasan & reputasi

### Q-1 (P1) Ulasan klinik masuk ke database tetapi tidak pernah bisa dibaca pemilik

Pemilik hewan bisa mengirim ulasan klinik lewat `POST /bookings/{id}/clinic-review` (`routes/api.php:200`) dan membaca `GET /clinics/{slug}/reviews` (baris 65). Di panel admin **tidak ada route, menu, maupun tampilan** untuk ulasan klinik (hanya rating dokter yang tampil di daftar dokter, `doctors/index.blade.php:105-115`).

Konsekuensi: pemilik klinik tidak tahu apa yang ditulis pasien, tidak bisa membalas, dan tidak bisa menindaklanjuti keluhan. Reputasi dikelola "di luar sistem" padahal datanya ada di sistem.

Rekomendasi: menu "Ulasan" dengan daftar rating + komentar, filter bintang, dan (opsional) balasan publik satu kali. Minimal: tampilkan ringkasan rating klinik di dashboard.

### Q-2 (P2) Rating klinik tidak ditampilkan di mana pun untuk pemilik

`Clinic.rating`/`reviews_count` ada di model dan dipakai halaman daftar klinik super admin, tetapi tidak di dashboard pemilik.

---

## 20. AREA R — Audit log & ketertelusuran

**Berkas:** `DashboardController@auditLogs:443-451`, `resources/views/admin/audit-logs.blade.php`.

### R-1 (P1) Log audit ada, tetapi tidak bisa dipakai menyelidiki apa pun

Controller hanya: ambil 50 log terbaru milik klinik, urutkan, paginate. Tidak ada:

- filter tanggal/rentang,
- filter aksi (booking, payment, medical record, user),
- filter pengguna,
- pencarian,
- ekspor.

Verifikasi di HTML ter-render: satu-satunya `<form>` di halaman adalah tombol logout, tidak ada input tanggal maupun select aksi.

Skenario nyata: pemilik ingin tahu "siapa yang membatalkan booking #123 kemarin". Ia harus menggulir halaman 50 baris demi 50 baris tanpa filter.

Rekomendasi: filter minimal (rentang tanggal + aksi + pengguna) dan tombol ekspor CSV. Data sudah ada; ini murni UI + query.

### R-2 (P2) Beberapa aksi penting tidak/lemah tercatat

- Perubahan email profil admin tidak diaudit (`AdminAuthController@updateProfile:865-882` hanya `update()`).
- Perubahan jam operasional klinik tidak punya entri audit khusus (generic `clinic.update`? — perlu dipastikan; UI tidak menampilkannya ke pemilik).
- Persetujuan/penolakan join request tercatat, tetapi tidak terlihat oleh pemilik klinik yang bersangkutan.

### R-3 (P3) Log tidak menjelaskan "apa yang berubah"

Banyak entri hanya berisi deskripsi kalimat (mis. "Updated account #12"), bukan before/after. Untuk investigasi, sulit membuktikan nilai lama.

---

## 21. AREA S — Notifikasi & komunikasi

### S-1 (P1) Tidak ada kanal komunikasi staf ↔ pemilik hewan di panel admin

Chat hanya ada di portal dokter (`routes/web.php:365-368`, `DoctorChatController`). Admin/pemilik klinik tidak bisa membalas pertanyaan pasien dari panel. Padahal admin adalah pihak yang paling sering mengubah jadwal/menjelaskan biaya. Saat ini satu-satunya jalur adalah tautan `wa.me` yang dibuat manual di halaman booking (`bookings/show.blade.php:650-651`).

Rekomendasi: minimal tampilkan tautan WhatsApp berisi template pesan (sudah ada polanya), lebih baik: satu inbox chat klinik yang dibaca bersama admin+dokter.

### S-2 (P2) Pengingat manual hanya per booking/pembayaran

`send-reminder` ada untuk booking (`routes/web.php:177`) dan pembayaran (`routes/web.php:272`). Tidak ada pengingat massal untuk semua pasien hari esok, atau pengingat kontrol/vaksin dari sisi klinik (pengingat vaksin berjalan otomatis ke pemilik, tetapi klinik tidak bisa memicu).

### S-3 (P2) Email ke klinik sangat minim

Selain email keputusan pendaftaran klinik baru, tidak ada email operasional ke staf (booking baru, pembayaran masuk, permintaan PDP lewat tenggat). Semua bergantung pada orang membuka panel.

---

## 22. AREA T — Laporan & analitik

### T-1 (P2) Tidak ada laporan berkala yang bisa diunduh sebagai satu paket

Yang ada: dashboard dengan filter tanggal (bukan unduhan), ekspor booking PDF, ekspor pembayaran PDF, rekam medis PDF/CSV, penjualan Pet Shop CSV. Tidak ada "Laporan bulanan klinik" (kunjungan per dokter, pendapatan per layanan, pasien baru vs lama, tingkat pembatalan) dalam satu dokumen.

### T-2 (P2) Tidak ada analitik retensi/pasien

Tidak ada "pasien tidak kembali dalam 6 bulan", "tingkat no-show", atau "rata-rata kunjungan per hewan". Untuk klinik, ini metrik yang menentukan kampanye pengingat.

### T-3 (P3) Grafik hanya 6 bulan dan tidak bisa diunduh

Grafik booking/pendapatan harian/bulanan ada (`DashboardController::getMonthlyBookingData`, dsb.), tetapi tidak ada tombol unduh gambar/CSV dari grafik.

---

## 23. AREA U — Akun & keamanan pemilik

**Berkas:** `resources/views/admin/settings/partials/akun.blade.php`, `keamanan.blade.php`, `AdminAuthController:835-973`.

### U-1 (P1) Perubahan email tidak diverifikasi

`AdminAuthController@updateProfile:865-882` mengubah `name` + `email` tanpa konfirmasi ke email lama maupun verifikasi email baru. Email adalah identitas login **dan** tujuan kode OTP untuk mengganti sandi. Skenario penyalahgunaan sesi: ubah email ke alamat penyerang → minta OTP ganti sandi → ambil alih akun sepenuhnya, tanpa pernah menyentuh email asli pemilik.

Rekomendasi: kirim tautan konfirmasi ke email **baru** (dan notifikasi ke email lama), terapkan perubahan setelah diklik. Sekaligus audit log.

### U-2 (P1) Tidak ada 2FA dan tidak ada daftar sesi aktif

Ganti sandi memakai OTP email (bagus), tetapi login hanya email+sandi. Tidak ada opsi 2FA, tidak ada "keluar dari semua perangkat", dan tidak ada daftar sesi. Untuk akun yang memegang data medis, ini celah yang wajar ditutup.

### U-3 (P2) Nama/telepon pemilik tidak bisa diubah lengkap

Tab Akun hanya memuat `name` dan `email` (`akun.blade.php:30-37`); tidak ada telepon/jabatan/foto. Data ini dipakai pada audit log dan tampilan "diubah oleh", sehingga sulit membedakan dua admin bernama mirip.

### U-4 (P3) Tidak ada preferensi notifikasi per pengguna

Tidak ada pengaturan "saya ingin email saat ada booking baru" — karena kanal notifikasi internal memang belum ada (S-1/I-4).

---
## 24. Daftar temuan terkonsolidasi

Severity: **P0** = menghalangi pemilik menjalankan bisnis / risiko keamanan langsung · **P1** = flow berhenti atau informasi penting tidak pernah sampai · **P2** = gesekan berarti, ada workaround · **P3** = polesan.

### P0 — 6 temuan

| ID | Temuan | Bukti (path:line) | Dampak bagi pemilik klinik |
|---|---|---|---|
| P0-1 | Kredensial **super admin** dipublikasikan di landing page | `resources/views/welcome.blade.php:456-462, 495`; DB: `admin@petheal.com` = `super_admin` | Siapa pun yang membuka web publik bisa masuk ke seluruh data semua klinik |
| P0-2 | Tidak ada "Lupa kata sandi" di web admin | `admin/auth/login.blade.php` (0 tautan reset); reset hanya di `routes/api.php:32-51`; ganti sandi butuh sesi aktif (`routes/web.php:118-121`) | Pemilik yang lupa sandi kehilangan akses permanen ke kliniknya |
| P0-3 | Siapa pun bisa mengajukan `clinic_admin` klinik mana pun; pemilik klinik tidak bisa menyetujui/menolak | `AdminAuthController:110, 131-160`; approval hanya super admin `routes/web.php:89-91` | Akses ke rekam medis/pasien diberikan tanpa persetujuan pemilik data |
| P0-4 | Tidak ada manajemen staf: tidak bisa tambah admin/resepsionis, tidak bisa memberhentikan | `UserController@store:110-140` (hanya role user); `canManageAccount:168-177`; `destroy:236-241`; `ClinicController@store:162-186` (akun default hanya super admin); `routes/web.php:141` | Mantan karyawan tetap punya akses penuh; staf baru bergantung super admin |
| P0-5 | Resepsionis tidak bisa membuat booking terjadwal dari web | `routes/web.php:171-179` (tanpa create/store); `WalkInController@store:209-210` (selalu hari ini) | Booking via telepon/walk-in tidak bisa dijadwalkan; pasien disuruh pakai aplikasi |
| P0-6 | Onboarding klinik tidak ada; dashboard nol tanpa CTA | `dashboard.blade.php:498-503` (empty-state tanpa `actions`); pencarian "onboarding/checklist" hanya menemukan Pet Shop | Klinik baru tidak tahu 6 langkah minimum agar bisa menerima booking |

### P1 — 20 temuan

| ID | Temuan | Bukti | Dampak |
|---|---|---|---|
| P1-1 | CTA utama landing menuju login, bukan pendaftaran | `welcome.blade.php:116-117, 143` vs `462-463` | Calon mitra tidak menemukan jalan daftar |
| P1-2 | Login saat permintaan pending hanya "kredensial salah" (tanpa cek `ClinicJoinRequest`) | `AdminAuthController@login:53-99` | Pengguna menyimpulkan pendaftaran gagal, lalu mendaftar ulang dan ditolak |
| P1-3 | Approval "gabung klinik" tidak mengirim email (approve maupun reject) | `AdminAuthController:707-716, 737-740` | Pendaftar tidak tahu kapan aksesnya aktif |
| P1-4 | Klaim "diverifikasi < 24 jam" tanpa mekanisme notifikasi/SLA | `login.blade.php:526`; `requestJoinOtp` tidak memberi tahu super admin | Permintaan bisa menggantung tanpa batas |
| P1-5 | Klinik baru langsung `is_active = true` dan tayang di aplikasi | `AdminAuthController:628-638` | Klinik kosong tampil di katalog publik |
| P1-6 | Tidak ada panduan Midtrans di UI (padahal dokumennya ada) | `payment-settings/index.blade.php` tanpa tautan; `docs/MIDTRANS_CLINIC_ADMIN_GUIDE.md` | Pemilik tidak tahu cara mengaktifkan pembayaran |
| P1-7 | Tidak ada penutupan klinik sementara/libur massal | `Clinic.php:10-36` (tanpa field); hanya cuti per dokter | Booking tetap masuk saat klinik tutup |
| P1-8 | Tidak ada reschedule dari panel | `routes/web.php:171-179`; `BookingController@cancel:340+` | Pindah jadwal = batal + booking ulang (riwayat terpecah) |
| P1-9 | Booking bisa diselesaikan tanpa rekam medis, tanpa peringatan | `BookingController@complete:275-340`; `bookings/show.blade.php:59-88` | Kunjungan "selesai" tanpa dokumentasi klinis |
| P1-10 | Tidak ada notifikasi ke staf saat booking/pembayaran/permintaan baru | `FCMService` hanya ke pemilik; layout tanpa komponen notifikasi; `docs/PROGRESS.md:679` | Staf buta terhadap pekerjaan masuk sampai membuka menu |
| P1-11 | Void rekam medis tidak memeriksa legal hold | `MedicalRecordController@destroy:724-760` (`void()` di `MedicalRecord.php:401-409`) | Rekam medis dalam sengketa bisa dibatalkan |
| P1-12 | Status Midtrans "belum diatur" tidak muncul di dashboard/pembayaran | `PaymentSettingsController:33-75`; HTML `/admin/payments` tanpa info | Pasien gagal bayar DP tanpa pemilik tahu penyebabnya |
| P1-13 | Tidak ada pengingat/tagihan melengkapi kredensial | `routes/console.php` (tidak ada job terkait) | Klinik bisa berbulan-bulan tanpa pembayaran online |
| P1-14 | Penawaran layanan kedaluwarsa tidak pernah berubah status | `ServiceRequest.php:205-210`; `routes/console.php`; `service-requests/show.blade.php:148` | Daftar penawaran mati menumpuk, tidak bisa dibedakan |
| P1-15 | Tidak ada peringatan tenggat permintaan PDP di panel | `PrivacyRequestController`; command `ListOverduePrivacyRequests` tidak tersambung ke UI | Risiko melewati batas waktu UU PDP |
| P1-16 | Status pickup Pet Shop tidak terlihat (padahal bisa diatur pemilik) | `location-fields.blade.php:156-161` (via `klinik.blade.php:98`); `Api/PetShopClinicController:104` | Klinik tidak muncul sebagai lokasi pickup tanpa penjelasan |
| P1-17 | Status merchant/pembayaran online Pet Shop tidak terlihat | `PetShopMerchantController` (super admin); dashboard Pet Shop tanpa status | Pesanan online gagal tanpa info di sisi klinik |
| P1-18 | Ulasan klinik tidak bisa dibaca/dibalas pemilik | `routes/api.php:65, 200`; tidak ada route/views admin | Reputasi tidak terkelola; keluhan pasien tak terjawab |
| P1-19 | Audit log tanpa filter/tanggal/pengguna/ekspor | `DashboardController@auditLogs:443-451`; HTML ter-render tanpa form filter | Investigasi insiden tidak praktis |
| P1-20 | Perubahan email admin tanpa verifikasi email baru | `AdminAuthController@updateProfile:865-882` | Pengambilalihan akun lewat sesi yang menyala |

### P2 — 18 temuan

| ID | Temuan | Bukti |
|---|---|---|
| P2-1 | "Server demo menyala" hardcode | `welcome.blade.php:96-99` |
| P2-2 | Statistik landing = 5 query di Blade, agregat semua klinik, tanpa cache | `welcome.blade.php:76-90` |
| P2-3 | Tidak ada halaman direktori klinik publik/kebijakan privasi bertaut | `routes/api.php:62` ada, view `privacy/` tidak ditautkan di `/` |
| P2-4 | Nomor izin tidak diminta saat pendaftaran | `join-request.blade.php:776-833`; DB `license_number = NULL` |
| P2-5 | Tidak ada penanda kelengkapan profil klinik | `klinik.blade.php`; `ClinicDiscoveryService:229` |
| P2-6 | Jadwal dokter hanya satu rentang jam untuk semua hari | `doctors/edit.blade.php:118-129`; `Doctor::available_days` |
| P2-7 | Slot 30 menit hardcode, tanpa kuota/durasi per layanan | `DoctorScheduleService:23, 261` |
| P2-8 | Tidak ada peringatan STR/SIP kedaluwarsa di dashboard | `doctors/edit.blade.php:61-81`; command `ListCredentialReview` |
| P2-9 | Booking bentrok cuti hanya dihitung, tanpa aksi massal | `DoctorScheduleController@show:58-62` |
| P2-10 | Tidak ada riwayat perubahan harga layanan | `ServiceController` (tanpa view riwayat) |
| P2-11 | Antrian & papan jadwal tidak realtime | HTML ter-render tanpa polling; `docs/PROGRESS.md:317` |
| P2-12 | Tidak ada aksi massal & filter dokter di daftar booking | `bookings/index.blade.php` |
| P2-13 | Label KPI menyesatkan (Total Hewan = akun pemilik; Staf Aktif = dokter; Waitlist = booking pending) | `dashboard.blade.php:79-91`; `DashboardController:55, 60-63` |
| P2-14 | Walk-in pasien baru membuat akun tanpa akses aplikasi | `WalkInController@store:181-196` |
| P2-15 | Walk-in tanpa pilihan layanan/tarif (nominal manual) | `WalkInController@store:150-151, 199-200` |
| P2-16 | Entry point "buat rekam medis" tidak dijelaskan di menu Rekam Medis | `routes/web.php:195`; `medical-records/index.blade.php` |
| P2-17 | Tidak ada laporan bulanan terpadu yang bisa diunduh | Ekspor tersebar: `routes/web.php:179, 274, 197-198`; pet shop sales |
| P2-18 | Tidak ada analitik retensi/no-show | Dashboard hanya agregat pendapatan & booking |

### P3 — 12 temuan (ringkas)

`P3-1` login dokter juga tanpa lupa sandi · `P3-2` slug terkunci tanpa penjelasan UI · `P3-3` tidak ada info login terakhir staf · `P3-4` tidak ada mode uji/demo booking aman · `P3-5` tidak ada display nomor antrian untuk ruang tunggu · `P3-6` Ruang Klinis tanpa deskripsi tab · `P3-7` peringatan stok obat hanya di dashboard · `P3-8` tidak ada laporan pemakaian obat per dokter · `P3-9` pencarian permintaan layanan minim · `P3-10` tidak ada panduan di halaman permintaan privasi · `P3-11` ekspor penjualan Pet Shop hanya CSV · `P3-12` cache dashboard 5 menit tanpa label waktu.

---

## 25. Alur yang berhenti di tengah (dead ends) + cara reproduksi

### DE-1 — Lupa kata sandi
1. Logout. Buka `/admin/login`.
2. Cari tautan "Lupa kata sandi" → **tidak ada**.
3. Coba ingat sandi; tidak ada jalur alternatif di web.
**Putus di:** tidak ada endpoint/halaman reset untuk staf.

### DE-2 — Login saat permintaan masih pending
1. Selesaikan `/admin/register` (mode klinik baru atau join) sampai OTP terverifikasi.
2. Halaman status menampilkan "pending" (`join-request.blade.php:601-644`), lalu klik "Ke halaman login".
3. Login dengan email+sandi yang baru dibuat.
4. Hasil: "Login gagal: kredensial salah" (pesan generik), bukan "permintaan Anda masih diproses".
**Putus di:** `AdminAuthController@login:53-99` tidak melihat `ClinicJoinRequest`; halaman status hanya bisa dicapai dengan membuka `/admin/register` lagi.

### DE-3 — Approval tanpa kabar (jalur "gabung klinik")
1. Ajukan join ke klinik yang ada.
2. Super admin menyetujui.
3. Tidak ada email (hanya jalur `new_clinic` yang mengirim, `AdminAuthController:707-716`).
**Putus di:** notifikasi keputusan.

### DE-4 — Menambah/memberhentikan staf
1. Pemilik buka `/admin/users` → hanya ada "Tambah pasien".
2. Tidak ada tombol undang staf / nonaktifkan.
3. Coba hapus admin lain → ditolak `admin.cannot_delete_admin` (`UserController:236-241`).
**Putus di:** manajemen staf tidak ada; harus lewat super admin.

### DE-5 — Pembayaran online tidak pernah aktif
1. Klinik punya 43 booking; buka `/admin` dan `/admin/payments`.
2. Tidak ada satu pun peringatan bahwa Midtrans belum diatur.
3. Pasien mencoba bayar DP → gagal dengan pesan "Klinik ini belum mengatur pembayaran online."
**Putus di:** status kesiapan tidak pernah dikomunikasikan (hanya terlihat jika membuka `/admin/payment-settings`).

### DE-6 — Pasien menelepon untuk booking besok
1. Buka `/admin/bookings` → tidak ada tombol "Buat janji temu".
2. Buka `/admin/walk-ins` → selalu hari ini & jam sekarang.
**Putus di:** tidak ada form booking terjadwal.

### DE-7 — Pasien minta pindah jadwal
1. Buka detail booking → hanya ada Konfirmasi / Selesai / Batal.
2. Tidak ada "Pindahkan jadwal".
**Putus di:** reschedule hanya bisa dari aplikasi pasien dan hanya saat `pending`.

### DE-8 — Kunjungan selesai tanpa rekam medis
1. Buka booking `confirmed`.
2. Klik "Selesaikan" tanpa membuat rekam medis.
3. Berhasil; status jadi `completed`, tidak ada rekam medis, tidak ada peringatan.
**Putus di:** `BookingController@complete` tidak memeriksa `medicalRecord`.

### DE-9 — Penawaran layanan yang sudah mati
1. Admin membuat penawaran dengan masa berlaku.
2. Lewati tanggal berakhir; buka daftar permintaan.
3. Status tetap "Ditawarkan"; tidak ada scheduler yang mengubah ke `expired`.
**Putus di:** `isOfferExpired()` hanya dipakai API; tidak ada job/UI.

### DE-10 — Ulasan pasien tidak terbaca
1. Pasien mengirim ulasan klinik dari aplikasi (`POST /bookings/{id}/clinic-review`).
2. Cari menu ulasan di panel → tidak ada.
**Putus di:** tidak ada surface admin untuk `ClinicReview`.

### DE-11 — Pasien walk-in tidak bisa memakai aplikasi
1. Daftarkan walk-in pasien baru tanpa email (`owner_email` kosong).
2. Sistem membuat email `walkin.xxxx@petheal.local` + sandi acak (`WalkInController:181-196`).
3. Pasien tidak pernah bisa login; tidak ada undangan.
**Putus di:** tidak ada aktivasi akun.

---

## 26. Flow yang belum ada, tetapi seharusnya ada

Diurutkan berdasarkan rasio nilai/biaya.

| # | Flow yang hilang | Mengapa penting | Ukuran |
|---|---|---|---|
| 1 | **Lupa sandi web** | Tanpa ini, satu-satunya kegagalan akun = kehilangan bisnis | S |
| 2 | **Manajemen staf (undang/nonaktifkan/peran)** | Keamanan data + operasional harian | M |
| 3 | **Onboarding checklist "Persiapan klinik"** | Konversi klinik baru jadi bisa dipakai | S |
| 4 | **Notifikasi internal ke staf** (lonceng/badge) | Booking & pembayaran tidak terlewat | M |
| 5 | **Buat janji temu dari panel** | Kanal telepon/walk-in terjadwal | M |
| 6 | **Reschedule dari panel** | Permintaan paling sering dari pasien | S |
| 7 | **Status kesiapan (Midtrans, pickup, merchant, izin, profil)** di dashboard | Menghilangkan kejutan "kok gagal" | S |
| 8 | **Tutup klinik sementara / libur massal** | Menghindari booking di hari tutup | M |
| 9 | **Status & alasan di halaman login untuk pendaftar** | Menghilangkan dead-end ganda | S |
| 10 | **Ulasan klinik + balasan** | Reputasi & layanan | M |
| 11 | **Filter + ekspor audit log** | Investigasi & kepatuhan | S |
| 12 | **Penawaran layanan auto-expire + pengingat** | Daftar kerja tetap bersih | S |
| 13 | **Peringatan tenggat PDP di dashboard** | Kepatuhan UU 27/2022 | S |
| 14 | **Aktivasi akun pasien walk-in** | Riwayat medis tidak terbelah | S |
| 15 | **Pemisahan status klinik draft/aktif** | Klinik tidak tayang sebelum siap | M |
| 16 | **Jadwal per hari (bukan satu rentang)** | Realitas jam praktik klinik | M |
| 17 | **Konfigurasi slot/kuota/durasi** | Efisiensi jadwal | M |
| 18 | **Chat admin ↔ pemilik hewan** | Satu kanal resmi, bukan WA pribadi | L |
| 19 | **Laporan bulanan terpadu + analitik retensi/no-show** | Pengambilan keputusan pemilik | M |
| 20 | **2FA + daftar sesi aktif** | Akun memegang data medis | M |

---

## 27. Catatan keamanan & tenancy dari sudut pandang pemilik

1. **Scoping `clinic_id` konsisten** di controller yang saya baca (booking, pembayaran, obat, pet shop, audit). Tidak ditemukan kebocoran lintas klinik pada halaman yang diuji. Ini kekuatan sistem dan harus dipertahankan saat menambah fitur baru.
2. **Middleware fail-closed** (`AdminAuth.php:47-60`) menendang staf tanpa klinik / klinik nonaktif. Bagus, dan berlaku juga saat klinik ditangguhkan di tengah sesi.
3. **Risiko utama bukan isolasi data, melainkan pemberian akses**: join request bebas (C-3) + tidak ada penghentian akses staf (F-1). Isolasi antar-klinik rapi, tetapi di dalam satu klinik, kontrol siapa yang boleh masuk lemah.
4. **Email = identitas login** tetapi bisa diubah tanpa verifikasi (U-1). Ini jalur eskalasi dalam satu sesi.
5. **Pemilik bisa mem-void rekam medis** tanpa legal hold (K-2); jejak revisi ada, tetapi penjaga kebijakan belum.
6. **Kredensial super admin di halaman publik** (A-1) membuat semua poin di atas tidak relevan bila di-deploy apa adanya.
7. **OTP email untuk ganti sandi** sudah tepat (`PasswordOtpFlow`, throttle 2/menit & 10/hari). Pertahankan, dan pakai pola yang sama untuk reset sandi.

---

## 28. Inkonsistensi label & angka (ringkas)

| Lokasi | Yang tertulis | Yang sebenarnya |
|---|---|---|
| Dashboard kartu 3 | "Total Hewan / Total Pets" | Jumlah **akun pemilik** (`DashboardController:60-62`) |
| Dashboard kartu 4 | "Staf Aktif / Active Staff" | Jumlah **dokter aktif** saja (`DashboardController:63`) |
| Dashboard kartu 2 | "Daftar Tunggu / Waitlist" | Jumlah booking `pending` (`DashboardController:55`), bukan antrian |
| Landing | "Server demo menyala" | Teks statis (tidak mengecek `/api/health`) |
| Landing | "Angka asli dari database demo" | Agregat semua klinik, bukan angka klinik yang sedang dilihat |
| Login | "diverifikasi < 24 jam" | Tidak ada SLA/notifikasi apa pun |
| `/admin/medicines/disposals` | Menu lama | Redirect ke mutasi stok (sengaja, tapi tidak ada label "dialihkan") |

---

## 29. Rencana perbaikan yang disarankan

### Sprint 1 — "Jangan sampai pemilik terkunci" (1–2 hari)
1. Halaman **lupa sandi** + reset (pakai `OtpService::PURPOSE_RESET`, jangan bikin mekanisme baru). *(P0-2)*
2. Hapus/batasi kredensial demo di landing. *(P0-1)*
3. Cek `ClinicJoinRequest` saat login → tampilkan status pending/ditolak + alasan. *(P1-2)*
4. Email keputusan untuk **kedua** jalur join + notifikasi ke super admin saat ada permintaan baru. *(P1-3, P1-4)*
5. Verifikasi email saat mengganti email admin + audit log. *(P1-20)*

### Sprint 2 — "Staf & kesiapan klinik" (3–5 hari)
6. Tab **Staf**: undang via token (pola `DoctorController@invite`), nonaktifkan, ubah peran, audit log, dan middleware menolak staf nonaktif. *(P0-4, P0-3)*
7. Panel **Persiapan klinik** di dashboard dengan 6 langkah + CTA di setiap empty state. *(P0-6)*
8. Panel **Status kesiapan**: Midtrans, pickup, merchant Pet Shop, izin, profil, jam buka. *(P1-12, P1-16, P1-17, P2-5)*
9. Status publikasi klinik (`draft` → `active`). *(P1-5)*
10. Tautan panduan Midtrans + 4 langkah ringkas. *(P1-6)*

### Sprint 3 — "Operasional harian" (5–7 hari)
11. **Notifikasi internal** ke staf (lonceng + badge menu + polling 30 detik). *(P1-10, P3-7)*
12. **Buat janji temu** dari panel + **reschedule** dengan validasi slot + riwayat. *(P0-5, P1-8)*
13. Wajibkan/konfirmasi rekam medis sebelum `complete`. *(P1-9)*
14. **Tutup klinik sementara** + daftar booking bentrok + aksi batal massal. *(P1-7)*
15. Legal hold check sebelum void rekam medis. *(P1-11)*
16. Filter + ekspor audit log. *(P1-19)*

### Sprint 4 — "Nilai tambah & kepatuhan" (5–7 hari)
17. Ulasan klinik + balasan + rating di dashboard. *(P1-18)*
18. Auto-expire penawaran layanan + pengingat. *(P1-14)*
19. Peringatan tenggat PDP. *(P1-15)*
20. Aktivasi akun pasien walk-in. *(P2-14)*
21. Laporan bulanan terpadu (kunjungan/dokter/pendapatan/batal/no-show) + ekspor. *(P2-17, P2-18)*
22. 2FA opsional + daftar sesi aktif. *(U-2)*

Estimasi kasar: Sprint 1–2 sudah mengubah pengalaman pemilik klinik dari "bisa dipakai" menjadi "aman dipakai", tanpa menyentuh model tenancy.

---

## 30. Checklist verifikasi ulang (setelah perbaikan)

- [ ] `/admin/login` punya tautan "Lupa kata sandi" dan reset berhasil dengan kode OTP.
- [ ] Landing tidak memuat kredensial akun apa pun.
- [ ] Permintaan pending: login menampilkan status + alasan, bukan "kredensial salah".
- [ ] Approval jalur "join" mengirim email; penolakan mengirim alasan.
- [ ] Pemilik bisa mengundang staf, menonaktifkannya, dan staf nonaktif langsung tertolak di request berikutnya.
- [ ] Dashboard klinik baru menampilkan checklist dengan 6 tautan yang berfungsi.
- [ ] Dashboard menampilkan status Midtrans/pickup/merchant (bukan hanya di halaman pengaturan).
- [ ] Klinik baru tidak muncul di `/public/clinics` sebelum diaktifkan pemilik.
- [ ] Watchdog: buat 1 booking baru → staf menerima notifikasi tanpa refresh.
- [ ] Pemilik bisa membuat booking untuk besok, lalu memindahkannya; kedua aksi tercatat di audit log.
- [ ] `complete` tanpa rekam medis memunculkan konfirmasi eksplisit dan tercatat.
- [ ] Void rekam medis ber-legal-hold ditolak dengan pesan jelas.
- [ ] Filter audit log (tanggal/aksi/pengguna) dan ekspor CSV bekerja.
- [ ] Ulasan klinik terlihat + bisa dibalas.
- [ ] Penawaran lewat `offer_valid_until` otomatis menjadi `expired` dan hilang dari daftar aktif.
- [ ] Perubahan email admin memerlukan konfirmasi email baru.
- [ ] Semua 28 halaman crawl tetap 200 dan tetap ter-scope per klinik.

---

## 31. Lampiran

### 31.1 Peta berkas yang dibaca (utama)

```
routes/web.php
app/Http/Middleware/AdminAuth.php
app/Providers/AppServiceProvider.php
app/Http/Controllers/Admin/AdminAuthController.php
app/Http/Controllers/Admin/DashboardController.php
app/Http/Controllers/Admin/BookingController.php
app/Http/Controllers/Admin/QueueController.php
app/Http/Controllers/Admin/WalkInController.php
app/Http/Controllers/Admin/DoctorController.php
app/Http/Controllers/Admin/DoctorScheduleController.php
app/Http/Controllers/Admin/UserController.php
app/Http/Controllers/Admin/MedicalRecordController.php
app/Http/Controllers/Admin/PaymentController.php
app/Http/Controllers/Admin/PaymentSettingsController.php
app/Http/Controllers/Admin/ServiceRequestController.php
app/Http/Controllers/Admin/PrivacyRequestController.php
app/Http/Controllers/Admin/PetShop*Controller.php
app/Http/Controllers/Api/BookingController.php
app/Http/Controllers/Api/AuthController.php
app/Http/Controllers/Api/PetShopClinicController.php
app/Models/Clinic.php, Booking.php, ServiceRequest.php, MedicalRecord.php, ClinicPaymentAccount.php
app/Services/DoctorScheduleService.php, QueueService.php, ClinicDiscoveryService.php, ServiceRequestService.php
resources/views/welcome.blade.php
resources/views/layouts/admin.blade.php
resources/views/admin/auth/login.blade.php
resources/views/admin/auth/join-request.blade.php
resources/views/admin/dashboard.blade.php
resources/views/admin/settings.blade.php + partials/{akun,keamanan,klinik}.blade.php
resources/views/admin/clinics/partials/location-fields.blade.php
resources/views/admin/{bookings,doctors,medical-records,service-requests,payments,pet-shop}/**
resources/lang/{id,en}/dashboard.php
routes/console.php
docs/PROGRESS.md, docs/MIDTRANS_CLINIC_ADMIN_GUIDE.md
```

### 31.2 Matriks cakupan

| Modul | Dibaca kode | Dibuka live | Ada aksi | Catatan |
|---|---|---|---|---|
| Landing `/` | ✅ | ✅ | — | kredensial bocor |
| Login | ✅ | ✅ | ✅ | tanpa lupa sandi |
| Registrasi/join | ✅ | ✅ (view) | ✅ | status & email putus |
| Dashboard | ✅ | ✅ | ✅ | tanpa onboarding |
| Pengaturan (3 tab) | ✅ | ✅ | ✅ | profil lengkap |
| Pengguna | ✅ | ✅ | ✅ | tanpa manajemen staf |
| Booking + jadwal | ✅ | ✅ | ✅ | tanpa create/reschedule |
| Antrian | ✅ | ✅ | ✅ | tanpa realtime |
| Walk-in/darurat | ✅ | ✅ | ✅ | akun pasien mati |
| Dokter + jadwal | ✅ | ✅ | ✅ | jadwal 1 rentang |
| Layanan | ✅ | ✅ | ✅ | tanpa riwayat harga |
| Obat & stok | ✅ | ✅ | ✅ | lengkap |
| Rekam medis | ✅ | ✅ | ✅ | tanpa legal hold |
| Ruang klinis | ✅ | ✅ | ✅ | istilah teknis |
| Permintaan layanan | ✅ | ✅ | ✅ | offer tak expire |
| Permintaan PDP | ✅ | ✅ | ✅ | tanpa tenggat |
| Pembayaran | ✅ | ✅ | ✅ | status tak terlihat |
| Pengaturan pembayaran | ✅ | ✅ | ✅ | tanpa panduan |
| Pet Shop | ✅ | ✅ | ✅ | status tak terlihat |
| Audit log | ✅ | ✅ | ⚠️ | tanpa filter |
| Ulasan | ✅ (API) | ❌ | ❌ | tidak ada di panel |

### 31.3 Cara mengulang audit ini

```bash
cd PetHeal_Backend
php artisan serve --host=127.0.0.1 --port=8000
# login sebagai clinic_admin (jangan pakai super admin)
# lalu buka 28 URL pada bagian 1.2
```

Untuk membaca state tanpa mengubah data:

```bash
php artisan tinker --execute="\$c=\App\Models\Clinic::find(1); echo \$c->name.PHP_EOL;"
php artisan tinker --execute="\$a=\App\Models\ClinicPaymentAccount::where('clinic_id',1)->first(); echo \$a->status.PHP_EOL;"
```

---

## 32. Penutup

Dari 18 perjalanan yang diuji sebagai pemilik klinik: **7 berjalan penuh, 7 berjalan dengan gesekan, 4 berhenti**, dan 1 modul (ulasan) sepenuhnya tidak ada di panel. Tidak ada halaman yang error — masalahnya adalah sambungan antar-halaman dan antar-peran.

Tiga perbaikan pertama yang paling mengubah keadaan, tanpa menyentuh arsitektur tenancy:

1. **Lupa sandi + status pendaftaran di halaman login** (mencegah kehilangan akun).
2. **Manajemen staf oleh pemilik** (menutup lubang akses dan ketergantungan pada super admin).
3. **Onboarding + status kesiapan + notifikasi internal** (membuat klinik baru benar-benar bisa beroperasi sendiri).

Semua temuan di dokumen ini berasal dari kode dan HTML ter-render pada 29 November 2026; tidak ada perubahan kode yang dilakukan pada sesi audit ini.

# Laporan Implementasi Fitur (putaran lanjutan)

> Dokumen kerja nyata: setiap bagian menyebut akar masalah yang **ditemukan di
> kode**, perubahan yang dilakukan, dan hasil pengujian yang benar-benar
> dijalankan. Bagian yang belum bisa diverifikasi (perangkat fisik) ditulis
> apa adanya di akhir.

Lingkungan saat dikerjakan: Windows, PHP 8.3.31, Laravel 12.76, MySQL 8 lokal
(`pet_heal` + `pet_heal_test`), Gradle 8.9 / AGP dengan JDK 17, Node 24,
Vite 7. **Tidak ada perangkat/emulator Android** (`adb` tidak tersedia) dan
tidak ada sesi browser otomatis, sehingga verifikasi perangkat tidak diklaim.

---

## 1. Pet Shop Android — umpan balik keranjang

### Akar masalah (dibuktikan dari kode)

`PetShopProductViewModel::addToCart()` sudah mengisi `notice` dan
`addedToCart`, tetapi `PetShopProductScreen` langsung membuangnya:

```kotlin
LaunchedEffect(uiState.notice) {
    uiState.notice?.let { viewModel.consumeNotice() }   // dibuang tanpa ditampilkan
}
```

`addedToCart` tidak pernah dibaca di UI. Jadi produk **benar-benar** masuk
keranjang, tetapi pengguna tidak melihat apa pun — termasuk ketika gagal
(stok kurang, beda klinik, varian habis).

### Implementasi

- `PetShopCartFeedback(id, message, isError, showCartAction)` pada state;
  `id` naik setiap hasil baru supaya pesan yang teksnya sama tetap tampil.
- Pesan hanya diterbitkan **setelah** `repository.addToCart()` mengembalikan
  hasil. Tidak ada pesan sukses optimistis.
- Pesan berbeda untuk baris baru (`Produk berhasil ditambahkan ke keranjang.`)
  dan penambahan jumlah (`Jumlah X di keranjang menjadi N.`).
- Penjaga ketuk ganda 600 ms + `currentSnackbarData?.dismiss()` sebelum
  menampilkan pesan baru → tidak ada tumpukan Snackbar.
- Snackbar punya aksi **"Lihat Keranjang"** (membuka keranjang), `withDismissAction`,
  jarak 96 dp dari bilah pembelian + `navigationBarsPadding()`, dan tag stabil
  `petshop_product_cart_snackbar` untuk pengujian.
- Jalur galat dari repository (stok, klinik berbeda, varian habis, jumlah tidak
  valid, produk tidak tersedia) memakai Snackbar yang sama dengan `isError`.

### Berkas

`ui/screens/petshop/PetShopProductViewModel.kt`,
`ui/screens/petshop/PetShopProductScreen.kt`.

### Pengujian

`./gradlew assembleDebug lintDebug testDebugUnitTest` → lihat §10.

---

## 2. Web — penguncian tombol Turnstile

### Akar masalah

1. `partials/human-verification.blade.php` memakai callback **global** tunggal
   (`hvTurnstileOk`). Dua form ber-Turnstile di satu halaman saling menimpa
   (yang terakhir menang), dan `mark()` mengubah **semua** kartu di halaman.
2. Token kedaluwarsa hanya mengganti label menjadi "Gagal" tanpa pesan; tidak
   ada bedanya dengan "gagal dimuat".
3. Tombol hanya `disabled`. Tekan **Enter** di kolom teks tetap memicu implicit
   submission sehingga permintaan terkirim tanpa verifikasi (server tetap
   menolak, tetapi UX-nya menyesatkan).
4. Server hanya memanggil siteverify: tidak ada pemeriksaan **aksi**, **hostname**,
   maupun **replay**.

### Implementasi web

- Callback unik per kartu (`hvOk<hvUid>`), sehingga penguncian hanya berlaku
  untuk form milik kartu tersebut.
- Empat keadaan eksplisit: `Menunggu` → `Terverifikasi` → `Kedaluwarsa`
  (chip kuning + pesan "Selesaikan ulang") → `Gagal`/`Gagal dimuat`
  (pesan + jalur soal alternatif dibuka otomatis setelah ±12 detik).
- Semua `button/input[type=submit]` dalam form ikut dikunci, `aria-disabled`
  di-set, dan `submit` dicegat selama verifikasi belum selesai (menutup celah
  Enter).
- Skrip lain yang membuka semua tombol (hitungan kunci perangkat setelah salah
  sandi) memicu `petheal:hv-relock` → tombol form ber-Turnstile tetap terkunci.

### Implementasi server

`TurnstileService::verify($token, $ip, array $allowedActions, array $allowedHostnames)`:

- **Replay**: `Cache::has('turnstile:used:'.sha256(token))` → `replayed_token`;
  token ditandai terpakai hanya **setelah** Cloudflare menyetujui (5 menit).
- **Aksi**: `action` dari siteverify harus termasuk daftar yang sah.
  `HumanVerificationGate` mengizinkan `<purpose>`, alias halaman login bersama
  (`login` untuk `admin_login`/`doctor_login`), dan `auth` (widget Android).
- **Hostname**: `TURNSTILE_ALLOWED_HOSTNAMES` bila diisi; bila kosong dipakai
  host request + host `APP_URL`/`ASSET_URL`.
- Metadata yang tidak dikirim Cloudflare (mis. respons lama) tidak memblokir —
  mencegah penguncian massal tanpa alasan.
- Secret key tetap hanya di server; tidak ada perubahan pada kontrak klien.

### Berkas

`app/Services/TurnstileService.php`, `app/Services/HumanVerificationGate.php`,
`config/services.php`, `resources/views/partials/human-verification.blade.php`,
`resources/views/admin/auth/login.blade.php`, `docs/VERIFIKASI_MANUSIA.md`.

### Pengujian

`tests/Feature/TurnstileHardeningTest.php` — 11 test (lihat §9).

---

## 3. Portal dokter — lencana belum dibaca "Pesan Pemilik"

### Akar masalah

Sidebar tidak punya penghitung apa pun. Yang tersedia hanya long-poll **per
percakapan** (`doctor.chats.poll`) dan lonceng notifikasi; tidak ada endpoint
agregat, sehingga dokter harus membuka halaman chat untuk tahu ada pesan baru.
Tidak ada konfigurasi Broadcasting/Reverb/Pusher di proyek.

### Implementasi

- **Endpoint** `GET /doctor/chats/unread-count` → `DoctorChatController::unreadTotal`.
  Satu query agregat (`withCount` di atas `chat_messages`), dibatasi
  `doctor_id` + `clinic_id` dokter yang login, mengecualikan
  `sender_role = doctor`. Mengembalikan `unread` total + rincian per percakapan.
- **Status baca** tetap lewat satu pintu `ChatService::markRead()`, dipakai
  `show()`, `poll()`, dan `send()`.
- **UI** lencana pil di samping "Pesan Pemilik" (`[data-chat-badge]`),
  `hidden` saat 0, `99+` untuk angka besar, `aria-label` dari katalog bahasa.
  Saat sidebar diciutkan lencana diganti titik (`.nav-link.has-unread::after`).
- **Klien** `resources/js/admin/chat-badge.js`: poll 15 detik saat tab terlihat,
  segar saat `visibilitychange`/`pageshow`/`focus`/`online`, sinyal
  `petheal:chat-sync` dari halaman percakapan, sinkron antar-tab lewat
  `BroadcastChannel`. Angka tidak pernah dinaikkan sendiri oleh klien.
- Dokumentasi mekanisme & batasnya: `docs/CHAT_REALTIME.md`.

### Pengujian

`tests/Feature/DoctorChatUnreadBadgeTest.php` — 7 test. Lihat §9.

---

## 4. Android — kunci biometrik rekam medis

### Akar masalah (empat penyebab nyata)

1. **Tidak ada penanganan exception.** `BiometricPrompt.authenticate()` dapat
   melempar `IllegalArgumentException`/`IllegalStateException` (kombinasi
   autentikator tidak didukung OEM, atau FragmentManager belum siap). Dulu tidak
   ditangkap → alur mati tanpa pesan.
2. **Prompt diminta terlalu awal.** `LaunchedEffect` memanggil prompt saat
   composable pertama kali tersusun; Activity belum tentu `RESUMED`, sehingga
   transaksi dialog ditolak dan dialog tidak pernah muncul.
3. **Kegagalan tidak terlihat.** Callback `onFailed` di gerbang hanya `{ }`
   untuk prompt manual dan `{ }` untuk prompt otomatis. Pengguna menutup prompt,
   salah sidik jari, atau kena lockout → layar tetap sama tanpa penjelasan.
4. **Dua sumber status terbuka.** `MedicalRecordsScreen` memakai flag
   `remember` sendiri, sedangkan detail/lab memakai `MedicalRecordAccessSession`.
   Membuka kunci di satu layar tidak berlaku di layar lain, dan status tidak
   dibersihkan saat logout (hanya saat 401).

### Implementasi

- `util/BiometricLock.kt` ditulis ulang:
  - `availability()`/`availabilityMessage()` memetakan hasil
    `BiometricManager` (no hardware, belum terdaftar, sensor sibuk, butuh update
    keamanan, tidak didukung) menjadi kalimat yang bisa ditindaklanjuti;
  - `prompt()` mengembalikan `Boolean`, menolak berjalan bila Activity belum
    `RESUMED`, hanya mengizinkan **satu** prompt aktif (AtomicBoolean), dan
    menangkap semua exception dengan fallback autentikator biometrik saja;
  - setiap `ERROR_*` dipetakan ke pesan spesifik; pembatalan pengguna
    **tidak** pernah membuka kunci; `onAuthenticationFailed` memberi pesan
    "sidik jari tidak dikenali" tanpa menutup prompt.
- `ui/security/MedicalRecordAccessGate.kt`:
  - menunggu lifecycle `ON_RESUME` (observer) sebelum prompt otomatis, sekali
    per kunjungan layar;
  - menampilkan `errorMessage` (`data-test` `medical_record_gate_error`) dan
    tombol "Coba lagi";
  - perangkat tanpa sidik jari/PIN: pesan panduan + tombol "Buka pengaturan
    keamanan perangkat" — konten tetap tidak dirender (tanpa bypass).
- `MedicalRecordsScreen.kt` memakai `MedicalRecordLockViewModel` + sesi bersama
  (bukan flag lokal) dan menampilkan pesan galat pada layar terkunci.
- `AccountDataJanitor.clearAccountScopedData()` menutup sesi
  (`MedicalRecordAccessSession.lock()`) sehingga logout **dan** sesi 401
  membersihkan status terbuka; proses mati juga menutupnya (hanya di memori).

### Pengujian

209 unit test + kompilasi instrumentasi (`assembleDebugAndroidTest`) + 2 kasus
UI baru pada `MedicalRecordGateUiTest`. Uji di perangkat fisik **belum**
dijalankan (tidak ada perangkat di lingkungan ini).

---

## 5. Orientasi portrait

Sudah benar sejak putaran sebelumnya dan diverifikasi ulang:

```
aapt2 dump xmltree app-debug.apk --file AndroidManifest.xml
  MainActivity → screenOrientation = 1 (portrait)
```

- Satu-satunya activity milik aplikasi adalah `MainActivity` (`screenOrientation="portrait"`),
  jadi rotasi tidak mengubah tampilan di layar mana pun, termasuk dialog,
  WebView pembayaran, dan pemulihan proses.
- Activity lain di manifest gabungan berasal dari library (Google Sign-In,
  Firebase Auth, Compose preview, Play Core). Itu bukan antarmuka PetHeal dan
  tidak dikunci agar alur OAuth pihak ketiga tidak rusak.
- Tidak ada trik orientasi di composable (sesuai aturan proyek).

---

## 6. Resep profesional (cari obat, baris dinamis, biaya otomatis, stok)

### Akar masalah

- Pemilihan obat memakai `<select>` berisi **seluruh** inventori klinik yang
  dikirim di HTML; tidak ada pencarian ketik. Klinik dengan ratusan obat harus
  menggulir daftar panjang, dan setiap form rekam medis membawa payload besar.
- Belum ada tombol hapus baris — dokter tidak bisa membatalkan satu baris obat.
- Subtotal per obat tidak terlihat; hanya total di kolom `medicine_cost`.
- Baris dengan obat dipilih tetapi jumlah 0 **dilewati diam-diam** (tidak
  tersimpan, stok tidak berkurang) tanpa pesan → dokter mengira obat diresepkan.

### Implementasi

**Backend**

- `App\Services\MedicineSearchService` (baru): pencarian per klinik, maksimal
  50 baris, `LIKE` di-escape (`%`, `_`, `\`), urut awalan nama, payload berisi
  `price`, `stock`, `dispensable_stock` (batch belum ED), `available`,
  `expiry_date`, `unit`, `drug_class`.
- `Doctor\MedicineSearchController` (klinik dari dokter login) dan
  `Admin\MedicineSearchController` (klinik dari sesi; super admin tanpa klinik
  mendapat `clinic_required`) + route `doctor/medicines/search` dan
  `admin/medicines/search` (didaftarkan sebelum resource `medicines`).
- `PrescriptionService::syncForRecord()`: baris berisi obat dengan jumlah ≤ 0
  kini melempar pesan yang jelas (transaksi dibatalkan), bukan dilewati diam-diam.
- Validasi `prescription.*.quantity` diberi batas atas `100000` (dokter & admin).
- Anotasi tipe relasi `Medicine::batches()`, `User::doctor()`, `Doctor::clinic()`
  agar agregasi `withSum(['batches as …'])` lolos analisis statis.

**Yang sudah ada dan dipertahankan** (bukan dibuat ulang): transaksi
`DB::transaction`, penguncian baris `lockForUpdate()` di `MedicineStockService`,
FEFO per batch, penolakan batch kedaluwarsa, pencatatan
`medicine_stock_movements`, pengembalian stok saat koreksi
(`restoreForMedicalRecord`), dan perlindungan kiriman ganda lewat rekam medis
per-booking + restore/re-consume.

**Frontend** (`partials/prescription-fields.blade.php` + `prescription-row.blade.php`)

- Combobox ARIA (`role="combobox"` + `role="listbox"`, `aria-activedescendant`,
  `aria-expanded`) dengan pencarian ketik, debounce 220 ms, `AbortController`,
  cache per kata kunci, navigasi panah/Enter/Escape/Tab.
- Opsi menampilkan stok layak pakai, harga master, golongan; obat tanpa stok
  ditandai "stok habis" dan tidak bisa dipilih.
- Baris: tombol **Hapus**, subtotal per baris, peringatan bila jumlah melebihi
  stok, dan tombol **"Tambah obat lain"** (maks 20 baris, sama dengan aturan
  validasi server).
- Ringkasan: jumlah obat terpilih + total; `medicine_cost` terisi otomatis dan
  `readOnly` saat resep terisi (server tetap menghitung ulang).

**Harga & biaya:** klien hanya mengirim `medicine_id` + jumlah + instruksi.
`PrescriptionService` memakai `medicines.price` di server, dan
`record.medicine_cost` diisi total resep (atau isian manual bila resep kosong).
Tidak ada cara mengubah harga lewat payload — diuji.

### Pengujian

`tests/Feature/DoctorPrescriptionFlowTest.php` — 15 test (lihat §9).

---

## 7. Keamanan multi-klinik & regresi

- Semua query baru memakai `clinic_id` dari server (dokter login / sesi admin);
  tidak ada `clinic_id` yang dibaca dari request.
- Dokter tidak bisa mencari atau meresepkan obat klinik lain (validasi
  `Rule::exists(...)->where('clinic_id', …)` + pemeriksaan ulang di service).
- Tidak ada migration baru; tidak ada kolom/tabel yang dihapus.
- Kontrak API Android tidak berubah (tidak ada endpoint yang dihapus/diubah
  bentuknya; endpoint baru hanya web JSON internal).

---

## 8. Perubahan berkas (ringkas)

**Backend**

| Berkas | Perubahan |
| --- | --- |
| `app/Http/Controllers/Doctor/DoctorChatController.php` | `unreadTotal()` + `getAttribute` untuk agregat + tipe `Doctor` |
| `app/Http/Controllers/Doctor/MedicineSearchController.php` | baru |
| `app/Http/Controllers/Admin/MedicineSearchController.php` | baru |
| `app/Services/MedicineSearchService.php` | baru |
| `app/Services/PrescriptionService.php` | tolak jumlah ≤ 0 untuk baris berisi obat |
| `app/Services/TurnstileService.php` | replay, aksi, hostname |
| `app/Services/HumanVerificationGate.php` | daftar aksi/hostname + alias login |
| `app/Http/Controllers/Doctor/DoctorMedicalRecordController.php` | batas jumlah |
| `app/Http/Controllers/Admin/MedicalRecordController.php` | batas jumlah |
| `app/Models/{Medicine,User,Doctor}.php` | anotasi tipe relasi |
| `app/Services/DoctorScheduleService.php` | `@var mixed` agar tipe lama tetap sah |
| `config/services.php` | `allowed_hostnames`, `extra_actions` |
| `routes/web.php` | 3 route baru |
| `resources/views/layouts/admin.blade.php` | lencana sidebar dokter |
| `resources/views/partials/human-verification.blade.php` | penguncian per kartu + pesan status |
| `resources/views/admin/auth/login.blade.php` | sinyal `petheal:hv-relock` |
| `resources/views/doctor/chats/show.blade.php` | sinyal `petheal:chat-sync` |
| `resources/views/admin/medical-records/partials/prescription-{fields,row}.blade.php` | combobox, hapus baris, subtotal, total |
| `resources/js/admin/chat-badge.js` (baru), `resources/js/app.js` | lencana |
| `resources/css/app.css` | `.sidebar-badge` + mode ciut |
| `resources/lang/{id,en}/doctor.php` | label aksesibel lencana |
| `public/build/**` | hasil `npm run build` |

**Android**

| Berkas | Perubahan |
| --- | --- |
| `ui/screens/petshop/PetShopProductViewModel.kt` | feedback keranjang |
| `ui/screens/petshop/PetShopProductScreen.kt` | Snackbar + aksi |
| `util/BiometricLock.kt` | ditulis ulang |
| `ui/security/MedicalRecordAccessGate.kt` | lifecycle-aware, pesan galat, fallback panduan |
| `ui/screens/medicalrecord/MedicalRecordsScreen.kt` | sesi bersama + pesan galat |
| `data/local/AccountDataJanitor.kt` | tutup sesi rekam medis |
| `app/src/androidTest/.../MedicalRecordGateUiTest.kt` | 2 kasus baru |

---

## 9. Hasil pengujian (benar-benar dijalankan)

| Perintah | Hasil |
| --- | --- |
| `php vendor/bin/phpunit --do-not-fail-on-warning` (backend penuh) | **OK — 865 test, 7708 assertion** (4m22s) |
| `--filter` 5 kelas terkait (chat badge, turnstile, resep, portal dokter, cache turnstile) | **OK — 47 test, 178 assertion** |
| `vendor/bin/pint --test` | **PASS — 664 berkas** |
| `vendor/bin/phpstan analyse` (level 5) | **OK — no errors** |
| `php artisan view:cache` | **OK** (semua Blade dikompilasi) |
| `npm run build` (Vite) | **OK** (app.js + app.css dibangun ulang) |
| `./gradlew assembleDebug --offline` | **BUILD SUCCESSFUL** |
| `./gradlew testDebugUnitTest lintDebug --offline` | **SUCCESS — 209 test / 0 gagal; lint 0 error, 100 warning** |
| `./gradlew assembleDebugAndroidTest --offline` | **BUILD SUCCESSFUL** (kompilasi tes UI baru) |
| `bash tools/check_design_system.sh` | **Lulus** (512/1300/175/336) |
| `aapt2 dump xmltree` APK debug | `MainActivity` `screenOrientation=1` (portrait) |

Test baru:

- `tests/Feature/DoctorChatUnreadBadgeTest.php` — 7 test
- `tests/Feature/DoctorPrescriptionFlowTest.php` — 15 test
- `tests/Feature/TurnstileHardeningTest.php` — 11 test

---

## 10. Ringkasan status

| Fitur | Implementasi | Automated Test | Manual Verification | Status |
|---|---|---|---|---|
| PetShop cart feedback | Snackbar + aksi "Lihat Keranjang", anti dobel, pesan galat | Tidak ada unit test UI (butuh perangkat); build + lint lulus | Belum di perangkat (tidak ada `adb`) | **Implemented, build-verified** |
| Cloudflare button gating | Kunci per kartu, expired/gagal, anti-Enter; server: replay/aksi/hostname | 11 test fitur | Halaman login/lupa sandi diambil lewat HTTP 200 + markup diperiksa | **Implemented, tested (server)** |
| Doctor unread badge | Endpoint agregat + lencana sidebar + poll/broadcast channel | 7 test fitur | Markup & endpoint diuji lewat HTTP di test; polling JS belum dijalankan di browser | **Implemented, tested (backend)** |
| Biometric medical-record lock | Prompt lifecycle-aware, satu prompt, pesan galat, tanpa bypass, sesi dibersihkan saat logout | 2 kasus UI baru (kompilasi) + sesi diuji di unit test | Belum di perangkat | **Implemented, build-verified** |
| Portrait orientation | `screenOrientation="portrait"` pada satu-satunya activity aplikasi | – | APK diperiksa dengan `aapt2` | **Configuration verified** |
| Searchable prescription | Combobox ARIA + endpoint pencarian per klinik | 5 test pencarian (isolasi klinik, stok, ED) | Belum di browser | **Implemented, tested (backend)** |
| Dynamic prescription rows | Tambah/hapus baris, maks 20, subtotal per baris | 15 test alur resep | Belum di browser | **Implemented, tested (backend)** |
| Automatic medication cost | Total server + tampilan otomatis + `readOnly` | Test memastikan harga palsu dari klien diabaikan | Belum di browser | **Implemented, tested (backend)** |
| Inventory deduction | Transaksi + lock + FEFO + mutasi + rollback + anti dobel | Test stok, rollback, retry, koreksi, FEFO | Belum di perangkat/browser | **Implemented, tested (backend)** |

### Risiko / batasan yang belum tertutup

1. **Tidak ada verifikasi perangkat fisik Android** (fingerprint sukses/gagal,
   cancel, tanpa pendaftaran, rotasi). Semua perilaku di atas disusun dari kode
   dan API AndroidX, bukan hasil uji di perangkat.
2. **Polling lencana** punya jeda maksimum 15 detik pada tab aktif, dan berhenti
   saat tab tidak terlihat (menyegar saat dibuka). Ini disengaja; lihat
   `docs/CHAT_REALTIME.md`.
3. **Combobox resep** membutuhkan JavaScript. Tanpa JavaScript, pemilihan obat
   tidak tersedia (dinonaktifkan dengan peringatan `<noscript>`); menulis resep
   sebagai teks pada kolom catatan tetap bisa.
4. **Uji browser otomatis** (Playwright) tidak dijalankan pada sesi ini; klaim
   "tampil benar" hanya untuk markup/HTTP, bukan visual.
5. `TurnstileService` menandai token terpakai di cache aplikasi. Bila dua
   permintaan identik benar-benar bersamaan, `Cache::has()` + `Cache::put()`
   bukan operasi atomik pada semua driver; Cloudflare tetap menolak token
   kedua (`timeout-or-duplicate`), jadi tidak ada celah keamanan — hanya pesan
   galat yang bisa berbeda.

---

## 11. Susulan: audit nyata Turnstile di browser (temuan tambahan)

Setelah laporan "Cloudflare tidak muncul di web", halaman `/admin/login`
dijalankan di Chrome headless. Ditemukan **tiga bug nyata** yang membuat
penguncian tombol tidak pernah bekerja (dan satu masalah konfigurasi Cloudflare):

1. **Skrip keluar lebih awal.** Kartu dan `<script>` adalah saudara
   (`</div>` kartu → `<style>` → `<script>`), sehingga
   `script.closest('.hv-card')` = `null` dan seluruh blok penguncian tidak
   dijalankan. Diperbaiki dengan `nearestCard()`.
2. **Daftar tombol submit kosong.** Partial disisipkan sebelum tombol, jadi
   query saat skrip berjalan tidak menemukan apa pun. Diperbaiki dengan
   `submitButtons()` yang di-query ulang setiap kali.
3. **Kunci balik dari callback gagal.** Turnstile memanggil
   `data-error-callback` berulang kali (error 110200), sehingga tombol yang
   baru terbuka lewat soal alternatif langsung terkunci lagi. Diperbaiki
   dengan penjaga `fallbackActive`/`verified`.
4. **CSP** belum memuat `https://challenges.cloudflare.com`
   (`script-src`/`frame-src`) — ditambahkan agar tidak mematikan Turnstile saat
   CSP mulai ditegakkan.
5. **`ERR_NGROK_8012`** bukan bug aplikasi: server Laravel di port 8000 mati
   (proses PHP dihentikan saat membersihkan server uji). Server dijalankan
   ulang dan tunnel diverifikasi: `GET https://…ngrok-free.dev/api/health` → 200.

Status widget Cloudflare: **110200 = hostname belum terdaftar pada widget**
(`127.0.0.1`, `localhost`, atau domain ngrok). Selama belum didaftarkan, widget
tidak akan tampil; jalur soal alternatif tetap membuka akses (terbukti:
`POST /admin/login → 302` + pesan kredensial salah).

API baru untuk cek cepat di browser:

```js
// di console halaman login
document.querySelector('[data-hv-fallback] .hv-input').value = '1';
document.querySelector('[data-hv-fallback] .hv-input')
  .dispatchEvent(new Event('input', { bubbles: true }));
document.querySelector('button#submitBtn').disabled; // harus false
```

---

## 12. Susulan: combobox obat = KETIK **dan** DROPDOWN

Permintaan lanjutan: kolom obat harus bisa **diketik sekaligus** membuka
dropdown. Sebelumnya hanya jalur "ketik" yang berjalan (daftar baru muncul
setelah ada input; tombol panah pun tidak membuka apa pun).

Perubahan:

- `resources/views/admin/medical-records/partials/prescription-row.blade.php`:
  input dibungkus `.relative` + tombol panah `[data-medicine-toggle]`
  (`expand_more`, `aria-label="Tampilkan daftar obat klinik"`), listbox
  diposisikan tepat di bawah input. Placeholder menjadi
  "Klik atau ketik nama obat…".
- `prescription-fields.blade.php`: `openList()` baru — membuka daftar tanpa
  mengetik (20 obat pertama urut nama), dan menampilkan **daftar penuh** bila
  sudah ada obat terpilih (supaya bisa diganti). Pemicu: klik panah, klik
  kolom, fokus lewat Tab, dan tombol panah bawah/atas. Ada jeda
  `suppressUntil` 350 ms agar daftar tidak langsung terbuka lagi setelah
  memilih.
- Endpoint `doctor.medicines.search` tanpa `q` sudah mengembalikan daftar
  (diuji: 20 baris maksimum, urut nama, obat nonaktif tidak ikut).

Verifikasi interaksi (Chrome headless, harness statis berisi markup + skrip
yang sama, data palsu, dihapus setelah uji):

| Langkah | Hasil |
| --- | --- |
| Klik panah pada kolom kosong | daftar terbuka, **4 opsi**, `aria-expanded=true`, opsi memuat "Stok 42 tablet · Rp 2.500" |
| Ketik `melo` | tersaring **1 opsi**; "Meloxicam — stok habis", `aria-disabled=true` (tidak bisa dipilih) |
| Tab | daftar tertutup |
| Panah bawah + Enter | terpilih "Amoxicillin 500mg", id tersimpan, subtotal Rp 2.500, total Rp 2.500, **Biaya obat** terisi otomatis + read-only |
| Klik panah lagi | daftar **penuh** terbuka (4 opsi) untuk mengganti obat |
| Jumlah 2 | subtotal & total Rp 5.000 |
| "Tambah obat lain" | baris ke-3 muncul dan dropdown-nya berfungsi (4 opsi) |

Unit test tambahan (`DoctorPrescriptionFlowTest`): pencarian tanpa kata kunci
mengembalikan daftar dropdown, obat nonaktif tidak pernah muncul, dan markup
`data-medicine-toggle` + placeholder "Klik atau ketik nama obat" ada di form.
Total 17 test lulus.

---

## 13. Tombol form web: MATI dari server, bukan hanya dari JavaScript

Laporan pengguna: di halaman login tombol **Masuk** masih bisa diklik sebelum
verifikasi Cloudflare selesai.

**Akar masalah:** penguncian hanya ada di JavaScript. Bila skrip tidak berjalan
atau tidak menemukan kartunya, HTML tetap mengirim tombol dalam keadaan aktif —
tidak ada lapisan cadangan di server.

**Perbaikan:** keadaan aman menjadi keadaan *default HTML*.

- Enam form ber-Turnstile kini merender tombolnya sebagai
  `<button type="submit" disabled data-hv-locked …>`:
  `admin/auth/login`, `admin/auth/forgot-password`,
  `admin/auth/join-request` (langkah verifikasi), `admin/auth/staff-activate`,
  `auth/patient-activate`, `doctor/auth/activate`.
- `lock(false)` hanya membuka tombol yang memang membawa `data-hv-locked`,
  sehingga tombol yang sengaja dimatikan kode lain (mis. saat submit sedang
  berjalan) tidak ikut dibuka.
- Skrip hitungan "kunci perangkat" pada halaman login melewati tombol
  ber-`data-hv-locked` lalu memicu `petheal:hv-relock`.
- `<noscript>` menjelaskan bahwa verifikasi memerlukan JavaScript (tidak ada
  jalan buntu yang membingungkan).
- Pengaman tambahan: bila mode Turnstile aktif tetapi tidak ada widget **dan**
  tidak ada soal alternatif, tombol tidak pernah dibiarkan mati.

**Bukti (Chrome headless, setelah `view:clear`):**

| Halaman | Sebelum verifikasi | Setelah soal alternatif dijawab |
| --- | --- | --- |
| `/admin/login` | `disabled=true`, `data-hv-locked` | `disabled=false`, chip "Terverifikasi", submit **POST 302** |
| `/admin/forgot-password` | `disabled=true`, `data-hv-locked` | — (komponen sama) |
| `/admin/register` (langkah 2) | `disabled=true`, `data-hv-locked`, skrip aktif | — (komponen sama) |

**Test:** `TurnstileHardeningTest` → 13 test, termasuk
`test_every_turnstile_form_ships_a_server_disabled_submit_button` yang memeriksa
keenam berkas Blade (halaman aktivasi staf/dokter/pasien tidak perlu membuat data
token di database), dan `test_login_page_locks_submit_until_verification_completes`
yang memastikan HTML login memuat `id="submitBtn" disabled data-hv-locked`.

Catatan untuk pengguna: bila halaman login sempat tampil lama di peramban,
lakukan **hard refresh** (Ctrl+Shift+R) sekali; HTML lama tentu belum memuat
atribut `disabled`.

## 14. PetShop — notifikasi keranjang diganti kartu milik aplikasi

Snackbar Material diganti `PetShopToast` (`ui/screens/petshop/PetShopCartToast.kt`):
permukaan putih + garis tipis + bayangan halus, ikon status kecil di kotak warna
lembut, judul singkat + satu baris konteks (nama produk & jumlah), dan aksi teks
"Lihat keranjang" (target sentuh ≥ 48dp). Tanpa gradasi, tanpa animasi memantul
(170 ms fade + naik 1/3 tinggi). Nada warna: berhasil / info / galat memakai
token `Brand`. Durasinya 3,8 detik (berhasil) dan 6 detik (galat); kartu bisa
disentuh untuk menutup. Pesan galat tidak lagi ditampilkan dua kali lewat
`notice`.

# Rekening Pengembalian Dana (Validasi Lokal)

Dokumen ini adalah sumber kebenaran fitur rekening refund PetHeal. Sejak
11 Desember 2026 **tidak ada API bank, tidak ada penyedia pihak ketiga, dan
tidak ada biaya per permintaan**. Semua validasi berjalan di Laravel.

## 1. Batasan yang harus dijaga

PetHeal **TIDAK** dapat mengetahui:

- apakah rekening benar-benar aktif;
- apakah nomor rekening terdaftar di bank;
- apakah nama pemilik yang diketik cocok dengan data bank.

Yang diperiksa hanya:

1. bank ada di katalog dan berstatus aktif;
2. nomor hanya berisi angka (spasi/titik/tanda hubung dinormalisasi);
3. nol di depan dipertahankan;
4. panjang nomor sesuai aturan bank di tabel `banks`;
5. nama pemilik diisi dan formatnya wajar;
6. pengguna mencentang konfirmasi kepemilikan.

Karena itu UI **tidak boleh** menampilkan "terverifikasi bank", "rekening
aktif", atau "nama pemilik sesuai data bank". Status yang dipakai:
`format_valid_unverified`, `pending_review`, `admin_confirmed`, `rejected`,
`disabled`, dan `legacy_verified` (data lama yang dulu diverifikasi penyedia
eksternal sebelum sistem lokal ini ada).

## 2. Arsitektur

```
Android (Compose)
  └── RefundAccountRepository → /api/banks, /api/auth/refund-accounts...
        └── RefundAccountController
              ├── Form Request (validasi input & pesan Indonesia)
              ├── RefundAccountManager (CRUD, transaksi, audit)
              ├── BankAccountValidator (format & panjang)
              ├── BankAccountNormalizer (angka, nama, masking, hash)
              ├── BankCatalogService (katalog & policy)
              └── UserRefundAccountPolicy (kepemilikan / anti-IDOR)
```

Tidak ada kelas driver, HTTP client, API key, atau polling di backend.

## 3. Tabel

### `banks`

| Kolom | Keterangan |
| --- | --- |
| `code` | kode internal stabil (dipakai rekening lama) |
| `name`, `short_name` | nama tampilan |
| `bank_category` | `bumn`, `swasta_nasional`, `bpd`, `syariah`, `asing`, `digital`, `ewallet` |
| `account_number_min_length`, `account_number_max_length` | batas yang dipakai validator |
| `validation_rule_status` | `verified`, `unverified`, `fallback` |
| `validation_source` | sumber aturan / alasan fallback |
| `is_active`, `sort_order` | tampil atau tidak, urutan |

Sumber data: `database/data/indonesian_banks.php` (136 entri). Sinkronisasi
lewat migrasi dan `php artisan db:seed --class=BankSeeder`. Bank yang tidak ada
di berkas dinonaktifkan, bukan dihapus, agar rekening lama tetap terbaca.

### `user_refund_accounts`

| Kolom | Keterangan |
| --- | --- |
| `user_id` | pemilik (FK, cascade) |
| `bank_id` | FK `banks`, nullable untuk data lama tanpa bank dikenal |
| `account_number` | **terenkripsi** (cast `encrypted`) |
| `account_number_hash` | `sha256(bank_id:nomor)` untuk cegah duplikat |
| `account_holder_name` | diisi pengguna |
| `verification_status` | status jujur (lihat bagian 1) |
| `is_primary` | satu rekening utama per pengguna |
| `ownership_confirmed_at` | bukti centang konfirmasi |
| `reviewed_at`, `reviewed_by`, `review_note` | hasil peninjauan admin |
| `last_validated_at` | kapan terakhir lolos validasi format |

Kolom lama `users.refund_*` **tidak dihapus** sebagai cadangan rollback, tetapi
tidak lagi dibaca/ditulis aplikasi. Migrasi
`2026_12_11_000002_create_user_refund_accounts_table.php` menyalin data lama
(mempertahankan bank, nomor, nama, dan waktu) ke tabel baru.

## 4. Aturan panjang

- Aturan panjang resmi per bank **tidak dipublikasikan secara terbuka dan
  seragam**. Karena itu katalog awal memakai status `fallback` dengan batas
  **6–20 digit** yang dijelaskan sebagai kebijakan format internal PetHeal.
- Batas itu bukan aturan universal yang di-hardcode: setiap bank punya kolom
  sendiri dan admin dapat mengubahnya (`/admin/banks`).
- Status `verified` hanya boleh dipakai bila sumber resmi panjang nomor memang
  tercatat. Sumber disimpan di `validation_source`.

## 5. API

Semua endpoint butuh Sanctum (`Authorization: Bearer ...`).

| Method | Endpoint | Keterangan |
| --- | --- | --- |
| GET | `/api/banks?search=&category=` | daftar bank aktif + policy |
| GET | `/api/banks/{code}/validation-rules` | aturan satu bank |
| POST | `/api/auth/refund-accounts/validate` | cek format tanpa menyimpan |
| GET | `/api/auth/refund-accounts` | daftar rekening (tersamar) |
| POST | `/api/auth/refund-accounts` | tambah rekening |
| PUT/PATCH | `/api/auth/refund-accounts/{id}` | ubah rekening |
| DELETE | `/api/auth/refund-accounts/{id}` | hapus rekening |
| POST | `/api/auth/refund-accounts/{id}/primary` | jadikan utama |

Body simpan:

```json
{
  "bank_id": 15,
  "account_number": "0012345678",
  "account_holder_name": "Nama Sesuai Buku Rekening",
  "ownership_confirmed": true,
  "is_primary": false
}
```

Validasi mengembalikan `data.valid`, `data.errors`, `data.bank`
(termasuk `rule_status`/`rule_label`), `data.account_number_masked`,
`data.name_matches_profile`, dan `data.note`. Nomor penuh **tidak pernah**
muncul di respons pengguna.

Rate limit: `REFUND_ACCOUNT_RATE_LIMIT` (default 30/menit per pengguna).

## 6. Keamanan

- Nomor rekening terenkripsi di database; tidak pernah dilog.
- Respons pengguna selalu tersamar (`••••••1234`).
- IDOR dicegah policy `UserRefundAccountPolicy` (403 untuk rekening orang lain).
- Mass assignment dijaga `$fillable`; field refund di `/auth/profile` dihapus
  agar tidak ada jalur bypass validasi.
- Setiap tambah/ubah/hapus mencatat `SecurityEvent`. Ubah dan hapus oleh
  pemilik juga mencatat `AuditLog` (`refund_account.update` /
  `refund_account.delete`), begitu pula perubahan katalog dan peninjauan admin.
- Nomor penuh **tidak pernah** dikirim ke halaman web. Daftar peninjauan dan
  halaman detail booking hanya memuat nomor tersamar.
- Halaman detail booking menyediakan tombol "Lihat nomor lengkap"
  (`POST /admin/bookings/{id}/refund-account/reveal`, rate limit
  `admin-sensitive` 6/menit). Aksi itu menulis `AuditLog`
  (`refund_account.reveal`) berisi admin, booking, bank, dan 4 digit terakhir.
  Endpoint ini juga menolak ciphertext yang tidak terbaca (409) supaya klinik
  tidak pernah transfer ke nomor yang tidak bisa dipastikan.
- Rekening berstatus `rejected`/`disabled` tidak pernah ditawarkan sebagai
  tujuan transfer; halaman booking menampilkan peringatan agar pemilik
  memperbarui rekening.
- Field `refund_*` di `PUT /api/auth/profile` kini ditolak `422`
  (`code: refund_account_endpoint_moved`), bukan diabaikan diam-diam, sehingga
  klien lama tidak menerima pesan "berhasil" palsu.
- Kolom plaintext lama `users.refund_account_number` / `refund_bank_name` /
  `refund_account_holder` dikosongkan migrasi `2026_12_12_000001` **hanya** untuk
  pengguna yang rekeningnya sudah tersalin ke `user_refund_accounts`.

## 7. Panel admin

Khusus `super_admin`:

- `/admin/banks` — aktif/nonaktif, batas min/maks, status aturan, sumber,
  urutan.
- `/admin/refund-accounts` — daftar rekening tersamar, filter status, cari
  pengguna, dan aksi `admin_confirmed` / `rejected` / `disabled` dengan catatan.

`admin_confirmed` berarti admin sudah memeriksa data, **bukan** verifikasi bank.

Setiap perubahan status mengirim notifikasi in-app bertipe `refund_account` ke
pemilik (`Notification`), supaya hasil peninjauan tidak hanya terlihat kalau
pemilik membuka layar rekening. Notifikasi itu juga ditampilkan di aplikasi dan
mengarah ke tab Profil; kegagalan membuat notifikasi tidak membatalkan
peninjauan.

## 8. Pengujian

- `tests/Feature/BankAccountValidationTest.php` — valid/invalid, nol di depan,
  karakter terlarang, panjang per bank, bank tidak dikenal/nonaktif, fallback,
  nama wajib, konfirmasi kepemilikan, peringatan nama, aturan tidak universal.
- `tests/Feature/RefundAccountApiTest.php` — validasi, enkripsi, masking,
  kepemilikan, IDOR, rekening utama, hapus + promosi, pencarian bank, dan
  penolakan field `refund_*` di endpoint profil.
- `tests/Feature/AdminBookingRefundAccountTest.php` — nomor tersamar di halaman
  booking, reveal ter-audit, rekening ditolak tidak ditawarkan, isolasi antar
  klinik.
- `tests/Feature/AdminRefundAccountReviewTest.php` — simpan status + audit,
  notifikasi ke pemilik, daftar peninjauan tanpa nomor penuh, hanya super_admin.
- Android `RefundAccountLogicTest` — batas panjang per bank, tombol periksa,
  validasi hanya untuk input yang sama, konfirmasi kepemilikan, peringatan nama,
  mode ubah.

## 9. Riwayat yang dihapus

Implementasi lama berbasis inquiry eksternal (Xendit/Iluma, sebelumnya Flip,
rencana Midtrans Iris) sudah dihapus: driver `app/Services/BankInquiry/*`,
binding di `AppServiceProvider`, command `petheal:sync-banks`, kolom
`banks.provider_code`, env `BANK_INQUIRY_*`/`XENDIT_*`, endpoint
`/auth/refund-account/verify`, dan tes terkait. Integrasi pembayaran Midtrans
untuk booking/pet shop **tidak disentuh**.

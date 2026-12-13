# PetHeal Android — Design System

> Sumber kebenaran tampilan. Angka di sini **harus** dipakai lewat token, bukan
> ditulis ulang sebagai literal di layar. Terakhir diperbarui: 2026-12-13.

---

## 1. Prinsip

1. **Satu identitas.** Hijau PetHeal sebagai aksen tunggal; teal/amber/biru hanya
   untuk status. Tidak ada gradien pada header atau kartu.
2. **Informasi dulu, dekorasi kemudian.** Tidak ada blob/circle dekoratif,
   tidak ada bayangan berlebihan, tidak ada kartu bertumpuk tanpa alasan.
3. **Token, bukan angka.** Radius, jarak, ukuran teks, dan warna diambil dari
   `ui/theme/*` atau `MaterialTheme`.
4. **Tahan kondisi nyata.** Nama panjang, email panjang, teks Indonesia,
   font scale 130–200%, dan layar 360dp harus tetap terbaca.

---

## 2. Warna (`ui/theme/Color.kt` + `Brand.kt`)

| Peran | Token | Nilai | Pakai untuk |
|---|---|---|---|
| Aksi utama | `Brand.primary` | `#18C964` | tombol utama, ikon aktif, badge |
| Aksen gelap | `Brand.primaryDeep` | `#087A3A` | header, teks di atas latar terang |
| Latar lembut | `Brand.primarySoft` | `#E8F9EF` | chip tidak aktif, kotak ikon |
| Halaman | `Brand.page` | `#F6F8F6` | latar layar |
| Kartu | `Brand.card` | `#FFFFFF` | permukaan kartu/sheet |
| Kartu alternatif | `Brand.cardAlt` | `#F8FAFC` | blok informasi pasif |
| Garis | `Brand.border` | `#E2E8F0` | tepi kartu & input |
| Garis tegas | `Brand.borderStrong` | `#CBD5E1` | input nonaktif |
| Teks utama | `Brand.textPrimary` | `#0F172A` | judul, isi |
| Teks sekunder | `Brand.textSecondary` | `#64748B` | keterangan |
| Teks tersier | `Brand.textTertiary` | `#94A3B8` | placeholder, satuan |
| Bahaya | `Brand.rose` / `Brand.danger` | `#EF4444` / `#DC2626` | hapus, gagal |
| Sukses | `Brand.success` / `Brand.successDeep` | `#10B981` / `#047857` | konfirmasi |
| Peringatan | `Brand.amber` / `Brand.amberSoft` | `#F59E0B` / `#FEF3C7` | menunggu, sisa tagihan |
| Info | `Brand.sky` | `#0EA5E9` | jadwal, informasi netral |
| Status booking | `StatusPending`, `StatusConfirmed`, `StatusCompleted`, `StatusCancelled`, `StatusRejected`, `StatusPaid` | — | badge status |

**Kontras:** teks sekunder/tersier di atas putih hanya untuk teks pendukung
≥12sp. Teks kecil (<12sp) wajib memakai `textPrimary`/`textSecondary`, bukan
`textTertiary`.

---

## 3. Tipografi (`ui/theme/Type.kt`)

Skala Material 3, `FontFamily.Default` (system font → dukungan font scale
bawaan Android). Pemakaian yang disarankan:

| Kebutuhan | Style |
|---|---|
| Judul layar | `headlineSmall` (24sp) atau `titleLarge` (22sp) |
| Judul kartu | `titleMedium` (16sp) / `titleSmall` (14sp) |
| Isi | `bodyMedium` (14sp) / `bodyLarge` (16sp) |
| Keterangan | `bodySmall` (12sp) |
| Label tombol/chip | `labelLarge` (14sp) / `labelMedium` (12sp) |
| Label tab | 11sp (batas bawah yang diizinkan) |

**Aturan keras:** tidak ada `fontSize` di bawah 11sp. Saat audit ditemukan 192
teks 7.5–10.5sp; jumlah itu dibekukan oleh `tools/check_design_system.sh` dan
harus turun, bukan naik.

---

## 4. Jarak & radius (`ui/theme/DesignTokens.kt`)

```kotlin
PetHealSpacing = { xxs 4, xs 8, sm 12, md 16, lg 20, xl 24, xxl 32 }   // dp
PetHealRadius  = { sm 8, md 12, lg 16, xl 20, xxl 24, pill 999 }       // dp
Dimens         = { ScreenPaddingHorizontal 20, ScreenPaddingVertical 16,
                   SectionGap 24, ItemGap 12, FieldGap 14,
                   MinTouchTarget 48, ButtonHeight 48, IconTouchTarget 48 }
```

Aturan:
- Padding horizontal layar = **20dp** (`Dimens.ScreenPaddingHorizontal`).
- Jarak antar bagian = **24dp**, antar item = **12dp**.
- Semua elemen yang dapat disentuh minimal **48×48dp** (`Modifier.minTapTarget()`).
- `RoundedCornerShape` hanya boleh memakai `PetHealRadius.*` atau
  `MaterialTheme.shapes.*`. Nilai literal dibekukan (512 saat audit) dan tidak
  boleh bertambah.

---

## 5. Komponen bersama (pakai ulang, jangan duplikasi)

| Komponen | Berkas | Kapan |
|---|---|---|
| `PetHealTopAppBar` | `ui/components/CommonComponents.kt` | header layar dengan tombol kembali |
| `PetHealFloatingBottomNav` | `ui/components/PetHealBottomNav.kt` | 5 tab utama (ikon saja saat font scale > 115%) |
| `ErrorState` | `ui/components/ErrorState.kt` | gagal memuat + retry |
| `EmptyState` | `ui/components/EmptyState.kt` | data kosong |
| `SkeletonLoading`, `SkeletonCard` | `ui/components/SkeletonLoading.kt` | memuat pertama kali |
| `OfflineCacheBanner` | `ui/components/OfflineCacheBanner.kt` | data dari cache |
| `InlineErrorBanner` | `ui/components/InlineErrorBanner.kt` | galat non-blokir |
| `StatusBadge` | `ui/components/StatusBadge.kt` | status booking/pesanan |
| `PaymentReceiptSheet` / `PaymentReceiptPreviewCard` | `ui/components/PaymentReceiptSheet.kt` | bukti pembayaran |
| `BookingSlotPicker` | `ui/components/BookingSlotPicker.kt` | memilih jam |
| `OtpInput`, `PasswordStrengthMeter`, `CaptchaField`, `TurnstileBox` | `ui/components/` | autentikasi |
| `MedicalRecordAccessGate` | `ui/security/MedicalRecordAccessGate.kt` | **wajib** untuk semua layar rekam medis |
| `LoadingButton`? | — | gunakan `Button(enabled = !isLoading)` + `CircularProgressIndicator` di dalam tombol |

### Aturan tombol
- Satu aksi utama per layar (isi penuh lebar, tinggi ≥ 48dp).
- Aksi destruktif: `Brand.rose`, dan wajib konfirmasi (ketik `HAPUS` untuk hapus akun).
- **Selama permintaan berjalan, tombol wajib `enabled = false`** (lihat
  `BookingSubmitPolicy` sebagai contoh).

---

## 6. Pola state layar

```
loading pertama → skeleton (bukan spinner di tengah layar kosong)
memuat ulang    → indikator halus, data lama tetap tampil
kosong          → EmptyState + satu CTA
gagal           → ErrorState (judul + pesan + Coba lagi + Kembali)
offline         → data cache + OfflineCacheBanner ("terakhir diperbarui …")
sesi berakhir   → otomatis ke Login, tanpa layar perantara
```

`ErrorState` hanya menawarkan "Coba lagi" untuk kesalahan yang bisa pulih
(jaringan/5xx). Untuk 404/403 tampilkan "Kembali" saja.

---

## 7. Aksesibilitas (wajib)

1. `contentDescription` untuk setiap ikon yang bisa diklik; `null` hanya untuk
   ikon dekoratif.
2. Target sentuh ≥ 48dp (boleh visual lebih kecil dengan `minTapTarget()`).
3. Jangan memaksa `maxLines = 1` pada teks yang informatif (email, alamat,
   pesan galat) — beri 2 baris.
4. Uji font scale **1.3** dan **2.0**: tidak ada label tab/tombol yang terpotong
   menjadi "…". Nav bawah otomatis ikon-saja di atas 1.15.
5. Orientasi: aplikasi **portrait-only** (lihat `AndroidManifest.xml`); jangan
   menambah tata letak landscape tanpa menguji ulang semua formulir.
6. Teks di layar kunci: notifikasi memakai `VISIBILITY_PRIVATE` + versi publik
   generik (data kesehatan tidak boleh tampil).

---

## 8. Gerbang otomatis

```bash
bash tools/check_design_system.sh          # gagal bila pelanggaran bertambah
bash tools/check_design_system.sh --update # hanya setelah jumlah TURUN
```

Baseline tersimpan di `tools/design_system_baseline.txt`:
```
radius_literals 512
font_size_literals 1300
sub_11sp_texts 192
hardcoded_text_literals 337
```

Target jangka panjang: turunkan angka ini setiap kali menyentuh sebuah layar,
sampai nol.

---

## 9. Larangan (dari temuan audit)

| Dilarang | Alasan |
|---|---|
| Gradien pada header/kartu | identitas PetHeal datar & bersih; lihat `Brand.kt` |
| Dua CTA utama untuk aksi yang sama dalam satu layar | membingungkan (mis. Pets kosong) |
| Mengulang fakta yang sama di dua tempat dalam satu layar | noise (mis. tipe akun dua kali) |
| Toast + banner + dialog untuk satu kejadian | pilih satu |
| Angka ajaib (`RoundedCornerShape(22.dp)`, `fontSize = 10.5.sp`) | gerbang CI menolak penambahan |
| Header dengan subjudul yang selalu terpotong | hapus subjudul atau beri ruang |

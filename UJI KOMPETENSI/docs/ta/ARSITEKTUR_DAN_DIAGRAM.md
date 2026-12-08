# ARSITEKTUR & DIAGRAM — PetHeal

> Semua diagram ditulis dengan **Mermaid** sehingga bisa dirender langsung di
> GitHub/VS Code dan tidak menjadi gambar mati yang tidak bisa diperbarui.
>
> Aturan: diagram harus sesuai kode. Bila arsitektur berubah, ubah diagram di
> commit yang sama.

---

## 1. Arsitektur sistem (ringkas)

```mermaid
flowchart LR
    subgraph Client
        A["Aplikasi Android<br/>Kotlin + Compose"]
        B["Panel Web<br/>Blade + Tailwind"]
    end

    subgraph Server
        C["Laravel 12<br/>(API + Web)"]
        D[("MySQL 8")]
        E["Queue Worker"]
        F["Scheduler"]
        G[("Redis / Cache")]
    end

    subgraph Layanan Luar
        H["Midtrans"]
        I["Firebase (Auth + FCM)"]
        J["Brevo (Email)"]
        K["Sentry"]
        L["Cloudflare Turnstile"]
    end

    A -->|HTTPS + Bearer| C
    B -->|HTTPS + Session| C
    C --> D
    C --> G
    E --> D
    F --> D
    C --> H
    C --> I
    C --> J
    C --> K
    C --> L
    H -->|Webhook| C
```

**Keputusan penting**

- **Shared database, satu `clinic_id`** (bukan DB per klinik) — dijelaskan di
  `docs/CONSTRAINTS.md`.
- **Satu APK untuk semua klinik**; tenant ditentukan dari token staf + header
  `X-Clinic-Slug` opsional.
- **Fail-closed**: staf tanpa klinik aktif selalu ditolak (403).

---

## 2. Use case

```mermaid
flowchart TB
    Pemilik((Pemilik hewan))
    Caregiver((Caregiver))
    Staf((Staf klinik))
    Dokter((Dokter))
    Super((Super admin))

    subgraph PetHeal
        UC1[Kelola hewan]
        UC2[Cari klinik & dokter]
        UC3[Buat / ubah booking]
        UC4[Bayar & lihat tagihan]
        UC5[Lihat rekam medis & hasil lab]
        UC6[Chat dengan klinik]
        UC7[Kelola antrean & booking]
        UC8[Isi rekam medis / resep]
        UC9[Kelola stok & pesanan]
        UC10[Kelola klinik & staf]
        UC11[Audit & monitoring]
        UC12[Setujui permintaan gabung]
        UC13[Kelola akses ke hewan]
    end

    Pemilik --> UC1
    Pemilik --> UC2
    Pemilik --> UC3
    Pemilik --> UC4
    Pemilik --> UC5
    Pemilik --> UC6
    Pemilik --> UC13

    Caregiver --> UC5
    Caregiver --> UC13

    Staf --> UC7
    Staf --> UC4
    Staf --> UC9
    Staf --> UC10

    Dokter --> UC8
    Dokter --> UC7

    Super --> UC10
    Super --> UC11
    Super --> UC12
```

---

## 3. Activity: alur booking → bayar → rekam medis

```mermaid
flowchart TD
    S([Mulai]) --> P1[Pemilik pilih hewan & klinik]
    P1 --> P2[Pilih dokter, tanggal, slot]
    P2 --> P3{Slot tersedia?}
    P3 -- Tidak --> P2
    P3 -- Ya --> P4[Server validasi tenant + jadwal]
    P4 --> P5{Valid?}
    P5 -- Tidak --> E1[Tampilkan pesan jelas]
    E1 --> P2
    P5 -- Ya --> P6[Booking dibuat: status pending]
    P6 --> P7{Metode bayar}
    P7 -- Online --> P8[Midtrans Snap]
    P8 --> P9{Webhook sukses?}
    P9 -- Ya --> P10[payment_status = paid]
    P9 -- Tidak --> P11[status tetap unpaid, bisa ulang]
    P7 -- Di klinik --> P12[Bayar saat datang / DP]
    P10 --> P13[Staf konfirmasi & check-in]
    P12 --> P13
    P13 --> P14[Dokter isi rekam medis]
    P14 --> P15[Rekam medis final + versi]
    P15 --> P16[Pemilik melihat & ekspor PDF]
    P16 --> Z([Selesai])
```

---

## 4. Sequence: login staf dengan 2FA

```mermaid
sequenceDiagram
    autonumber
    actor S as Staf
    participant W as Panel Web
    participant A as AdminAuthController
    participant L as LoginSecurityService
    participant T as AdminTwoFactorService
    participant O as TotpService

    S->>W: email + kata sandi
    W->>A: POST /admin/login
    A->>L: isLocked? requiresCaptcha?
    L-->>A: status
    A->>A: Hash::check + cek klinik aktif
    A->>T: begin(session: user, secret)
    A-->>W: redirect /admin/2fa/challenge
    S->>W: kode 6 digit
    W->>A: POST /admin/2fa/challenge
    A->>O: verify(secret, kode)
    O-->>A: valid
    A->>T: complete() → Auth::login
    A-->>W: redirect /admin (atau /admin/settings bila sandi kedaluwarsa)
```

Catatan keamanan: sesi **belum** dibuka sebelum TOTP valid; kode yang sudah
dipakai ditolak (anti-replay).

---

## 5. Sequence: booking lintas klinik ditolak

```mermaid
sequenceDiagram
    autonumber
    actor P as Pemilik
    participant R as Api/BookingController
    participant M as Model Booking
    participant DB as MySQL

    P->>R: POST /api/bookings (doctor_id klinik B)
    R->>DB: ambil dokter + klinik dokter
    R->>R: bandingkan dengan klinik sesi/pilihan
    alt beda klinik
        R-->>P: 422 / 403 (tidak ada data bocor)
    else sama
        R->>M: insert booking (clinic_id)
        M-->>R: booking
        R-->>P: 201 { success, data }
    end
```

---

## 6. State machine

### 6.1 Status booking

```mermaid
stateDiagram-v2
    [*] --> pending
    pending --> confirmed: staf konfirmasi
    pending --> cancelled: pemilik/staf batalkan
    confirmed --> completed: selesai dilayani
    confirmed --> cancelled: batal
    completed --> [*]
    cancelled --> [*]
```

### 6.2 Status pembayaran booking

```mermaid
stateDiagram-v2
    [*] --> unpaid
    unpaid --> partial: DP diterima
    partial --> paid: pelunasan
    unpaid --> paid: bayar penuh
    paid --> refunded: refund disetujui
    partial --> refunded: refund DP
```

Status pembayaran disimpan di riwayat (`payment_status_history`), bukan ditimpa.

---

## 7. Class diagram (domain inti)

```mermaid
classDiagram
    class Clinic {
        +int id
        +string name
        +string slug
        +bool is_active
    }
    class User {
        +int id
        +string name
        +string email
        +string role
        +int clinic_id
    }
    class Pet {
        +int id
        +int user_id
        +string name
        +string species
    }
    class Doctor {
        +int id
        +int clinic_id
        +string name
        +json available_days
    }
    class Service {
        +int id
        +int clinic_id
        +string name
        +decimal price
    }
    class Booking {
        +int id
        +int clinic_id
        +int user_id
        +int pet_id
        +int doctor_id
        +date booking_date
        +string status
    }
    class MedicalRecord {
        +int id
        +int booking_id
        +int pet_id
        +int doctor_id
        +text diagnosis
        +int version
    }
    class Payment {
        +int id
        +int booking_id
        +string status
        +decimal amount
    }
    class AuditLog {
        +int id
        +int user_id
        +string action
        +string model_type
    }

    Clinic "1" --> "0..*" User : staf
    Clinic "1" --> "0..*" Doctor
    Clinic "1" --> "0..*" Service
    Clinic "1" --> "0..*" Booking
    User "1" --> "0..*" Pet : memiliki
    Pet "1" --> "0..*" Booking
    Doctor "1" --> "0..*" Booking
    Booking "1" --> "0..*" MedicalRecord
    Booking "1" --> "0..*" Payment
    User "1" --> "0..*" AuditLog
```

Model lengkap ada 85+ kelas; diagram ini hanya **inti domain** yang perlu
dipahami penguji.

---

## 8. ERD (tabel inti)

```mermaid
erDiagram
    CLINICS ||--o{ USERS : "staf"
    CLINICS ||--o{ DOCTORS : punya
    CLINICS ||--o{ SERVICES : punya
    CLINICS ||--o{ BOOKINGS : punya

    USERS ||--o{ PETS : memiliki
    USERS ||--o{ BOOKINGS : memesan

    PETS ||--o{ BOOKINGS : "di-booking"
    DOCTORS ||--o{ BOOKINGS : melayani
    SERVICES ||--o{ BOOKINGS : "jenis layanan"

    BOOKINGS ||--o{ MEDICAL_RECORDS : menghasilkan
    BOOKINGS ||--o{ PAYMENTS : "tagihan"

    MEDICAL_RECORDS ||--o{ MEDICAL_RECORD_VERSIONS : revisi
    MEDICAL_RECORDS ||--o{ PRESCRIPTIONS : resep
    PRESCRIPTIONS ||--o{ PRESCRIPTION_ITEMS : item

    MEDICINES ||--o{ MEDICINE_BATCHES : batch
    MEDICINE_BATCHES ||--o{ DISPENSATION_ITEMS : "keluar"

    USERS ||--o{ AUDIT_LOGS : aksi

    CLINICS {
        bigint id PK
        string name
        string slug UK
        bool is_active
    }
    USERS {
        bigint id PK
        string email UK
        string role
        bigint clinic_id FK
    }
    PETS {
        bigint id PK
        bigint user_id FK
        string name
        string species
    }
    DOCTORS {
        bigint id PK
        bigint clinic_id FK
        string name
        json available_days
    }
    BOOKINGS {
        bigint id PK
        bigint clinic_id FK
        bigint user_id FK
        bigint pet_id FK
        bigint doctor_id FK
        date booking_date
        string status
    }
    MEDICAL_RECORDS {
        bigint id PK
        bigint booking_id FK
        text diagnosis
        int version
    }
    PAYMENTS {
        bigint id PK
        bigint booking_id FK
        string status
        decimal amount
    }
    AUDIT_LOGS {
        bigint id PK
        bigint user_id FK
        string action
    }
```

Skema lengkap (96 tabel) ada di `PetHeal_Backend/docs/DB_SCHEMA.md`.

---

## 9. Deployment

```mermaid
flowchart TB
    subgraph Pengguna
        HP["Android 7+"]
        BR["Browser admin/dokter"]
    end

    subgraph Server VPS/Lokal
        NG["nginx + TLS"]
        PHP["PHP-FPM (Laravel)"]
        WK["Supervisor: queue:work"]
        CR["cron: schedule:run"]
        DB[("MySQL 8")]
        ST["storage/app (backup, upload)"]
    end

    subgraph Layanan
        MD["Midtrans"]
        FB["Firebase"]
        BRV["Brevo"]
        SN["Sentry"]
    end

    HP -->|HTTPS| NG
    BR -->|HTTPS| NG
    NG --> PHP
    PHP --> DB
    PHP --> ST
    PHP --> MD
    PHP --> FB
    PHP --> BRV
    PHP --> SN
    WK --> DB
    CR --> DB
    CR --> ST
```

Berkas konfigurasi siap pakai: `deploy/nginx`, `deploy/systemd`,
`deploy/supervisor`, `deploy/cron`.

---

## 10. Alur data multi-tenant (ringkas)

1. Klien mengirim `Authorization: Bearer <token>` (dan opsional `X-Clinic-Slug`).
2. `ApiAuthenticate` memuat pengguna + klinik; tanpa klinik aktif → 403.
3. Controller mengambil `clinic_id` dari konteks, **bukan** dari input klien.
4. Semua query operasional memakai `where('clinic_id', $clinicId)`.
5. Super admin tanpa klinik memakai tampilan lintas klinik yang eksplisit.

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kebijakan Privasi — PetHeal</title>
    <meta name="description" content="Kebijakan privasi PetHeal: data apa yang dikumpulkan, untuk apa, berapa lama disimpan, dan cara meminta salinan atau penghapusan.">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --paper:#FAF6EF; --ink:#1C1917; --line:#E7DFCF; --pine:#14532D; --muted:#57534E; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--paper); color:var(--ink); font-family:'Inter',system-ui,sans-serif; line-height:1.7; }
        .wrap { max-width: 760px; margin: 0 auto; padding: 2.5rem 1.25rem 4rem; }
        .top { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding-bottom:1.25rem; border-bottom:1px solid var(--line); }
        .top img { height:36px; width:auto; background:#fff; border:1px solid var(--line); border-radius:10px; padding:4px 8px; }
        .top a { font-size:.85rem; font-weight:600; color:var(--pine); text-decoration:none; }
        .top a:hover { text-decoration:underline; }
        h1 { font-family:'Fraunces',Georgia,serif; font-size:clamp(1.8rem,4vw,2.5rem); line-height:1.15; letter-spacing:-.02em; margin:2.2rem 0 .6rem; }
        .lead { color:var(--muted); margin-bottom:2rem; }
        h2 { font-size:1.05rem; letter-spacing:-.01em; margin:2rem 0 .5rem; }
        p, li { font-size:.95rem; color:#292524; }
        ul { padding-left:1.15rem; }
        li { margin-bottom:.4rem; }
        .note { background:#fff; border:1px solid var(--line); border-radius:14px; padding:1rem 1.15rem; margin:1.5rem 0; font-size:.9rem; color:#44403C; }
        .note strong { color:var(--ink); }
        footer { margin-top:2.5rem; padding-top:1.25rem; border-top:1px solid var(--line); font-size:.8rem; color:#78716C; display:flex; flex-wrap:wrap; gap:.75rem 1.5rem; }
        footer a { color:var(--pine); text-decoration:none; font-weight:600; }
        footer a:hover { text-decoration:underline; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="top">
            <img src="/logo-320.png" alt="PetHeal">
            <a href="/">&larr; Kembali ke beranda</a>
        </div>

        <h1>Kebijakan privasi</h1>
        <p class="lead">PetHeal menyimpan data pemilik hewan, hewan, dan kunjungan klinik. Halaman ini menjelaskan data apa yang disimpan, untuk apa, siapa yang bisa melihat, dan bagaimana meminta salinan atau penghapusan.</p>

        <div class="note">
            <strong>Ringkasnya:</strong> data klinik terpisah per klinik. Staf hanya melihat data kliniknya sendiri. Pemilik hewan melihat hewan dan rekam medisnya sendiri. Kami tidak menjual data ke pihak ketiga.
        </div>

        <h2>1. Data yang dikumpulkan</h2>
        <ul>
            <li><strong>Akun pemilik hewan:</strong> nama, email, nomor telepon, dan token perangkat untuk notifikasi.</li>
            <li><strong>Data hewan:</strong> nama, jenis, ras, tanggal lahir/perkiraan usia, berat, foto, alergi, dan riwayat vaksinasi.</li>
            <li><strong>Kunjungan:</strong> jadwal, dokter, layanan, keluhan, diagnosis, tindakan, resep, lampiran pemeriksaan, dan biaya.</li>
            <li><strong>Pembayaran:</strong> nominal, status, metode, dan referensi transaksi dari penyedia pembayaran. Nomor kartu tidak pernah disimpan di server PetHeal.</li>
            <li><strong>Rekening pengembalian dana (opsional):</strong> nama bank, nomor rekening, dan nama pemilik rekening. Hanya diisi bila dana perlu dikembalikan; nomornya disimpan terenkripsi.</li>
            <li><strong>Akun staf klinik:</strong> nama, email, peran, klinik, waktu masuk terakhir, dan jejak audit tindakan.</li>
            <li><strong>Teknis:</strong> alamat IP dan waktu permintaan untuk keamanan serta pencegahan penyalahgunaan.</li>
        </ul>

        <h2>2. Dasar dan tujuan pemrosesan</h2>
        <ul>
            <li>Menjalankan layanan yang diminta: booking, antrian, rekam medis, resep, dan pembayaran.</li>
            <li>Mengirim pengingat jadwal, hasil pemeriksaan, dan notifikasi terkait kunjungan.</li>
            <li>Mengembalikan dana pembatalan ke rekening yang Anda simpan, setelah diperiksa staf klinik.</li>
            <li>Menjaga keamanan akun dan mencegah akses tidak sah.</li>
            <li>Memenuhi kewajiban pencatatan medis dan audit sesuai praktik kedokteran hewan.</li>
        </ul>

        <h2>3. Siapa yang dapat melihat</h2>
        <ul>
            <li>Staf klinik yang menangani kunjungan, dibatasi pada klinik tempat kunjungan terjadi.</li>
            <li>Staf klinik yang memproses pengembalian dana melihat nomor rekening Anda hanya setelah tindakan itu dibuka secara sengaja, dan setiap pembukaan tercatat di jejak audit.</li>
            <li>Pemilik hewan, untuk data hewan dan rekam medis miliknya.</li>
            <li>Penyedia pembayaran, hanya data yang diperlukan untuk memproses transaksi.</li>
            <li>Penyedia email dan notifikasi, untuk mengirim kode verifikasi dan pengingat.</li>
        </ul>

        <h2>4. Penyimpanan dan retensi</h2>
        <p>Rekam medis disimpan sesuai kebutuhan praktik kedokteran hewan dan dapat diarsipkan setelah masa retensi. Data akun yang tidak lagi diperlukan dapat dihapus, kecuali data yang wajib dipertahankan untuk catatan medis, pembukuan, atau sengketa. Rekening pengembalian dana ikut terhapus saat akun dihapus, dan dapat Anda hapus sendiri kapan saja dari menu profil.</p>

        <h2>5. Hak Anda</h2>
        <ul>
            <li>Meminta salinan data pribadi dan rekam medis hewan Anda.</li>
            <li>Meminta pembetulan data yang tidak akurat.</li>
            <li>Meminta penghapusan akun, dengan pengecualian data yang wajib disimpan.</li>
            <li>Menarik persetujuan notifikasi kapan saja dari pengaturan aplikasi.</li>
        </ul>
        <p>Permintaan dapat diajukan dari aplikasi (menu privasi) atau melalui email di bawah. Kami memverifikasi identitas sebelum memproses permintaan.</p>

        <h2>6. Keamanan</h2>
        <p>Akses memakai sesi terautentikasi dan kata sandi ter-hash. Lampiran rekam medis disimpan terenkripsi dan dibuka lewat tautan bertanda tangan berumur pendek. Nomor rekening pengembalian dana disimpan terenkripsi dan hanya ditampilkan dalam bentuk tersamar, kecuali dibuka sengaja oleh staf klinik untuk memproses transfer. Setiap tindakan penting pada data klinis, pembayaran, dan rekening pengembalian dana dicatat di jejak audit.</p>

        <h2>7. Kontak</h2>
        <p>Pertanyaan atau permintaan terkait privasi: <a href="mailto:halo@petheal.id">halo@petheal.id</a>. Sertakan nama akun dan klinik yang digunakan agar kami dapat memverifikasi.</p>

        <footer>
            <span>&copy; {{ date('Y') }} PetHeal</span>
            <a href="/">Beranda</a>
            <a href="/admin/login">Masuk panel</a>
            <a href="mailto:halo@petheal.id">halo@petheal.id</a>
        </footer>
    </div>
</body>
</html>

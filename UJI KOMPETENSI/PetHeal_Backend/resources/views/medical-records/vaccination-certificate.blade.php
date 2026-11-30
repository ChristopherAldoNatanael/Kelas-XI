<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Sertifikat Vaksinasi {{ $pet->name }}</title>
    <style>
        @page { margin: 36px 42px; }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Sans", sans-serif;
            color: #14231c;
            font-size: 11px;
            line-height: 1.5;
        }
        .top {
            border-bottom: 2px solid #0f6b45;
            padding-bottom: 14px;
            margin-bottom: 20px;
        }
        .brand {
            font-size: 19px;
            font-weight: 700;
            letter-spacing: .5px;
            color: #0f6b45;
        }
        .brand small {
            display: block;
            font-size: 9px;
            font-weight: 400;
            letter-spacing: 0;
            color: #5b6f65;
            margin-top: 2px;
        }
        .doc-title {
            text-align: right;
            font-size: 15px;
            font-weight: 700;
            color: #14231c;
        }
        .doc-meta {
            text-align: right;
            font-size: 9px;
            color: #5b6f65;
        }
        .section-title {
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #5b6f65;
            margin-bottom: 6px;
        }
        table.identity {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        table.identity td {
            padding: 3px 0;
            vertical-align: top;
        }
        table.identity td.label {
            width: 120px;
            color: #5b6f65;
        }
        table.identity td.value {
            font-weight: 600;
        }
        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        table.data th {
            background: #eef6f1;
            color: #0f5132;
            font-size: 9px;
            text-align: left;
            padding: 7px 8px;
            border: 1px solid #d5e5db;
            text-transform: uppercase;
            letter-spacing: .5px;
        }
        table.data td {
            padding: 7px 8px;
            border: 1px solid #d5e5db;
            vertical-align: top;
        }
        table.data tr:nth-child(even) td { background: #fafcfb; }
        .muted { color: #5b6f65; }
        .note {
            margin-top: 18px;
            padding: 10px 12px;
            background: #f6faf8;
            border-left: 3px solid #0f6b45;
            font-size: 9.5px;
            color: #3f5348;
        }
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            border-top: 1px solid #d5e5db;
            padding-top: 8px;
            font-size: 8px;
            color: #6b7d72;
        }
        .signature {
            margin-top: 28px;
            width: 230px;
            margin-left: auto;
            text-align: center;
        }
        .signature .line {
            border-top: 1px solid #14231c;
            margin-top: 38px;
            padding-top: 5px;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="top">
        <table style="width:100%;">
            <tr>
                <td style="vertical-align:top;">
                    <div class="brand">
                        PetHeal
                        <small>Catatan kesehatan hewan peliharaan</small>
                    </div>
                </td>
                <td style="vertical-align:top;">
                    <div class="doc-title">Sertifikat Vaksinasi</div>
                    <div class="doc-meta">No. {{ $certificateNumber }}</div>
                    <div class="doc-meta">Diterbitkan {{ $issuedAt->translatedFormat('d F Y') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="section-title">Identitas hewan</div>
    <table class="identity">
        <tr>
            <td class="label">Nama hewan</td>
            <td class="value">{{ $pet->name }}</td>
            <td class="label">Jenis</td>
            <td class="value">{{ $pet->species ?: '—' }}</td>
        </tr>
        <tr>
            <td class="label">Ras</td>
            <td class="value">{{ $pet->breed ?: '—' }}</td>
            <td class="label">Jenis kelamin</td>
            <td class="value">{{ $pet->gender === 'male' ? 'Jantan' : ($pet->gender === 'female' ? 'Betina' : '—') }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal lahir</td>
            <td class="value">{{ $pet->date_of_birth ? $pet->date_of_birth->translatedFormat('d F Y') : '—' }}</td>
            <td class="label">Pemilik</td>
            <td class="value">{{ $owner->name ?? '—' }}</td>
        </tr>
    </table>

    <div class="section-title">Riwayat vaksinasi</div>
    <table class="data">
        <thead>
            <tr>
                <th scope="col" style="width:26%;">Vaksin</th>
                <th scope="col" style="width:16%;">Tanggal diberikan</th>
                <th scope="col" style="width:16%;">Jatuh tempo berikutnya</th>
                <th scope="col" style="width:18%;">Dokter hewan</th>
                <th scope="col" style="width:12%;">No. batch</th>
                <th scope="col" style="width:12%;">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($vaccinations as $vaccination)
                <tr>
                    <td><strong>{{ $vaccination->vaccine_name }}</strong></td>
                    <td>{{ $vaccination->date_administered?->translatedFormat('d F Y') ?? '—' }}</td>
                    <td>{{ $vaccination->next_due_date?->translatedFormat('d F Y') ?? '—' }}</td>
                    <td>{{ $vaccination->veterinarian ?: '—' }}</td>
                    <td>{{ $vaccination->batch_number ?: '—' }}</td>
                    <td>{{ $vaccination->notes ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="note">
        Sertifikat ini dihasilkan dari catatan vaksinasi yang tersimpan pada akun pemilik.
        Data vaksinasi diisi oleh klinik atau pemilik sesuai pemeriksaan yang dilakukan.
        Sertifikat bukan pengganti surat keterangan resmi dari dokter hewan berwenang
        apabila diperlukan untuk perjalanan atau karantina.
    </div>

    <div class="signature">
        <div class="muted" style="font-size:9px;">Diterbitkan secara elektronik</div>
        <div class="line">PetHeal</div>
        <div class="muted" style="font-size:8.5px;">{{ $certificateNumber }}</div>
    </div>

    <div class="footer">
        Dokumen dibuat otomatis pada {{ $issuedAt->format('d/m/Y H:i') }}. Nomor sertifikat dapat digunakan untuk menelusuri data vaksinasi hewan.
    </div>
</body>
</html>

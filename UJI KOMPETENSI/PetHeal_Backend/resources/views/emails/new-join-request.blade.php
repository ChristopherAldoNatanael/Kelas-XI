<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Permintaan akses admin baru</title>
</head>
<body style="margin:0;padding:0;background:#F4F1EA;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#1B2A22;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#F4F1EA;padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background:#FFFFFF;border:1px solid #E2DCCB;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td style="padding:22px 24px;background:#123524;color:#EAF4EE;">
                            <p style="margin:0;font-size:11px;letter-spacing:.18em;text-transform:uppercase;color:#9EC8AD;font-weight:700;">PetHeal · Super Admin</p>
                            <h1 style="margin:8px 0 0;font-size:20px;line-height:1.3;font-weight:650;">Permintaan akses admin baru</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:22px 24px;font-size:14px;line-height:1.65;color:#3E4A44;">
                            <p style="margin:0 0 12px;">Ada permintaan <strong style="color:#16201A;">{{ $requestType }}</strong> yang menunggu keputusan.</p>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid #E7E1D3;border-radius:10px;padding:0;">
                                <tr><td style="padding:10px 14px;border-bottom:1px solid #F0EBDF;font-size:12px;color:#6B756E;width:38%;">Klinik</td><td style="padding:10px 14px;border-bottom:1px solid #F0EBDF;font-size:13px;font-weight:600;">{{ $clinicName }}</td></tr>
                                <tr><td style="padding:10px 14px;border-bottom:1px solid #F0EBDF;font-size:12px;color:#6B756E;">Nama</td><td style="padding:10px 14px;border-bottom:1px solid #F0EBDF;font-size:13px;">{{ $requesterName }}</td></tr>
                                <tr><td style="padding:10px 14px;font-size:12px;color:#6B756E;">Email</td><td style="padding:10px 14px;font-size:13px;">{{ $requesterEmail }}</td></tr>
                            </table>
                            <p style="margin:16px 0 0;font-size:12px;color:#6B756E;">Permintaan baru bisa diproses setelah email pendaftar terverifikasi. Tinjau di panel sebelum menyetujui.</p>
                            <p style="margin:20px 0 0;">
                                <a href="{{ $reviewUrl }}" style="display:inline-block;background:#14532D;color:#FFFFFF;text-decoration:none;font-size:13px;font-weight:600;padding:11px 18px;border-radius:9px;">Tinjau permintaan</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:14px 24px;border-top:1px solid #EEE8DA;font-size:11px;color:#8A948D;">
                            Email otomatis dari PetHeal. Tidak perlu membalas pesan ini.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

@php
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif";
    $ink = '#101B16';
    $body = '#48574F';
    $muted = '#7C8B84';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="color-scheme" content="light only">
    <title>Aktifkan pembayaran online</title>
</head>
<body style="margin:0;padding:0;background-color:#EEF1F3;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#EEF1F3;">
    <tr>
        <td align="center" style="padding:36px 16px;">
            <table role="presentation" width="540" cellpadding="0" cellspacing="0" border="0" style="width:540px;max-width:100%;background-color:#FFFFFF;border:1px solid #DDE3E0;border-radius:10px;overflow:hidden;">
                <tr>
                    <td style="background-color:#101B16;padding:20px 36px;">
                        <span style="font-family:{{ $font }};font-size:15px;font-weight:700;color:#FFFFFF;letter-spacing:0.02em;">PetHeal</span>
                        <span style="font-family:{{ $font }};font-size:11px;color:#93A89C;float:right;line-height:22px;">{{ $clinicName }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:30px 36px 0;">
                        <p style="margin:0 0 10px;font-family:{{ $font }};font-size:10px;font-weight:700;letter-spacing:0.18em;text-transform:uppercase;color:#3F7A5B;">Pengingat pengaturan</p>
                        <h1 style="margin:0;font-family:{{ $font }};font-size:22px;line-height:1.3;font-weight:650;color:{{ $ink }};">Pembayaran online belum aktif</h1>
                        <p style="margin:14px 0 0;font-family:{{ $font }};font-size:14px;line-height:1.7;color:{{ $body }};">
                            {{ $greeting }}<br>
                            Klinik Anda sudah menerima <strong>{{ $bookingCount }} booking</strong>, tetapi pembayaran online (Midtrans) belum diaktifkan.
                            Selama belum aktif, pasien hanya bisa membayar di klinik, dan booking dengan DP online akan gagal.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px 36px 0;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-radius:6px;background-color:#14794B;">
                            <tr>
                                <td align="center">
                                    <a href="{{ $setupUrl }}" style="display:block;padding:14px 18px;font-family:{{ $font }};font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;">
                                        Atur pembayaran online
                                    </a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:18px 36px 30px;">
                        <p style="margin:0;font-family:{{ $font }};font-size:12px;line-height:1.7;color:{{ $muted }};">
                            Panduan empat langkah tersedia di halaman Pengaturan Pembayaran. Bila klinik memang hanya menerima pembayaran
                            di tempat, pengingat ini bisa diabaikan — tidak ada fitur yang dimatikan.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>

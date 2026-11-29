{{ $greeting }}

@if($invitedByName)
{{ $invitedByName }} mengundang Anda bergabung sebagai {{ $roleLabel }} di {{ $clinicName }}.
@else
Anda diundang bergabung sebagai {{ $roleLabel }} di {{ $clinicName }}.
@endif

Buat kata sandi akun Anda di tautan berikut:
{{ $activationUrl }}

Tautan berlaku {{ $validMinutes }} menit dan hanya bisa dipakai sekali.
Jika sudah kedaluwarsa, minta pemilik klinik mengirim ulang undangan.

PetHeal tidak pernah meminta kata sandi melalui telepon, WhatsApp, atau chat.
Jika Anda tidak merasa diundang, abaikan email ini — tidak ada akun yang dibuat.

— Panel Klinik PetHeal

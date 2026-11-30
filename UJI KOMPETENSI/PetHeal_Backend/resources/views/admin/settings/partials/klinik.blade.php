@php
    $initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $clinic->name), 0, 2) ?: 'PH');
    $color = old('primary_color', $clinic->primary_color ?: '#10b981');
@endphp

<x-admin.panel :title="__('menu.clinic_profile')" :subtitle="__('admin.clinic_profile_desc')">
    <x-slot:actions>
        @if(isSuperAdmin())
            <a href="{{ route('admin.clinics.edit', $clinic) }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">open_in_new</span>
                {{ __('admin.full_clinic_settings') }}
            </a>
        @endif
    </x-slot:actions>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1fr,300px]">

        <form method="POST" action="{{ route('admin.settings.clinic.update') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            {{-- Identitas --}}
            <fieldset class="space-y-4">
                <legend class="mb-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">{{ __('admin.clinic_identity_section') }}</legend>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="clinic_name" class="admin-label">
                            {{ __('clinics.clinic_name') }} <span class="text-rose-500">*</span>
                        </label>
                        <input id="clinic_name" type="text" name="name" value="{{ old('name', $clinic->name) }}" required
                               class="admin-input @error('name') admin-input-error @enderror">
                    </div>
                    <div>
                        <label for="clinic_slug" class="admin-label">{{ __('admin.slug_app_label') }}</label>
                        <input id="clinic_slug" type="text" value="{{ $clinic->slug }}" disabled
                               class="admin-input cursor-not-allowed bg-slate-50 font-mono text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                        <p class="mt-1.5 text-[11px] text-slate-500">{{ __('clinics.slug_locked') }}</p>
                    </div>
                </div>

                <div>
                    <label for="clinic_address" class="admin-label">
                        {{ __('clinics.address') }} <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="clinic_address" name="address" rows="2" required
                              class="admin-input">{{ old('address', $clinic->address) }}</textarea>
                </div>

                <div>
                    <label for="clinic_description" class="admin-label">{{ __('clinics.description') }}</label>
                    <textarea id="clinic_description" name="description" rows="2" placeholder="{{ __('clinics.description_placeholder') }}"
                              class="admin-input">{{ old('description', $clinic->description) }}</textarea>
                </div>
            </fieldset>

            {{-- Kontak --}}
            <fieldset class="space-y-4 border-t border-slate-100 pt-6 dark:border-slate-800">
                <legend class="mb-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">{{ __('admin.clinic_contact_section') }}</legend>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="clinic_phone" class="admin-label">{{ __('clinics.phone') }}</label>
                        <input id="clinic_phone" type="text" name="phone" value="{{ old('phone', $clinic->phone) }}" placeholder="{{ __('clinics.phone_placeholder') }}"
                               class="admin-input">
                        <p class="mt-1.5 text-[11px] text-slate-500">{{ __('admin.whatsapp_hint') }}</p>
                    </div>
                    <div>
                        <label for="clinic_email" class="admin-label">{{ __('clinics.email') }}</label>
                        <input id="clinic_email" type="email" name="email" value="{{ old('email', $clinic->email) }}" placeholder="{{ __('clinics.email_placeholder') }}"
                               class="admin-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="clinic_license_number" class="admin-label">Nomor izin klinik hewan</label>
                        <input id="clinic_license_number" type="text" name="license_number" maxlength="100"
                               value="{{ old('license_number', $clinic->license_number) }}" class="admin-input"
                               placeholder="Sertifikat izin usaha klinik hewan">
                        @error('license_number') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="clinic_license_expiry" class="admin-label">Izin berlaku sampai</label>
                        <input id="clinic_license_expiry" type="date" name="license_expiry"
                               value="{{ old('license_expiry', optional($clinic->license_expiry)->format('Y-m-d')) }}" class="admin-input">
                        @error('license_expiry') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-[11px] leading-5 text-slate-500">
                    Nomor izin dan masa berlaku dicetak pada resume medis. Isi sebelum klinik melayani pasien nyata.
                </p>
            </fieldset>

            {{-- Lokasi & jam operasional (multi-clinic discovery) --}}
            <fieldset class="space-y-5 border-t border-slate-100 pt-6 dark:border-slate-800">
                <legend class="mb-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">{{ __('clinics.location_title') }}</legend>
                @include('admin.clinics.partials.location-fields', ['clinic' => $clinic])
            </fieldset>

            {{-- Branding --}}
            <fieldset class="space-y-4 border-t border-slate-100 pt-6 dark:border-slate-800">
                <legend class="mb-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">{{ __('admin.clinic_branding_section') }}</legend>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="clinic_logo" class="admin-label">{{ __('clinics.logo_upload') }}</label>
                        <input id="clinic_logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp"
                               class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-slate-700 dark:border-slate-700 dark:bg-slate-950 dark:file:bg-slate-800 dark:file:text-slate-200">
                        <p class="mt-1.5 text-[11px] text-slate-500">{{ __('admin.logo_keep_hint') }}</p>
                    </div>
                    <div>
                        <label for="clinic_color" class="admin-label">
                            {{ __('clinics.primary_color') }} <span class="text-rose-500">*</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <input id="clinic_color" type="color" name="primary_color" value="{{ $color }}"
                                   class="h-10 w-12 cursor-pointer rounded-lg border border-slate-200 bg-white p-1 dark:border-slate-700 dark:bg-slate-950">
                            <input id="color_hex" type="text" value="{{ $color }}" readonly
                                   class="admin-input bg-slate-50 font-mono text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                        </div>
                    </div>
                </div>
            </fieldset>

            <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
                <button type="submit" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">save</span>
                    {{ __('clinics.save_changes') }}
                </button>
                <x-admin.badge
                    :label="$clinic->is_active ? __('admin.clinic_active_label') : __('admin.clinic_inactive_label')"
                    :tone="$clinic->is_active ? 'primary' : 'slate'"
                    dot />
            </div>
        </form>

        {{-- Live preview --}}
        <aside class="space-y-4">
            <div class="overflow-hidden rounded-xl border border-slate-200/70 dark:border-slate-800">
                <p class="border-b border-slate-100 bg-slate-50 px-4 py-2 text-[10px] font-bold uppercase tracking-widest text-slate-500 dark:border-slate-800 dark:bg-slate-800/50">
                    {{ __('clinics.preview_sidebar') }}
                </p>
                <div class="bg-emerald-950 p-4">
                    <div class="mb-5 flex items-center gap-3">
                        <span class="block rounded-lg bg-white p-1.5">
                            <img alt="" id="preview_sidebar_logo" src="{{ $clinic->logo_url ?? '' }}" alt=""
                                 class="block h-6 w-auto {{ $clinic->logo_url ? '' : 'hidden' }}">
                            <span id="preview_sidebar_initials"
                                  class="flex h-6 w-6 items-center justify-center rounded text-[10px] font-bold text-white {{ $clinic->logo_url ? 'hidden' : '' }}"
                                  style="background-color: {{ $color }}">{{ $initials }}</span>
                        </span>
                        <span id="preview_sidebar_name" class="truncate text-sm font-semibold text-white">{{ $clinic->name }}</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-xl bg-white/5 px-3 py-2.5">
                        <span id="preview_sidebar_icon" class="material-symbols-outlined text-[18px]" style="color: {{ $color }}">grid_view</span>
                        <span class="text-xs text-white/80">{{ __('menu.overview') }}</span>
                    </div>
                    <div class="mt-1 flex items-center gap-3 rounded-xl px-3 py-2.5">
                        <span class="material-symbols-outlined text-[18px] text-white/30">group</span>
                        <span class="text-xs text-white/40">{{ __('menu.users') }}</span>
                    </div>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-800">
                <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ __('clinics.preview_card') }}</p>
                <div class="flex items-center gap-3">
                    <img alt="" id="preview_card_img" src="{{ $clinic->logo_url ?? '' }}" alt=""
                         class="h-12 w-12 rounded-xl border border-slate-200 object-cover {{ $clinic->logo_url ? '' : 'hidden' }}">
                    <span id="preview_card_avatar"
                          class="flex h-12 w-12 items-center justify-center rounded-xl text-base font-bold text-white {{ $clinic->logo_url ? 'hidden' : '' }}"
                          style="background-color: {{ $color }}">{{ $initials }}</span>
                    <div class="min-w-0">
                        <p id="preview_card_name" class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $clinic->name }}</p>
                        <p class="truncate font-mono text-[10px] text-slate-500">{{ $clinic->slug }}</p>
                    </div>
                </div>
                <div class="mt-3 flex items-center gap-2">
                    <span id="preview_card_color_dot" class="h-4 w-4 rounded-full border-2 border-white shadow" style="background-color: {{ $color }}"></span>
                    <span id="preview_card_color_hex" class="font-mono text-[11px] text-slate-500">{{ $color }}</span>
                </div>
            </div>
        </aside>
    </div>
</x-admin.panel>

{{-- Publikasi: keputusan pemilik, bukan keputusan super admin. Klinik baru
     tidak muncul di katalog publik sampai ditayangkan agar pasien tidak
     menemukan katalog kosong (audit P1-5). --}}
<section id="publikasi-klinik" class="rounded-2xl border border-slate-200/70 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Publikasi klinik</p>
            <h3 class="mt-1 flex flex-wrap items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
                Status di aplikasi pasien
                @if($clinic->is_published)
                    <x-admin.badge label="Tayang" tone="primary" dot />
                @else
                    <x-admin.badge label="Belum tayang" tone="slate" dot />
                @endif
            </h3>
            <p class="mt-1 max-w-2xl text-xs leading-5 text-slate-500 dark:text-slate-400">
                @if($clinic->is_published)
                    Pasien bisa menemukan klinik ini di aplikasi. Menyembunyikan klinik tidak membatalkan booking yang sudah masuk.
                @else
                    Klinik belum muncul di pencarian pasien. Tayangkan setelah dokter, layanan, dan jam buka terisi.
                @endif
            </p>
        </div>

        <form method="POST" action="{{ route('admin.settings.clinic.publish') }}" class="flex-shrink-0">
            @csrf
            @if($clinic->is_published)
                <button type="submit" class="admin-btn-secondary"
                        onclick="return confirm('Sembunyikan klinik dari aplikasi? Booking yang sudah ada tetap berjalan.')">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">visibility_off</span>
                    Sembunyikan
                </button>
            @else
                <button type="submit" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">rocket_launch</span>
                    Tayangkan klinik
                </button>
            @endif
        </form>
    </div>

    <ul class="mt-4 grid gap-2 text-[11px] leading-5 text-slate-600 sm:grid-cols-3 dark:text-slate-300">
        <li class="flex items-start gap-2 rounded-xl border border-slate-100 p-3 dark:border-slate-800">
            <span class="material-symbols-outlined text-[16px] text-emerald-600" aria-hidden="true">check_circle</span>
            Minimal satu dokter aktif
        </li>
        <li class="flex items-start gap-2 rounded-xl border border-slate-100 p-3 dark:border-slate-800">
            <span class="material-symbols-outlined text-[16px] text-emerald-600" aria-hidden="true">check_circle</span>
            Minimal satu layanan aktif
        </li>
        <li class="flex items-start gap-2 rounded-xl border border-slate-100 p-3 dark:border-slate-800">
            <span class="material-symbols-outlined text-[16px] text-emerald-600" aria-hidden="true">check_circle</span>
            Jam buka dan jam tutup terisi
        </li>
    </ul>
</section>

{{-- Libur / tutup sementara. Satu data untuk seluruh dokter, sehingga booking
     baru otomatis ditolak dan admin bisa menindaklanjuti yang sudah masuk
     (audit P1-7). --}}
<section id="libur-klinik" class="rounded-2xl border border-slate-200/70 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
    <div class="flex flex-col gap-1">
        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Libur klinik</p>
        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tutup sementara</h3>
        <p class="max-w-2xl text-xs leading-5 text-slate-500 dark:text-slate-400">
            Dipakai untuk libur nasional, renovasi, atau cuti bersama. Selama rentang ini semua dokter dianggap tidak praktik dan slot baru tidak ditawarkan ke pasien.
        </p>
    </div>

    @if(($closureConflicts ?? 0) > 0)
        <div class="mt-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-[11px] leading-5 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">warning</span>
            <span>Ada <strong>{{ $closureConflicts }}</strong> booking pada rentang libur yang masih aktif. Buka salah satu libur di bawah untuk membatalkannya sekaligus.</span>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.settings.clinic.closures.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
        @csrf
        <div>
            <label for="closure-start" class="admin-label">Mulai</label>
            <input id="closure-start" type="date" name="start_date" required min="{{ now()->toDateString() }}" value="{{ old('start_date') }}" class="admin-input">
        </div>
        <div>
            <label for="closure-end" class="admin-label">Selesai</label>
            <input id="closure-end" type="date" name="end_date" required min="{{ now()->toDateString() }}" value="{{ old('end_date') }}" class="admin-input">
        </div>
        <div class="sm:col-span-2">
            <label for="closure-reason" class="admin-label">Alasan</label>
            <input id="closure-reason" type="text" name="reason" required maxlength="200" value="{{ old('reason') }}" class="admin-input" placeholder="Contoh: Libur Idul Fitri / renovasi ruang operasi">
        </div>
        <button type="submit" class="admin-btn-primary justify-center lg:col-span-3 lg:w-max">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">event_busy</span>
            Tutup klinik pada rentang ini
        </button>
    </form>

    @if(($closures ?? collect())->isNotEmpty())
        <ul class="mt-4 divide-y divide-slate-100/70 rounded-xl border border-slate-200/70 dark:divide-slate-800/70 dark:border-slate-800">
            @foreach($closures as $closure)
                <li class="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-slate-800 dark:text-slate-100">
                            {{ $closure->start_date->translatedFormat('d M Y') }}
                            @if($closure->end_date->ne($closure->start_date))
                                &ndash; {{ $closure->end_date->translatedFormat('d M Y') }}
                            @endif
                        </p>
                        <p class="text-[11px] text-slate-500">{{ $closure->reason }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <form method="POST" action="{{ route('admin.settings.clinic.closures.cancel-bookings', $closure->id) }}">
                            @csrf
                            <button type="submit" class="admin-btn-secondary !px-2.5 !py-1.5 !text-[11px]"
                                    onclick="return confirm('Batalkan semua booking aktif pada rentang libur ini dan beri tahu pemiliknya?')">
                                <span class="material-symbols-outlined text-[14px]" aria-hidden="true">event_busy</span>
                                Batalkan booking
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.settings.clinic.closures.destroy', $closure->id) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="admin-btn-danger !px-2.5 !py-1.5 !text-[11px]"
                                    onclick="return confirm('Batalkan libur ini? Slot akan kembali sesuai jadwal normal.')">
                                Hapus
                            </button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>

<script>
    (function () {
        const nameInput = document.getElementById('clinic_name');
        const colorInput = document.getElementById('clinic_color');
        const hexInput = document.getElementById('color_hex');
        const logoInput = document.getElementById('clinic_logo');
        if (!nameInput || !colorInput) return;

        const sidebarName = document.getElementById('preview_sidebar_name');
        const sidebarLogo = document.getElementById('preview_sidebar_logo');
        const sidebarInitials = document.getElementById('preview_sidebar_initials');
        const sidebarIcon = document.getElementById('preview_sidebar_icon');
        const cardImg = document.getElementById('preview_card_img');
        const cardAvatar = document.getElementById('preview_card_avatar');
        const cardName = document.getElementById('preview_card_name');
        const cardDot = document.getElementById('preview_card_color_dot');
        const cardHex = document.getElementById('preview_card_color_hex');

        const FALLBACK_NAME = @json(__('clinics.clinic_name'));

        function initialsOf(name) {
            const clean = (name || '').replace(/[^A-Za-z\s]/g, '').trim();
            const words = clean.split(/\s+/).filter(Boolean);
            if (words.length >= 2) return (words[0][0] + words[1][0]).toUpperCase();
            if (clean.length >= 2) return clean.substring(0, 2).toUpperCase();
            return 'PH';
        }

        function showImage(src) {
            [sidebarLogo, cardImg].forEach(function (img) {
                img.src = src;
                img.classList.remove('hidden');
            });
            [sidebarInitials, cardAvatar].forEach(function (el) {
                el.classList.add('hidden');
            });
        }

        function updatePreview() {
            const name = nameInput.value || FALLBACK_NAME;
            const color = colorInput.value;
            const initials = initialsOf(name);

            sidebarName.textContent = name;
            sidebarInitials.textContent = initials;
            sidebarInitials.style.backgroundColor = color;
            sidebarIcon.style.color = color;

            cardName.textContent = name;
            cardAvatar.textContent = initials;
            cardAvatar.style.backgroundColor = color;
            cardDot.style.backgroundColor = color;
            cardHex.textContent = color;
            hexInput.value = color;
        }

        nameInput.addEventListener('input', updatePreview);
        colorInput.addEventListener('input', updatePreview);

        logoInput.addEventListener('change', function (event) {
            const file = event.target.files && event.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (e) { showImage(e.target.result); };
            reader.readAsDataURL(file);
        });
    })();
</script>

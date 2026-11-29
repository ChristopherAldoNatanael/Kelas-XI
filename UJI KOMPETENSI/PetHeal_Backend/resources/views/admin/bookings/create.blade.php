@extends('layouts.admin')

@section('title', 'Buat janji temu — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', 'Buat janji temu')

@section('content')
@php
    // Payload untuk JS preselect; dibentuk di PHP agar Blade tidak perlu
    // mem-parse array literal bertingkat di dalam direktif json.
    $preselectedOwnerPayload = $preselectedOwner ? [
        'id' => $preselectedOwner->id,
        'name' => $preselectedOwner->name,
        'email' => $preselectedOwner->email,
        'phone' => $preselectedOwner->phone,
        'pets' => $preselectedOwner->pets->map(fn ($pet) => [
            'id' => $pet->id,
            'name' => $pet->name,
            'species' => $pet->species,
        ])->values()->all(),
    ] : null;
@endphp
<div class="space-y-6">

    <x-admin.page-header
        title="Buat janji temu"
        eyebrow="Operasional"
        icon="event_available"
        description="Untuk pasien yang menelepon atau datang memesan jadwal. Slot yang ditampilkan sama dengan yang dilihat pasien di aplikasi.">
        <x-slot:actions>
            <a href="{{ route('admin.bookings.index') }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                Kembali ke daftar
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="POST" action="{{ route('admin.bookings.store') }}" class="grid gap-5 lg:grid-cols-3" id="booking-form">
        @csrf

        <div class="space-y-5 lg:col-span-2">
            {{-- Pasien --}}
            <x-admin.panel title="1. Pasien" subtitle="Cari pemilik hewan yang sudah pernah terdaftar di klinik ini.">
                <div class="space-y-4">
                    <div class="relative">
                        <label for="owner-search" class="admin-label">Cari pemilik / hewan</label>
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-slate-400" aria-hidden="true">search</span>
                            <input id="owner-search" type="search" autocomplete="off" class="admin-input"
                                   placeholder="Nama pemilik, email, atau nomor telepon…">
                        </div>
                        <p class="admin-hint">Pasien baru yang belum pernah datang: daftarkan lewat <a class="font-semibold text-primary hover:underline" href="{{ route('admin.walk-ins.index') }}">Walk-in & Darurat</a>, lalu buat janji temu berikutnya.</p>
                        <div id="owner-results" class="mt-2 hidden max-h-64 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900"></div>
                    </div>

                    <input type="hidden" name="user_id" id="owner-id" value="{{ old('user_id', $preselectedOwner?->id) }}" required>

                    <div id="owner-selected" class="hidden rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-400">Pemilik terpilih</p>
                        <p id="owner-selected-name" class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100"></p>
                        <p id="owner-selected-meta" class="text-[11px] text-slate-500"></p>
                    </div>

                    <div>
                        <label for="pet-id" class="admin-label">Hewan</label>
                        <select id="pet-id" name="pet_id" required class="admin-input @error('pet_id') admin-input-error @enderror">
                            <option value="">Pilih hewan</option>
                        </select>
                        @error('pet_id')<p class="admin-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-admin.panel>

            {{-- Jadwal --}}
            <x-admin.panel title="2. Jadwal & dokter" subtitle="Slot mengikuti jam praktik dokter, jam klinik, cuti, dan hari libur.">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="doctor-id" class="admin-label">Dokter</label>
                        <select id="doctor-id" name="doctor_id" required class="admin-input @error('doctor_id') admin-input-error @enderror">
                            <option value="">Pilih dokter</option>
                            @foreach($doctors as $doctor)
                                <option value="{{ $doctor->id }}" @selected((string) old('doctor_id', $selectedDoctorId) === (string) $doctor->id)>
                                    {{ $doctor->name }}{{ $doctor->specialization ? ' · ' . $doctor->specialization : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('doctor_id')<p class="admin-error">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="booking-date" class="admin-label">Tanggal</label>
                        <input id="booking-date" name="booking_date" type="date" required
                               min="{{ now()->toDateString() }}"
                               value="{{ old('booking_date', $selectedDate) }}"
                               class="admin-input @error('booking_date') admin-input-error @enderror">
                        @error('booking_date')<p class="admin-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="booking-time" class="admin-label">Jam tersedia</label>
                        <select id="booking-time" name="booking_time" required class="admin-input @error('booking_time') admin-input-error @enderror">
                            <option value="">Pilih tanggal & dokter terlebih dahulu</option>
                        </select>
                        <p id="slot-status" class="admin-hint">Slot dimuat otomatis setelah dokter dan tanggal dipilih.</p>
                        @error('booking_time')<p class="admin-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-admin.panel>

            {{-- Layanan --}}
            <x-admin.panel title="3. Layanan & catatan" subtitle="Layanan menentukan tarif awal. Bisa diubah saat pemeriksaan.">
                <div class="space-y-4">
                    <div>
                        <label for="service-id" class="admin-label">Layanan</label>
                        <select id="service-id" name="service_id" class="admin-input">
                            <option value="">Belum ditentukan</option>
                            @foreach($services as $service)
                                <option value="{{ $service->id }}" data-price="{{ (float) $service->price }}" @selected((string) old('service_id') === (string) $service->id)>
                                    {{ $service->name }} — Rp {{ number_format((float) $service->price, 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="notes" class="admin-label">Catatan untuk dokter</label>
                        <textarea id="notes" name="notes" rows="3" maxlength="1000" class="admin-input"
                                  placeholder="Keluhan singkat, permintaan khusus, atau sumber booking (telepon/WA).">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </x-admin.panel>
        </div>

        {{-- Ringkasan --}}
        <div class="space-y-5">
            <x-admin.panel title="Ringkasan" subtitle="Periksa sebelum menyimpan.">
                <dl class="space-y-3 text-xs">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Pemilik</dt>
                        <dd id="summary-owner" class="text-right font-semibold text-slate-800 dark:text-slate-100">—</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Hewan</dt>
                        <dd id="summary-pet" class="text-right font-semibold text-slate-800 dark:text-slate-100">—</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Dokter</dt>
                        <dd id="summary-doctor" class="text-right font-semibold text-slate-800 dark:text-slate-100">—</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Jadwal</dt>
                        <dd id="summary-time" class="text-right font-semibold text-slate-800 dark:text-slate-100">—</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-slate-500">Tarif awal</dt>
                        <dd id="summary-price" class="text-right font-semibold text-slate-800 dark:text-slate-100">Rp 0</dd>
                    </div>
                </dl>

                <label class="mt-4 flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-xs dark:border-slate-700">
                    <input type="checkbox" name="confirm_now" value="1" class="mt-0.5 rounded border-slate-300 text-primary focus:ring-primary" @checked(old('confirm_now'))>
                    <span>
                        <span class="block font-semibold text-slate-700 dark:text-slate-200">Langsung konfirmasi</span>
                        <span class="text-slate-500">Pasien sudah setuju lewat telepon/WhatsApp. Bila tidak dicentang, booking masuk sebagai menunggu konfirmasi.</span>
                    </span>
                </label>

                <button type="submit" class="admin-btn-primary mt-4 w-full justify-center">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">event_available</span>
                    Simpan janji temu
                </button>
            </x-admin.panel>

            <div class="rounded-2xl border border-slate-200/70 bg-slate-50 p-4 text-[11px] leading-5 text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
                <p class="font-semibold text-slate-700 dark:text-slate-200">Pembayaran</p>
                <p class="mt-1">Booking dari panel dicatat sebagai belum dibayar. Catat pembayaran DP/lunas dari halaman detail booking agar tercatat di kasir.</p>
            </div>
        </div>
    </form>
</div>

<script>
    (function () {
        const searchInput = document.getElementById('owner-search');
        const results = document.getElementById('owner-results');
        const ownerIdInput = document.getElementById('owner-id');
        const petSelect = document.getElementById('pet-id');
        const selectedBox = document.getElementById('owner-selected');
        const selectedName = document.getElementById('owner-selected-name');
        const selectedMeta = document.getElementById('owner-selected-meta');

        const doctorSelect = document.getElementById('doctor-id');
        const dateInput = document.getElementById('booking-date');
        const timeSelect = document.getElementById('booking-time');
        const slotStatus = document.getElementById('slot-status');

        const serviceSelect = document.getElementById('service-id');

        const summaryOwner = document.getElementById('summary-owner');
        const summaryPet = document.getElementById('summary-pet');
        const summaryDoctor = document.getElementById('summary-doctor');
        const summaryTime = document.getElementById('summary-time');
        const summaryPrice = document.getElementById('summary-price');

        const ownersUrl = @json(route('admin.walk-ins.owners'));
        const slotsUrl = @json(route('admin.bookings.slots'));

        let owners = [];
        let debounceTimer = null;

        function chooseOwner(owner) {
            ownerIdInput.value = owner.id;
            selectedBox.classList.remove('hidden');
            selectedName.textContent = owner.name;
            selectedMeta.textContent = [owner.email, owner.phone].filter(Boolean).join(' · ') || 'Tanpa kontak';
            summaryOwner.textContent = owner.name;

            petSelect.replaceChildren();
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = owner.pets.length ? 'Pilih hewan' : 'Pemilik ini belum punya data hewan';
            petSelect.append(placeholder);

            owner.pets.forEach((pet) => {
                const option = document.createElement('option');
                option.value = pet.id;
                option.textContent = pet.name + (pet.species ? ' · ' + pet.species : '');
                petSelect.append(option);
            });

            results.classList.add('hidden');
            searchInput.value = owner.name + (owner.phone ? ' · ' + owner.phone : '');
        }

        function renderResults(list) {
            results.replaceChildren();

            if (!list.length) {
                const empty = document.createElement('p');
                empty.className = 'px-3 py-3 text-xs text-slate-500';
                empty.textContent = 'Tidak ada pasien yang cocok. Pasien baru didaftarkan lewat Walk-in & Darurat.';
                results.append(empty);
            } else {
                list.forEach((owner) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'flex w-full items-start justify-between gap-3 px-3 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-slate-800/60';

                    const left = document.createElement('span');
                    const name = document.createElement('span');
                    name.className = 'block text-xs font-semibold text-slate-800 dark:text-slate-100';
                    name.textContent = owner.name;
                    const meta = document.createElement('span');
                    meta.className = 'mt-0.5 block text-[11px] text-slate-500';
                    meta.textContent = [owner.email, owner.phone].filter(Boolean).join(' · ');
                    left.append(name, meta);

                    const pets = document.createElement('span');
                    pets.className = 'flex-shrink-0 text-[10px] font-semibold uppercase tracking-wide text-slate-400';
                    pets.textContent = owner.pets.length + ' hewan';

                    button.append(left, pets);
                    button.addEventListener('click', () => chooseOwner(owner));
                    results.append(button);
                });
            }

            results.classList.remove('hidden');
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                window.clearTimeout(debounceTimer);
                const term = searchInput.value.trim();

                if (term.length < 2) {
                    results.classList.add('hidden');
                    return;
                }

                debounceTimer = window.setTimeout(async () => {
                    try {
                        const response = await fetch(ownersUrl + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        const payload = await response.json();
                        owners = payload.data || [];
                        renderResults(owners);
                    } catch (error) {
                        results.classList.add('hidden');
                    }
                }, 250);
            });

            document.addEventListener('click', (event) => {
                if (!results.contains(event.target) && event.target !== searchInput) {
                    results.classList.add('hidden');
                }
            });
        }

        async function loadSlots() {
            const doctorId = doctorSelect.value;
            const date = dateInput.value;

            timeSelect.replaceChildren();
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Memuat slot…';
            timeSelect.append(placeholder);

            if (!doctorId || !date) {
                placeholder.textContent = 'Pilih tanggal & dokter terlebih dahulu';
                slotStatus.textContent = 'Slot dimuat otomatis setelah dokter dan tanggal dipilih.';
                return;
            }

            try {
                const response = await fetch(slotsUrl + '?doctor_id=' + encodeURIComponent(doctorId) + '&date=' + encodeURIComponent(date), { headers: { Accept: 'application/json' } });
                const payload = await response.json();

                timeSelect.replaceChildren();
                const first = document.createElement('option');
                first.value = '';
                first.textContent = 'Pilih jam';
                timeSelect.append(first);

                const slots = payload.slots || [];
                slots.forEach((slot) => {
                    const option = document.createElement('option');
                    option.value = slot.time;
                    option.textContent = slot.time + (slot.available ? '' : ' — sudah terisi');
                    option.disabled = !slot.available;
                    timeSelect.append(option);
                });

                const schedule = payload.schedule || {};
                if (!slots.length) {
                    first.textContent = 'Tidak ada slot pada tanggal ini';
                    slotStatus.textContent = schedule.reason || 'Dokter tidak praktik pada tanggal tersebut.';
                } else {
                    slotStatus.textContent = 'Jam layanan ' + (schedule.start_time || '—') + ' – ' + (schedule.end_time || '—') + '. Slot terisi ditandai dan tidak bisa dipilih.';
                }
            } catch (error) {
                timeSelect.replaceChildren();
                slotStatus.textContent = 'Gagal memuat slot. Coba ubah tanggal atau dokter.';
            }
        }

        [doctorSelect, dateInput].forEach((element) => {
            element.addEventListener('change', loadSlots);
        });

        function syncSummary() {
            const petText = petSelect.options[petSelect.selectedIndex]?.text || '—';
            summaryPet.textContent = petSelect.value ? petText : '—';

            const doctorText = doctorSelect.options[doctorSelect.selectedIndex]?.text || '—';
            summaryDoctor.textContent = doctorSelect.value ? doctorText : '—';

            summaryTime.textContent = dateInput.value && timeSelect.value
                ? dateInput.value + ' · ' + timeSelect.value
                : '—';

            const price = serviceSelect.options[serviceSelect.selectedIndex]?.dataset.price;
            summaryPrice.textContent = price ? 'Rp ' + Number(price).toLocaleString('id-ID') : 'Rp 0';
        }

        [petSelect, doctorSelect, dateInput, timeSelect, serviceSelect].forEach((element) => {
            element.addEventListener('change', syncSummary);
        });

        // Preselect owner dari tautan (mis. dari detail pasien).
        // Data disiapkan di PHP lebih dulu: direktif json dengan array literal
        // bertingkat tidak bisa diparse aman oleh compiler Blade.
        const preselectedOwner = @json($preselectedOwnerPayload);

        if (preselectedOwner) {
            chooseOwner(preselectedOwner);
            if (@json($preselectedPetId)) {
                petSelect.value = String(@json($preselectedPetId));
            }
            syncSummary();
        }

        syncSummary();
        if (doctorSelect.value && dateInput.value) {
            loadSlots();
        }
    })();
</script>
@endsection

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use App\Services\ClinicDeletionService;
use App\Services\ImageService;

class ClinicController extends Controller
{
    /**
     * Aturan validasi lokasi & operasional (dipakai create/update/profil).
     *
     * Longitude wajib bila latitude diisi, agar tidak ada klinik dengan
     * koordinat setengah yang membuat perhitungan jarak salah.
     */
    private function locationRules(): array
    {
        return [
            // Larangan "setengah koordinat" ditegakkan setelah validasi (lihat
            // guardCoordinates) supaya pesannya bahasa manusia, bukan atribut
            // mentah seperti "longitude field is required".
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'city' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:12',
            'pickup_enabled' => 'nullable|boolean',
            'opening_time' => 'nullable|date_format:H:i',
            'closing_time' => 'nullable|date_format:H:i|after:opening_time',
            'operating_days' => 'nullable|array',
            'operating_days.*' => 'in:monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'website' => 'nullable|url|max:255',
        ];
    }

    /**
     * Tolak koordinat setengah (latitude saja / longitude saja) dengan pesan
     * yang bisa ditindaklanjuti admin. Klinik dengan koordinat setengah akan
     * membuat semua perhitungan jarak salah.
     */
    private function guardCoordinates(Request $request): void
    {
        $hasLat = $request->filled('latitude');
        $hasLng = $request->filled('longitude');
        if ($hasLat === $hasLng) {
            return; // lengkap keduanya, atau kosong keduanya
        }
        $missing = $hasLat ? 'longitude' : 'latitude';
        throw ValidationException::withMessages([
            $missing => $hasLat
                ? 'Longitude belum diisi. Isi keduanya, atau kosongkan keduanya.'
                : 'Latitude belum diisi. Isi keduanya, atau kosongkan keduanya.',
        ]);
    }

    /**
     * Ambil field jam operasional dari request.
     * `operating_days` kosong = buka setiap hari (perilaku Clinic::isOpenNow).
     */
    private function operatingData(Request $request): array
    {
        $days = collect($request->input('operating_days', []))
            ->filter(fn ($d) => is_string($d))
            ->map(fn ($d) => strtolower($d))
            ->unique()
            ->values()
            ->all();

        return [
            'opening_time' => $request->filled('opening_time') ? $request->input('opening_time') : null,
            'closing_time' => $request->filled('closing_time') ? $request->input('closing_time') : null,
            'operating_days' => $days === [] ? null : $days,
            // Panjang slot booking yang dipakai endpoint slot & booking admin.
            'slot_interval_minutes' => in_array((int) $request->input('slot_interval_minutes'), [10, 15, 20, 30, 45, 60], true)
                ? (int) $request->input('slot_interval_minutes')
                : 30,
            'website' => $request->filled('website') ? $request->input('website') : null,
        ];
    }

    /**
     * Detail alamat + izin pickup untuk pencarian klinik manual.
     */
    private function pickupData(Request $request): array
    {
        return [
            'city' => $request->filled('city') ? trim((string) $request->input('city')) : null,
            'district' => $request->filled('district') ? trim((string) $request->input('district')) : null,
            'postal_code' => $request->filled('postal_code') ? trim((string) $request->input('postal_code')) : null,
            // Checkbox tidak terkirim saat tidak dicentang → false.
            'pickup_enabled' => $request->boolean('pickup_enabled'),
        ];
    }

    public function index()
    {
        $clinics = Clinic::withCount([
            'doctors',
            'services',
            'bookings',
            'users',
            'medicalRecords',
            'notifications',
            'joinRequests',
            'scheduleExceptions',
        ])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.clinics.index', compact('clinics'));
    }

    public function create()
    {
        return view('admin.clinics.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:clinics,slug|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'address' => 'required|string',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'primary_color' => 'required|regex:/^#[0-9A-Fa-f]{6}$/',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ] + $this->locationRules());
        $this->guardCoordinates($request);

        $data = collect($validated)->only([
            'name', 'slug', 'address', 'phone', 'email', 'primary_color', 'description',
        ])->toArray();
        // MULTI-DISCOVERY: koordinat & jam operasional ikut disimpan agar
        // klinik bisa diurutkan berdasarkan jarak di aplikasi.
        $data = array_merge($data, $this->operatingData($request), $this->pickupData($request));
        // Filled() dengan null dipakai agar koordinat bisa dikosongkan lagi.
        $data['latitude'] = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $data['longitude'] = $request->filled('longitude') ? (float) $request->input('longitude') : null;
        // PHASE 5 (SA-05): absent checkbox = false. Previously defaulted to
        // true, so unchecking "Aktif" could never deactivate via this form.
        $data['is_active'] = $request->boolean('is_active');
        // Klinik yang dibuat super admin tetap "belum tayang" sampai pemilik
        // klinik menyatakan siap (dokter + layanan + jam buka) — P1-5.
        $data['is_published'] = false;

        if ($request->hasFile('logo')) {
            $fileName = time() . '_' . uniqid() . '.jpg';
            $data['logo_path'] = ImageService::process(
                $request->file('logo'),
                'clinics/' . $fileName,
                400,
                85
            );
        }

        $clinic = Clinic::create($data);

        // Auto-create default admin for the new clinic.
        // PHASE 5 (SA-04): random initial password instead of predictable
        // 'admin123' (slug is public), and guard the email collision that
        // previously ended in a 500 on users.email unique.
        $defaultEmail = 'admin@' . $clinic->slug . '.com';
        if (!User::where('email', $defaultEmail)->exists()) {
            $defaultPassword = Str::random(12);
            User::forceCreate([
                'name' => 'Admin ' . $clinic->name,
                'email' => $defaultEmail,
                'password' => Hash::make($defaultPassword),
                'role' => 'clinic_admin',
                'clinic_id' => $clinic->id,
                'phone' => $clinic->phone,
            ]);

            return redirect()->route('admin.clinics.index')
                ->with('success', __('clinics.created_success'))
                ->with('new_clinic_credentials', [
                    'email' => $defaultEmail,
                    'password' => $defaultPassword,
                    'clinic' => $clinic->name,
                ]);
        }

        return redirect()->route('admin.clinics.index')
            ->with('success', __('clinics.created_success'))
            ->with('error', __('clinics.admin_email_taken', ['email' => $defaultEmail]));
    }

    public function edit(Clinic $clinic)
    {
        return view('admin.clinics.edit', compact('clinic'));
    }

    public function update(Request $request, Clinic $clinic)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:clinics,slug,' . $clinic->id . '|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'address' => 'required|string',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'primary_color' => 'required|regex:/^#[0-9A-Fa-f]{6}$/',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ] + $this->locationRules());
        $this->guardCoordinates($request);

        $data = collect($validated)->only([
            'name', 'slug', 'address', 'phone', 'email', 'primary_color', 'description',
        ])->toArray();
        $data = array_merge($data, $this->operatingData($request), $this->pickupData($request));
        $data['latitude'] = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $data['longitude'] = $request->filled('longitude') ? (float) $request->input('longitude') : null;
        // PHASE 5 (SA-05): see store().
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($clinic->logo_path && !filter_var($clinic->logo_path, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($clinic->logo_path);
            }
            $fileName = time() . '_' . uniqid() . '.jpg';
            $data['logo_path'] = ImageService::process(
                $request->file('logo'),
                'clinics/' . $fileName,
                400,
                85
            );
        }

        $clinic->update($data);

        return redirect()->route('admin.clinics.index')->with('success', __('clinics.updated_success'));
    }

    /**
     * Hapus klinik permanen beserta seluruh datanya (super_admin only).
     *
     * Konfirmasi memakai slug klinik — bukan sekadar tombol OK — karena
     * tindakan ini menghapus rekam medis, pembayaran, dan akun pasien.
     */
    public function destroy(Request $request, Clinic $clinic, ClinicDeletionService $deletion)
    {
        $request->validate([
            'confirm_slug' => ['required', 'string'],
        ]);

        if ($request->input('confirm_slug') !== $clinic->slug) {
            return redirect()->route('admin.clinics.index')
                ->with('error', __('clinics.delete_slug_mismatch', ['slug' => $clinic->slug]));
        }

        $clinicId = (int) $clinic->id;
        $clinicName = $clinic->name;

        try {
            // Klinik yang sudah punya riwayat keuangan/medis hanya boleh
            // dinonaktifkan. Penghapusan permanen butuh centang eksplisit
            // (`force_delete_history`), supaya riwayat pasien tidak hilang
            // karena satu klik.
            $summary = $deletion->delete($clinic, $request->boolean('force_delete_history'));
        } catch (\RuntimeException $e) {
            return redirect()->route('admin.clinics.index')->with('error', $e->getMessage());
        }

        // Jangan biarkan sesi menunjuk klinik yang sudah tidak ada.
        if ((int) session('current_clinic_id') === $clinicId) {
            session()->forget('current_clinic_id');
        }

        return redirect()->route('admin.clinics.index')
            ->with('success', __('clinics.deleted_success', [
                'name' => $clinicName,
                'users' => $summary['users'],
                'doctors' => $summary['doctors'],
                'bookings' => $summary['bookings'],
                'records' => $summary['medical_records'],
            ]));
    }

    public function toggleActive(Clinic $clinic)
    {
        $clinic->update(['is_active' => !$clinic->is_active]);
        $status = $clinic->is_active ? __('clinics.activated') : __('clinics.deactivated');
        return redirect()->back()->with('success', __('clinics.toggle_success', ['name' => $clinic->name, 'status' => $status]));
    }

    /**
     * Update the current user's own clinic (limited fields).
     *
     * Deliberately excludes `slug` (used by the Android app as the tenant
     * identity via X-Clinic-Slug — changing it orphans mobile sessions)
     * and `is_active` (deactivating locks out the whole clinic including
     * the editor). Both stay super_admin-only via update().
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'super_admin') {
            $clinic = currentClinic();

            if (!$clinic) {
                return redirect()->route('admin.clinics.index')
                    ->with('warning', __('clinics.select_clinic_first'));
            }
        } else {
            // Tenant roles may only touch their own clinic — resolved from
            // the authenticated user, never from URL/input parameters.
            $clinic = Clinic::findOrFail(requireTenantClinicId($user));
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'required|string',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'primary_color' => 'required|regex:/^#[0-9A-Fa-f]{6}$/',
            'description' => 'nullable|string',
            'license_number' => 'nullable|string|max:100',
            'license_expiry' => 'nullable|date',
        ] + $this->locationRules());
        $this->guardCoordinates($request);

        $data = collect($validated)->only([
            'name', 'address', 'phone', 'email', 'primary_color', 'description',
            'license_number', 'license_expiry',
        ])->toArray();
        // Profil klinik (clinic_admin) juga wajib bisa memperbaiki lokasi,
        // jam operasional, dan izin pickup — tanpa slug/status.
        $data = array_merge($data, $this->operatingData($request), $this->pickupData($request));
        $data['latitude'] = $request->filled('latitude') ? (float) $request->input('latitude') : null;
        $data['longitude'] = $request->filled('longitude') ? (float) $request->input('longitude') : null;

        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($clinic->logo_path && !filter_var($clinic->logo_path, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($clinic->logo_path);
            }
            $fileName = time() . '_' . uniqid() . '.jpg';
            $data['logo_path'] = ImageService::process(
                $request->file('logo'),
                'clinics/' . $fileName,
                400,
                85
            );
        }

        $clinic->update($data);

        // Panel kesiapan di dashboard memakai cache 2 menit; perubahan profil
        // harus langsung terlihat di checklist (P2-5).
        \App\Services\ClinicReadinessService::forget($clinic->id);

        // Jejak perubahan profil klinik (jam buka, izin, lokasi) untuk pemilik
        // dan audit (audit R-2).
        AuditLog::log(
            'clinic.profile.update',
            "Profil klinik {$clinic->name} diperbarui (jam buka, izin, lokasi, atau kontak).",
            $clinic
        );

        return redirect()
            ->route('admin.settings', ['tab' => 'klinik'])
            ->with('success', __('clinics.updated_success'));
    }

    /**
     * Tayangkan / sembunyikan klinik di katalog publik aplikasi.
     *
     * Klinik baru dibuat `is_published = false` supaya pasien tidak menemukan
     * katalog kosong sebelum pemilik menyelesaikan persiapan (audit P1-5).
     * Menayangkan wajib punya minimal satu dokter dan satu layanan aktif;
     * menyembunyikan selalu boleh (mis. klinik ingin berhenti sementara
     * menerima booking baru tanpa mematikan seluruh akun).
     */
    public function publish(Request $request)
    {
        $user = $request->user();

        $clinic = $user->role === 'super_admin'
            ? currentClinic()
            : Clinic::findOrFail(requireTenantClinicId($user));

        if (!$clinic) {
            return back()->with('warning', __('clinics.select_clinic_first'));
        }

        if ($clinic->is_published) {
            $clinic->update([
                'is_published' => false,
            ]);

            \App\Models\AuditLog::log(
                'clinic.unpublished',
                "Klinik {$clinic->name} disembunyikan dari katalog publik.",
                $clinic
            );
            \App\Services\ClinicReadinessService::forget($clinic->id);

            return back()->with('success', 'Klinik disembunyikan dari aplikasi. Booking yang sudah ada tetap berjalan.');
        }

        $activeDoctors = $clinic->doctors()->where('is_active', true)->count();
        $activeServices = $clinic->services()->where('is_active', true)->count();
        $missing = [];

        if ($activeDoctors === 0) {
            $missing[] = 'minimal satu dokter aktif';
        }

        if ($activeServices === 0) {
            $missing[] = 'minimal satu layanan aktif';
        }

        if (!filled($clinic->opening_time) || !filled($clinic->closing_time)) {
            $missing[] = 'jam buka dan jam tutup';
        }

        if ($missing !== []) {
            return back()->with('error', 'Klinik belum bisa ditayangkan. Lengkapi dulu: ' . implode(', ', $missing) . '.');
        }

        $clinic->update([
            'is_published' => true,
            'published_at' => now(),
        ]);

        \App\Models\AuditLog::log(
            'clinic.published',
            "Klinik {$clinic->name} ditayangkan di katalog publik.",
            $clinic
        );
        \App\Services\ClinicReadinessService::forget($clinic->id);

        return back()->with('success', 'Klinik sudah tayang di aplikasi dan bisa ditemukan pasien.');
    }
}
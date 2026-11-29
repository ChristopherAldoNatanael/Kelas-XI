<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicExperienceReview;
use Illuminate\Http\Request;

/**
 * Direktori klinik publik.
 *
 * Satu-satunya halaman publik untuk klinik sebelumnya adalah landing page;
 * klinik yang ingin membagikan "kami ada di PetHeal" tidak punya URL
 * (audit P2-3). Halaman ini membaca data yang sama dengan aplikasi Android,
 * hanya klinik yang sudah ditayangkan (`is_published`) yang muncul.
 */
class PublicClinicController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:80',
            'city' => 'nullable|string|max:80',
        ]);

        $search = trim((string) ($validated['q'] ?? ''));
        $city = trim((string) ($validated['city'] ?? ''));

        $clinics = Clinic::query()
            ->published()
            ->withCount([
                'doctors' => fn ($query) => $query->where('is_active', true),
                'services' => fn ($query) => $query->where('is_active', true),
            ])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . $search . '%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('address', 'like', $like)
                        ->orWhere('city', 'like', $like);
                });
            })
            ->when($city !== '', fn ($query) => $query->where('city', 'like', '%' . $city . '%'))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $cities = Clinic::query()
            ->published()
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return view('public.clinics', compact('clinics', 'cities', 'search', 'city'));
    }

    public function show(string $slug)
    {
        $clinic = Clinic::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $services = $clinic->services()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'price', 'category']);

        $doctors = $clinic->doctors()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'specialization', 'photo', 'available_days', 'start_time', 'end_time']);

        $reviews = ClinicExperienceReview::query()
            ->where('clinic_id', $clinic->id)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $reviewSummary = ClinicExperienceReview::query()
            ->where('clinic_id', $clinic->id)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(AVG(rating), 0) as average')
            ->first();

        $closures = $clinic->closures()
            ->where('end_date', '>=', today()->toDateString())
            ->orderBy('start_date')
            ->limit(3)
            ->get();

        return view('public.clinic', compact(
            'clinic',
            'services',
            'doctors',
            'reviews',
            'reviewSummary',
            'closures'
        ));
    }

    /**
     * Layar nomor antrian untuk ruang tunggu.
     *
     * Halaman read-only tanpa login, diperbarui dengan meta refresh 30 detik
     * agar bisa dibuka di TV/tablet ruang tunggu tanpa perangkat staf.
     */
    public function queue(string $slug)
    {
        $clinic = Clinic::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $today = today()->toDateString();

        $current = Booking::query()
            ->where('clinic_id', $clinic->id)
            ->whereDate('booking_date', $today)
            ->whereIn('queue_status', ['called', 'in_service'])
            ->orderByDesc('called_at')
            ->first(['id', 'queue_number', 'queue_status', 'called_at']);

        $waiting = Booking::query()
            ->where('clinic_id', $clinic->id)
            ->whereDate('booking_date', $today)
            ->where('queue_status', 'waiting')
            ->count();

        $lastDone = Booking::query()
            ->where('clinic_id', $clinic->id)
            ->whereDate('booking_date', $today)
            ->where('queue_status', 'done')
            ->orderByDesc('queue_finished_at')
            ->value('queue_number');

        return view('public.queue', compact('clinic', 'current', 'waiting', 'lastDone'));
    }
}

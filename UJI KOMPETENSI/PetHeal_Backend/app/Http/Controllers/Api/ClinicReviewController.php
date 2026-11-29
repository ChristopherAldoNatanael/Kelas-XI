<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicExperienceReview;
use Illuminate\Http\Request;

/**
 * Ulasan pengalaman klinik.
 *
 * Ulasan hanya boleh dibuat dari booking yang benar-benar selesai di klinik
 * tersebut, satu ulasan per booking. Rata-rata dihitung dari tabel ini dan
 * tidak mengubah rating dokter.
 */
class ClinicReviewController extends Controller
{
    public function index(string $slug)
    {
        $clinic = Clinic::where('slug', $slug)->where('is_active', true)->firstOrFail();

        $reviews = ClinicExperienceReview::with('user')
            ->where('clinic_id', $clinic->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        $average = $reviews->avg('rating');

        return response()->json([
            'success' => true,
            'data' => [
                'average_rating' => $average !== null ? round((float) $average, 1) : null,
                'total_reviews' => ClinicExperienceReview::where('clinic_id', $clinic->id)->count(),
                'reviews' => $reviews->map(fn (ClinicExperienceReview $review) => [
                    'id' => $review->id,
                    'rating' => (int) $review->rating,
                    'review' => $review->review,
                    'user_name' => $this->displayName($review->user?->name),
                    'created_at' => $review->created_at?->toIso8601String(),
                ])->values()->all(),
            ],
        ]);
    }

    public function store(Request $request, int $bookingId)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:1000',
        ]);

        $booking = Booking::where('id', $bookingId)
            ->where('user_id', $request->user()->id)
            ->where('status', 'completed')
            ->first();

        if (!$booking) {
            return response()->json([
                'success' => false,
                'message' => 'Ulasan hanya dapat dibuat dari booking yang sudah selesai.',
            ], 404);
        }

        if (ClinicExperienceReview::where('booking_id', $booking->id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Booking ini sudah pernah dinilai.',
            ], 409);
        }

        $review = ClinicExperienceReview::create([
            'clinic_id' => $booking->clinic_id,
            'user_id' => $request->user()->id,
            'booking_id' => $booking->id,
            'rating' => (int) $request->input('rating'),
            'review' => $request->input('review'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Terima kasih. Ulasan Anda membantu klinik menjadi lebih baik.',
            'data' => [
                'id' => $review->id,
                'rating' => (int) $review->rating,
                'review' => $review->review,
            ],
        ], 201);
    }

    private function displayName(?string $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return 'Pemilik hewan';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $first = $parts[0] ?? $name;
        $initial = isset($parts[1]) ? mb_substr($parts[1], 0, 1) . '.' : '';

        return trim($first . ' ' . $initial);
    }
}

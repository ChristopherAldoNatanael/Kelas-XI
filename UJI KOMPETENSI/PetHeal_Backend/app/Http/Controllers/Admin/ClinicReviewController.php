<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClinicExperienceReview;
use Illuminate\Http\Request;

/**
 * Ulasan pengalaman klinik (kebersihan, waktu tunggu, pelayanan).
 *
 * Ulasan sudah masuk ke database lewat API sejak lama, tetapi tidak pernah ada
 * permukaan admin untuk membacanya, sehingga keluhan pasien tidak pernah
 * terjawab (audit P1-18 / Q-1). Halaman ini menampilkan rating + komentar dan
 * memungkinkan satu balasan resmi per ulasan.
 */
class ClinicReviewController extends Controller
{
    public function index(Request $request)
    {
        $clinicId = currentClinicId();

        abort_unless($clinicId, 403, 'Pilih klinik terlebih dahulu.');

        $request->validate([
            'rating' => 'nullable|integer|min:1|max:5',
        ]);

        $base = ClinicExperienceReview::query()->where('clinic_id', $clinicId);

        $summary = (clone $base)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(AVG(rating), 0) as average')
            ->selectRaw('SUM(CASE WHEN reply IS NULL THEN 1 ELSE 0 END) as unanswered')
            ->first();

        $distribution = (clone $base)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $reviews = (clone $base)
            ->with([
                'user:id,name',
                'booking:id,booking_date,pet_id',
                'booking.pet:id,name',
                'replier:id,name',
            ])
            ->when($request->filled('rating'), fn ($query) => $query->where('rating', (int) $request->input('rating')))
            ->when($request->input('filter') === 'unanswered', fn ($query) => $query->whereNull('reply'))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.clinic-reviews.index', [
            'reviews' => $reviews,
            'average' => round((float) ($summary->average ?? 0), 2),
            'total' => (int) ($summary->total ?? 0),
            'unanswered' => (int) ($summary->unanswered ?? 0),
            'distribution' => $distribution,
        ]);
    }

    public function reply(Request $request, $id)
    {
        $clinicId = currentClinicId();

        $validated = $request->validate([
            'reply' => 'required|string|min:3|max:1000',
        ], [
            'reply.required' => 'Tulis balasan terlebih dahulu.',
            'reply.min' => 'Balasan minimal 3 karakter.',
        ]);

        $review = ClinicExperienceReview::query()
            ->where('clinic_id', $clinicId)
            ->findOrFail($id);

        $review->update([
            'reply' => trim($validated['reply']),
            'replied_at' => now(),
            'replied_by' => auth()->id(),
        ]);

        AuditLog::log(
            'clinic_review.reply',
            'Membalas ulasan klinik #' . $review->id . ' (rating ' . $review->rating . '/5).',
            $review
        );

        return back()->with('success', 'Balasan tersimpan dan akan terlihat oleh pasien.');
    }
}

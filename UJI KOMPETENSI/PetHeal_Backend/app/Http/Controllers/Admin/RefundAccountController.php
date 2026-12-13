<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserRefundAccount;
use App\Services\BankAccount\RefundAccountManager;
use Illuminate\Http\Request;

/**
 * Peninjauan rekening pengembalian dana — khusus super_admin.
 *
 * Nomor rekening selalu disamarkan di daftar. Konfirmasi admin HANYA berarti
 * admin sudah memeriksa data, bukan verifikasi dari bank.
 */
class RefundAccountController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $accounts = UserRefundAccount::query()
            ->with(['user:id,name,email', 'bank:id,code,name,short_name'])
            ->when($status !== '', fn ($q) => $q->where('verification_status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('user', function ($user) use ($search) {
                    $user->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.refund-accounts.index', [
            'accounts' => $accounts,
            'status' => $status,
            'search' => $search,
            'statuses' => UserRefundAccount::STATUS_LABELS,
            'stats' => [
                'total' => UserRefundAccount::count(),
                'pending' => UserRefundAccount::where('verification_status', UserRefundAccount::STATUS_PENDING_REVIEW)->count(),
                'confirmed' => UserRefundAccount::where('verification_status', UserRefundAccount::STATUS_ADMIN_CONFIRMED)->count(),
                'rejected' => UserRefundAccount::whereIn('verification_status', [
                    UserRefundAccount::STATUS_REJECTED, UserRefundAccount::STATUS_DISABLED,
                ])->count(),
            ],
        ]);
    }

    public function review(Request $request, UserRefundAccount $refundAccount, RefundAccountManager $manager)
    {
        $data = $request->validate([
            'status' => ['required', 'in:admin_confirmed,rejected,disabled'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ], [
            'status.required' => __('admin.refund_accounts.validation.status_required'),
            'status.in' => __('admin.refund_accounts.validation.status_unknown'),
        ]);

        $manager->adminReview(
            $refundAccount,
            $request->user(),
            $data['status'],
            $data['review_note'] ?? null,
        );

        return back()->with('success', __('admin.refund_accounts.review_saved'));
    }
}

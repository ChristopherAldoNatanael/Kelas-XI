<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BankAccountValidateRequest;
use App\Http\Requests\StoreRefundAccountRequest;
use App\Http\Requests\UpdateRefundAccountRequest;
use App\Http\Resources\BankResource;
use App\Http\Resources\RefundAccountResource;
use App\Models\Bank;
use App\Models\UserRefundAccount;
use App\Services\BankAccount\BankAccountValidationResult;
use App\Services\BankAccount\BankCatalogService;
use App\Services\BankAccount\RefundAccountManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Rekening pengembalian dana — validasi lokal, tanpa API bank.
 *
 * Endpoint:
 * - GET    /api/banks
 * - GET    /api/banks/{code}/validation-rules
 * - POST   /api/auth/refund-accounts/validate
 * - GET    /api/auth/refund-accounts
 * - POST   /api/auth/refund-accounts
 * - PUT    /api/auth/refund-accounts/{id}
 * - DELETE /api/auth/refund-accounts/{id}
 * - POST   /api/auth/refund-accounts/{id}/primary
 *
 * Nomor rekening selalu disamarkan di respons. Tidak ada klaim bahwa rekening
 * aktif atau nama pemilik terverifikasi bank.
 */
class RefundAccountController extends Controller
{
    public function __construct(
        private readonly RefundAccountManager $accounts,
        private readonly BankCatalogService $catalog,
    ) {}

    public function banks(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'in:bumn,swasta_nasional,bpd,syariah,asing,digital,ewallet'],
        ]);

        $banks = $this->catalog->active(
            $validated['search'] ?? null,
            $validated['category'] ?? null,
        );

        return response()->json([
            'success' => true,
            'data' => [
                'banks' => BankResource::collection($banks)->resolve(),
                'total' => $banks->count(),
                'policy' => $this->catalog->policy(),
            ],
        ]);
    }

    /** Aturan validasi satu bank, termasuk status sumber aturannya. */
    public function validationRules(string $code): JsonResponse
    {
        $bank = Bank::query()->where('code', $code)->first();

        abort_if(! $bank, 404, 'Bank tidak ditemukan.');

        return response()->json([
            'success' => true,
            'data' => (new BankResource($bank))->resolve(),
        ]);
    }

    /** Validasi format tanpa menyimpan apa pun. */
    public function validateAccount(BankAccountValidateRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $bankId = $validated['bank_id'] ?? null;
        $bank = $bankId
            ? Bank::query()->find($bankId)
            : $this->catalog->findActiveByCode((string) ($validated['bank_code'] ?? ''));

        $result = $this->accounts->validate(
            user: $request->user(),
            bankId: $bank?->id,
            accountNumber: $validated['account_number'],
            holder: $validated['account_holder_name'],
            ownershipConfirmed: (bool) ($validated['ownership_confirmed'] ?? false),
        );

        if (! $bank && ! isset($result->errors['bank_id'])) {
            // bank_code kosong / tidak dikenal tetap dijelaskan sebagai error.
            $result = new BankAccountValidationResult(
                valid: false,
                errors: ['bank_id' => 'Bank yang dipilih tidak dikenal.'],
            );
        }

        return response()->json([
            'success' => true,
            'data' => $result->toArray(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $accounts = $this->accounts->listFor($request->user());

        return response()->json([
            'success' => true,
            'data' => [
                'accounts' => RefundAccountResource::collection($accounts)->resolve(),
                'total' => $accounts->count(),
                'has_primary' => $accounts->contains(fn (UserRefundAccount $a) => $a->is_primary),
            ],
        ]);
    }

    public function store(StoreRefundAccountRequest $request): JsonResponse
    {
        $account = $this->accounts->create($request->user(), $request->validated(), $request);

        return response()->json([
            'success' => true,
            'message' => 'Rekening berhasil disimpan. Format sesuai; status belum diverifikasi bank.',
            'data' => (new RefundAccountResource($account))->resolve(),
        ], 201);
    }

    public function update(UpdateRefundAccountRequest $request, UserRefundAccount $refundAccount): JsonResponse
    {
        Gate::authorize('update', $refundAccount);

        $account = $this->accounts->update($request->user(), $refundAccount, $request->validated(), $request);

        return response()->json([
            'success' => true,
            'message' => 'Rekening berhasil diperbarui.',
            'data' => (new RefundAccountResource($account))->resolve(),
        ]);
    }

    public function destroy(Request $request, UserRefundAccount $refundAccount): JsonResponse
    {
        Gate::authorize('delete', $refundAccount);

        $this->accounts->delete($request->user(), $refundAccount, $request);

        return response()->json([
            'success' => true,
            'message' => 'Rekening berhasil dihapus.',
        ]);
    }

    public function setPrimary(Request $request, UserRefundAccount $refundAccount): JsonResponse
    {
        Gate::authorize('setPrimary', $refundAccount);

        $account = $this->accounts->setPrimary($request->user(), $refundAccount);

        return response()->json([
            'success' => true,
            'message' => 'Rekening utama berhasil diubah.',
            'data' => (new RefundAccountResource($account))->resolve(),
        ]);
    }
}

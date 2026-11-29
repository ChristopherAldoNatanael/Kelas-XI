<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ResolvesPetShopScope;
use App\Http\Controllers\Controller;
use App\Models\PaymentRefund;
use App\Models\ProductOrder;
use App\Services\PaymentService;
use App\Services\PickupPassService;
use App\Services\ProductOrderService;
use App\Services\ReceiptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PetShopOrderController extends Controller
{
    use ResolvesPetShopScope;

    public function __construct(
        private readonly ProductOrderService $orders,
        private readonly PaymentService $payments,
        private readonly ReceiptService $receipts,
        private readonly PickupPassService $pickups
    ) {}

    public function index(Request $request)
    {
        $clinicId = $this->scopeClinicId();

        $orders = ProductOrder::with(['items', 'user:id,name'])
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', $request->input('payment_status')))
            // Jenis pembayaran: online (Midtrans) atau bayar di klinik.
            ->when(
                in_array($request->input('payment_method'), [
                    ProductOrder::METHOD_ONLINE,
                    ProductOrder::METHOD_PAY_AT_CLINIC,
                ], true),
                fn ($q) => $q->where('payment_method', $request->input('payment_method'))
            )
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim((string) $request->input('search'));
                $q->where(function ($inner) use ($search) {
                    $inner->where('order_number', 'like', '%' . $search . '%')
                        ->orWhere('customer_name', 'like', '%' . $search . '%')
                        ->orWhere('customer_phone', 'like', '%' . $search . '%');
                });
            })
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($request->input('from'))->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($request->input('to'))->endOfDay()))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pet-shop.orders.index', [
            'orders' => $orders,
            'statuses' => ProductOrder::TRANSITIONS,
            'statusCounts' => ProductOrder::query()
                ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
        ]);
    }

    public function show(ProductOrder $order)
    {
        $this->authorizeOrder($order);

        $order->load([
            'items',
            'statusHistories',
            'user:id,name,email',
            'clinic:id,name,address,phone',
            'payments.refunds',
            'pickupPass',
            'handover.staff',
        ]);

        return view('admin.pet-shop.orders.show', compact('order'));
    }

    /**
     * Bukti pembayaran versi staf klinik. Hanya untuk pesanan lunas; struk
     * tidak pernah dibuat dari status pesanan saja.
     */
    public function receipt(ProductOrder $order)
    {
        $this->authorizeOrder($order);

        abort_unless($this->receipts->canIssue($order), 404);

        $pdf = $this->receipts->renderPdf($order);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $this->receipts->fileName($order) . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function transition(Request $request, ProductOrder $order)
    {
        $this->authorizeOrder($order);

        $validated = $request->validate([
            'status' => 'required|in:accepted,preparing,ready_for_pickup,completed,rejected',
            'note' => 'nullable|string|max:200',
            'reason' => 'nullable|string|max:200|required_if:status,rejected',
        ]);

        try {
            if ($validated['status'] === ProductOrder::STATUS_COMPLETED) {
                // Satu jalur penyelesaian untuk dua pintu masuk (halaman Pesanan
                // dan halaman Pengambilan): keduanya memakai confirmHandover,
                // sehingga riwayat serah terima tidak pernah bolong. Bedanya
                // hanya kode pengambilan diverifikasi atau tidak ("manual").
                // Pesanan bayar-di-klinik dilunasi lebih dulu supaya aturan
                // "barang hanya keluar setelah dibayar" tetap dipegang service.
                $settled = $order->fresh();
                if ($settled->isPayAtClinic() && !$settled->isPaid()) {
                    $this->payments->recordCashPayment($settled, $request->user());
                    // Samakan dengan perilaku transition(completed): pesanan
                    // bayar-di-klinik dianggap lunas begitu kas dicatat, supaya
                    // confirmHandover boleh menyerahkan barang.
                    $settled->forceFill(['payment_status' => ProductOrder::PAYMENT_PAID])->save();
                    $settled->refresh();
                }

                $result = $this->pickups->confirmHandover($settled, $request->user(), 'manual');
                $updated = $result['order'];
            } else {
                $updated = $this->orders->transition(
                    $order,
                    $validated['status'],
                    'clinic_admin',
                    $request->user(),
                    $validated['note'] ?? null,
                    $validated['reason'] ?? null
                );
            }
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        // Pembayaran tunai dicatat saat pesanan diselesaikan.
        if ($updated->status === ProductOrder::STATUS_COMPLETED && $updated->isPayAtClinic()) {
            $this->payments->recordCashPayment($updated, $request->user());
        }

        // Penolakan pesanan yang sudah dibayar online memulai refund yang sah.
        if ($updated->status === ProductOrder::STATUS_REJECTED
            && $updated->payment_status === ProductOrder::PAYMENT_REFUND_PENDING) {
            $payment = $updated->latestPayment();

            if ($payment) {
                $result = $this->payments->requestRefund(
                    $payment,
                    (int) $payment->gross_amount - (int) $payment->refunded_amount,
                    'Pesanan ditolak klinik: ' . ($validated['reason'] ?? '-'),
                    $request->user()
                );

                return back()->with(
                    $result['success'] ? 'success' : 'error',
                    $result['success']
                        ? __('petshop.order_rejected_refund_started')
                        : ($result['message'] ?? __('petshop.order_rejected_refund_manual'))
                );
            }
        }

        return back()->with('success', __('petshop.order_status_updated'));
    }

    public function confirmRefund(Request $request, PaymentRefund $refund)
    {
        $refund->loadMissing('payment.payable');
        $payment = $refund->payment;

        abort_unless($payment !== null, 404);

        $clinicId = $this->scopeClinicId();
        if ($clinicId === null) {
            abort_unless(isSuperAdmin(), 404);
        } else {
            abort_unless((int) $payment->clinic_id === (int) $clinicId, 404);
        }

        $validated = $request->validate([
            'result' => 'required|in:succeeded,failed',
            'note' => 'nullable|string|max:255',
            'proof' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ]);

        $this->payments->confirmRefund(
            $refund,
            $validated['result'] === 'succeeded',
            $validated['note'] ?? null,
            $request->user()
        );

        // Bukti transfer hanya bermakna untuk refund yang berhasil. Simpan
        // setelah status dikonfirmasi agar tidak ada bukti menggantung pada
        // refund yang gagal.
        if ($validated['result'] === 'succeeded' && $request->hasFile('proof')) {
            $file = $request->file('proof');
            $path = $file->store('refund-proofs', 'public');
            $extension = strtolower($file->getClientOriginalExtension());

            $refund->refresh()->forceFill([
                'proof_path' => $path,
                'proof_type' => $extension === 'pdf' ? 'pdf' : 'image',
            ])->save();
        }

        return back()->with('success', __('petshop.refund_updated'));
    }
}

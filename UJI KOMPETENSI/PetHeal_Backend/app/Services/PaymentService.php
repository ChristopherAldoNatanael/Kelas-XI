<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicMerchantConfig;
use App\Models\MedicalRecord;
use App\Models\Payment;
use App\Models\PaymentNotification;
use App\Models\PaymentRefund;
use App\Models\PaymentStatusHistory;
use App\Models\ProductOrder;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Payment Service terpusat.
 *
 * Semua transaksi online (booking DP/lunas/pelunasan dan Pet Shop) memakai
 * satu jalur: PaymentAccountResolver menentukan akun Midtrans, lalu
 * MidtransAccountGateway membuat transaksi dengan kredensial akun tersebut.
 *
 * Tidak ada token yang dibuat dengan Server Key global tanpa keputusan
 * routing eksplisit, sehingga dana tidak pernah berpindah ke merchant yang
 * salah hanya karena konfigurasi klinik belum lengkap.
 */
class PaymentService
{
    public function __construct(
        private readonly MidtransPartnerGateway $partnerGateway,
        private readonly ProductStockService $stock,
        private readonly PaymentStatusService $bookingPaymentStatus,
        private readonly ProductOrderService $orders,
        private readonly PaymentAccountResolver $resolver,
        private readonly MidtransAccountGateway $gateway
    ) {}

    /**
     * Ketersediaan pembayaran online sebuah klinik.
     *
     * @return array{available:bool, reason:?string, provider:?string, environment:string, source:?string, merchant_label:?string, commission_percent:float}
     */
    public function onlineAvailability(Clinic $clinic): array
    {
        $availability = $this->resolver->availability($clinic);
        $config = ClinicMerchantConfig::where('clinic_id', $clinic->id)->first();

        return $availability + [
            'commission_percent' => (float) ($config?->commission_percent ?? 0),
        ];
    }

    /**
     * Pembagian dana (komisi platform) untuk satu transaksi.
     *
     * Mengembalikan null — artinya "tidak ada split", perilaku yang berlaku
     * sejak awal — kecuali SEMUA syarat berikut terpenuhi:
     *  1. `MIDTRANS_SPLIT_ENABLED=true` (fitur Midtrans Partner sudah disetujui),
     *  2. klinik punya `commission_percent` > 0,
     *  3. merchant platform dikonfigurasi.
     *
     * Dengan begitu kalkulator komisi yang dulu hanya dipakai unit test kini
     * benar-benar menulis `payments.split_settings`, tanpa mengubah checkout
     * pada instalasi yang belum memakai split.
     *
     * Kesalahan konfigurasi TIDAK pernah menggagalkan pembayaran: dicatat di
     * log dan dana dianggap tidak dibagi (perilaku paling aman bagi pasien).
     */
    private function splitFor(ResolvedPaymentAccount $account, int $gross, ?int $clinicId): ?array
    {
        if (! config('services.midtrans.partner.split_enabled', false) || ! $clinicId) {
            return null;
        }

        $commission = (float) (ClinicMerchantConfig::where('clinic_id', $clinicId)->value('commission_percent') ?? 0);
        if ($commission <= 0) {
            return null;
        }

        try {
            $result = (new PaymentSplitCalculator())->calculate(
                $gross,
                $commission,
                (string) $account->merchantId,
                $this->partnerGateway->platformMerchantId()
            );

            return $result['settings'];
        } catch (\Throwable $e) {
            Log::warning('Split pembayaran dilewati', [
                'clinic_id' => $clinicId,
                'gross_amount' => $gross,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Buat transaksi online untuk booking (DP, lunas, atau pelunasan).
     *
     * Nominal SELALU dihitung dari kolom booking di database, bukan dari
     * request. `$requestedOrderId` hanya dipakai bila formatnya cocok dengan
     * booking & jenis pembayaran; selain itu server membuat order id sendiri.
     */
    public function createBookingPayment(
        Booking $booking,
        string $kind,
        ?string $requestedOrderId = null,
        ?array $enabledPayments = null
    ): Payment {
        // Satu intent online per booking pada satu waktu. Tanpa ini dua request
        // yang berdekatan (tap ganda, retry jaringan, atau dua perangkat) sama-sama
        // lolos pemeriksaan "sudah ada transaksi pending?" lalu membuat dua baris
        // `payments` untuk tagihan yang sama. Keduanya bisa dibayar dan
        // `paid_amount` melampaui total tagihan.
        //
        // Request kedua menunggu maksimal 5 detik, lalu memakai transaksi yang
        // dibuat request pertama (findReusableBookingPayment).
        $lock = Cache::lock('payment-intent-booking:' . $booking->id, 20);

        try {
            $acquired = $lock->block(5);
        } catch (LockTimeoutException $e) {
            $acquired = false;
        }

        if (!$acquired) {
            throw new RuntimeException(__('payments.payment_in_progress'));
        }

        try {
            return $this->buildBookingPayment($booking, $kind, $requestedOrderId, $enabledPayments);
        } finally {
            $lock->release();
        }
    }

    private function buildBookingPayment(
        Booking $booking,
        string $kind,
        ?string $requestedOrderId = null,
        ?array $enabledPayments = null
    ): Payment {
        $booking->loadMissing(['pet', 'user']);

        if ($booking->status === 'cancelled') {
            throw new RuntimeException(__('payments.booking_not_payable'));
        }

        // Booking berstatus `completed` TETAP boleh dibayar selama masih ada sisa
        // tagihan. Rekam medis menutup kunjungan lebih dulu, sedangkan pembayaran
        // di kasir sering menyusul; sebelumnya penolakan ini membuat sisa tagihan
        // kunjungan yang sudah selesai mustahil ditagih lewat aplikasi.
        if ($booking->payment_status === 'paid') {
            throw new RuntimeException(__('payments.booking_already_paid'));
        }

        $amount = $this->bookingAmountFor($booking, $kind);
        $requestedChannels = $this->normalizeSnapChannels($enabledPayments);

        $reusable = $this->findReusableBookingPayment($booking, $amount, $requestedChannels);

        if ($reusable) {
            return $reusable;
        }

        // Token yang tersisa <2 menit akan segera kedaluwarsa di Midtrans.
        // Menampilkannya membuat Snap menjawab "transaction has expired",
        // jadi transaksi baru dibuat. Payment lama TIDAK diubah statusnya di
        // sini: webhook tetap sumber kebenaran (bisa saja sudah settlement
        // tetapi notifikasinya terlambat).

        // Idempotensi: request ulang dengan order id yang sama tidak membuat
        // transaksi (dan tagihan) kedua.
        if ($requestedOrderId !== null && $requestedOrderId !== '') {
            $existing = Payment::where('provider_order_id', $requestedOrderId)->first();

            if ($existing
                && $existing->payable_type === Booking::class
                && (int) $existing->payable_id === (int) $booking->id
                && (int) $existing->gross_amount === $amount
                && $this->paymentMatchesChannels($existing, $requestedChannels)
                && in_array($existing->status, [Payment::STATUS_UNPAID, Payment::STATUS_PENDING], true)) {
                return $existing;
            }
        }

        $lockedPayment = $kind === 'remaining'
            ? $this->resolver->lockedRouteForBooking($booking->id)
            : null;

        try {
            $account = $this->resolver->resolve($booking->clinic_id, $lockedPayment);
        } catch (PaymentRoutingException $e) {
            $this->resolver->logRouting(
                $booking->clinic_id,
                [],
                \App\Models\PaymentRoutingLog::OUTCOME_REJECTED,
                $e->reason,
                null,
                Booking::class,
                $booking->id
            );

            throw $e;
        }

        $orderId = $this->bookingOrderId($booking, $kind, $requestedOrderId);

        $payment = Payment::create([
            'payment_code' => Payment::generatePaymentCode(),
            'provider' => 'midtrans',
            'payment_type' => Payment::TYPE_CONSULTATION,
            'clinic_id' => $booking->clinic_id,
            'user_id' => $booking->user_id,
            'payable_type' => Booking::class,
            'payable_id' => $booking->id,
            'provider_order_id' => $orderId,
            'payment_account_id' => $account->paymentAccountId,
            'payment_credential_version_id' => $account->credentialVersionId,
            'routing_source' => $account->routingSource,
            'merchant_id' => $account->merchantId,
            'environment' => $account->environment,
            'gross_amount' => $amount,
            'currency' => 'IDR',
            'status' => Payment::STATUS_UNPAID,
            'provider_status' => 'created',
            'expires_at' => now()->addMinutes(30),
            'split_settings' => $this->splitFor($account, $amount, $booking->clinic_id),
            'metadata' => [
                'booking_id' => $booking->id,
                'intent' => $kind,
                'gateway' => 'midtrans_' . $account->routingSource,
                'merchant_label' => $account->label,
                // Token Snap mengunci daftar metode saat dibuat. Simpan pilihan
                // agar token lama dengan kanal berbeda tidak dipakai ulang
                // (mis. pilih ShopeePay tetapi token lama menampilkan QRIS).
                'enabled_payments' => $requestedChannels,
            ],
        ]);

        $this->recordHistory($payment, null, Payment::STATUS_UNPAID, 'system', 'Payment booking dibuat');

        $this->resolver->logRouting(
            $booking->clinic_id,
            $account->toLogContext(),
            \App\Models\PaymentRoutingLog::OUTCOME_RESOLVED,
            null,
            $payment,
            Booking::class,
            $booking->id
        );

        $result = $this->gateway->createTransaction(
            $account,
            $this->bookingSnapPayload($booking, $payment, $kind, $enabledPayments)
        );

        if (!($result['success'] ?? false)) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'provider_status' => 'create_failed',
            ]);
            $this->recordHistory($payment, Payment::STATUS_UNPAID, Payment::STATUS_FAILED, 'system', $result['message'] ?? 'Gagal membuat transaksi');

            throw new PaymentGatewayException($result['message'] ?? __('payments.gateway_failed'));
        }

        $payment->update([
            'status' => Payment::STATUS_PENDING,
            'provider_status' => 'pending',
            'snap_token' => $result['data']['token'] ?? null,
            'redirect_url' => $result['data']['redirect_url'] ?? null,
            'provider_transaction_id' => $result['data']['transaction_id'] ?? null,
        ]);

        $this->recordHistory($payment, Payment::STATUS_UNPAID, Payment::STATUS_PENDING, 'system', 'Menunggu pembayaran');

        return $payment->fresh();
    }

    /**
     * Buat (atau pakai ulang) payment online untuk satu pesanan Pet Shop.
     */
    public function createPetShopPayment(ProductOrder $order): Payment
    {
        $lock = Cache::lock('payment-intent-order:' . $order->id, 20);

        try {
            $acquired = $lock->block(5);
        } catch (LockTimeoutException $e) {
            $acquired = false;
        }

        if (!$acquired) {
            throw new RuntimeException('Pembayaran pesanan ini sedang diproses. Coba lagi sebentar.');
        }

        try {
            return $this->buildPetShopPayment($order);
        } finally {
            $lock->release();
        }
    }

    private function buildPetShopPayment(ProductOrder $order): Payment
    {
        if ($order->isFinal() || $order->isPaid()) {
            throw new RuntimeException('Pesanan ini tidak dapat dibayar lagi.');
        }

        $order->loadMissing('clinic');

        try {
            $account = $this->resolver->resolve($order->clinic_id);
        } catch (PaymentRoutingException $e) {
            $this->resolver->logRouting(
                $order->clinic_id,
                [],
                \App\Models\PaymentRoutingLog::OUTCOME_REJECTED,
                $e->reason,
                null,
                ProductOrder::class,
                $order->id
            );

            throw $e;
        }

        $existing = $order->payments()
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('redirect_url')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $payment = Payment::create([
            'payment_code' => Payment::generatePaymentCode(),
            'provider' => 'midtrans',
            'payment_type' => Payment::TYPE_PET_SHOP,
            'clinic_id' => $order->clinic_id,
            'user_id' => $order->user_id,
            'payable_type' => ProductOrder::class,
            'payable_id' => $order->id,
            'provider_order_id' => $this->makeProviderOrderId($order),
            'payment_account_id' => $account->paymentAccountId,
            'payment_credential_version_id' => $account->credentialVersionId,
            'routing_source' => $account->routingSource,
            'merchant_id' => $account->merchantId,
            'environment' => $account->environment,
            'gross_amount' => (int) $order->total_amount,
            'currency' => 'IDR',
            'status' => Payment::STATUS_UNPAID,
            'provider_status' => 'created',
            'expires_at' => now()->addMinutes((int) config('petshop.online_reservation_minutes', 30)),
            'split_settings' => $this->splitFor($account, (int) $order->total_amount, $order->clinic_id),
            'metadata' => [
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'gateway' => 'midtrans_' . $account->routingSource,
                'merchant_label' => $account->label,
            ],
        ]);

        $this->recordHistory($payment, null, Payment::STATUS_UNPAID, 'system', 'Payment dibuat');

        $this->resolver->logRouting(
            $order->clinic_id,
            $account->toLogContext(),
            \App\Models\PaymentRoutingLog::OUTCOME_RESOLVED,
            null,
            $payment,
            ProductOrder::class,
            $order->id
        );

        $result = $this->gateway->createTransaction(
            $account,
            $this->petShopSnapPayload($order, $payment)
        );

        if (!($result['success'] ?? false)) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'provider_status' => 'create_failed',
            ]);
            $this->recordHistory($payment, Payment::STATUS_UNPAID, Payment::STATUS_FAILED, 'system', $result['message'] ?? 'Gagal membuat transaksi');

            throw new PaymentGatewayException($result['message'] ?? 'Gagal membuat transaksi pembayaran.');
        }

        $payment->update([
            'status' => Payment::STATUS_PENDING,
            'provider_status' => 'pending',
            'snap_token' => $result['data']['token'] ?? null,
            'redirect_url' => $result['data']['redirect_url'] ?? null,
            'provider_transaction_id' => $result['data']['transaction_id'] ?? null,
        ]);

        $this->recordHistory($payment, Payment::STATUS_UNPAID, Payment::STATUS_PENDING, 'system', 'Menunggu pembayaran');

        if ($order->payment_status === ProductOrder::PAYMENT_UNPAID) {
            $order->forceFill(['payment_status' => ProductOrder::PAYMENT_PENDING])->save();
        }

        return $payment->fresh();
    }

    /**
     * Buat (atau pakai ulang) pembayaran online biaya tambahan rekam medis.
     *
     * Sebelumnya endpoint MEDREC memanggil `MidtransService` dengan Server Key
     * pusat, sehingga biaya tambahan klinik masuk ke merchant pusat. Sekarang
     * transaksi mengikuti jalur yang sama dengan booking/Pet Shop:
     * resolver menentukan akun, gateway membuat transaksi, dan baris Payment
     * menyimpan route tersebut untuk webhook & rekonsiliasi.
     */
    public function createMedicalRecordPayment(MedicalRecord $record): Payment
    {
        $record->loadMissing(['pet', 'booking.user', 'booking.clinic']);

        if (in_array($record->extra_payment_status, ['paid', 'not_required'], true)) {
            throw new RuntimeException(__('payments.medical_record_not_payable'));
        }

        $amount = (int) round(max(
            0,
            (float) $record->extra_payment_amount - (float) $record->extra_payment_paid_amount
        ));

        if ($amount <= 0) {
            throw new RuntimeException(__('payments.medical_record_nothing_to_pay'));
        }

        $booking = $record->booking;

        if ($booking === null) {
            throw new RuntimeException(__('payments.medical_record_booking_missing'));
        }

        $reusable = Payment::where('payable_type', MedicalRecord::class)
            ->where('payable_id', $record->id)
            ->where('gross_amount', $amount)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('redirect_url')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($reusable) {
            return $reusable;
        }

        $clinicId = $record->clinic_id ?? $booking->clinic_id;

        try {
            $account = $this->resolver->resolve($clinicId);
        } catch (PaymentRoutingException $e) {
            $this->resolver->logRouting(
                $clinicId,
                [],
                \App\Models\PaymentRoutingLog::OUTCOME_REJECTED,
                $e->reason,
                null,
                MedicalRecord::class,
                $record->id
            );

            throw $e;
        }

        $orderId = $this->medicalRecordOrderId($record);

        $payment = Payment::create([
            'payment_code' => Payment::generatePaymentCode(),
            'provider' => 'midtrans',
            'payment_type' => Payment::TYPE_MEDICAL_RECORD,
            'clinic_id' => $clinicId,
            'user_id' => $booking->user_id,
            'payable_type' => MedicalRecord::class,
            'payable_id' => $record->id,
            'provider_order_id' => $orderId,
            'payment_account_id' => $account->paymentAccountId,
            'payment_credential_version_id' => $account->credentialVersionId,
            'routing_source' => $account->routingSource,
            'merchant_id' => $account->merchantId,
            'environment' => $account->environment,
            'gross_amount' => $amount,
            'currency' => 'IDR',
            'status' => Payment::STATUS_UNPAID,
            'provider_status' => 'created',
            'expires_at' => now()->addMinutes(30),
            'split_settings' => $this->splitFor($account, $amount, $clinicId),
            'metadata' => [
                'medical_record_id' => $record->id,
                'booking_id' => $booking->id,
                'intent' => 'medical_record_extra',
                'gateway' => 'midtrans_' . $account->routingSource,
                'merchant_label' => $account->label,
            ],
        ]);

        $this->recordHistory($payment, null, Payment::STATUS_UNPAID, 'system', 'Payment biaya tambahan dibuat');

        $this->resolver->logRouting(
            $clinicId,
            $account->toLogContext(),
            \App\Models\PaymentRoutingLog::OUTCOME_RESOLVED,
            null,
            $payment,
            MedicalRecord::class,
            $record->id
        );

        $result = $this->gateway->createTransaction(
            $account,
            $this->medicalRecordSnapPayload($record, $payment)
        );

        if (!($result['success'] ?? false)) {
            $payment->update([
                'status' => Payment::STATUS_FAILED,
                'provider_status' => 'create_failed',
            ]);
            $this->recordHistory($payment, Payment::STATUS_UNPAID, Payment::STATUS_FAILED, 'system', $result['message'] ?? 'Gagal membuat transaksi');

            throw new PaymentGatewayException($result['message'] ?? __('payments.gateway_failed'));
        }

        $payment->update([
            'status' => Payment::STATUS_PENDING,
            'provider_status' => 'pending',
            'snap_token' => $result['data']['token'] ?? null,
            'redirect_url' => $result['data']['redirect_url'] ?? null,
            'provider_transaction_id' => $result['data']['transaction_id'] ?? null,
        ]);

        $this->recordHistory($payment, Payment::STATUS_UNPAID, Payment::STATUS_PENDING, 'system', 'Menunggu pembayaran');

        $record->forceFill([
            'extra_payment_status' => 'pending',
            'extra_payment_order_id' => $orderId,
        ])->save();

        return $payment->fresh();
    }

    /**
     * Catat pembayaran tunai di klinik (tanpa provider eksternal).
     *
     * Dipakai saat pesanan "bayar di klinik" diselesaikan tanpa pencatatan
     * manual sebelumnya. Bila pembayaran offline sudah tercatat, transaksi
     * ini TIDAK digandakan — pembayaran lama yang dikembalikan.
     */
    public function recordCashPayment(ProductOrder $order, ?User $actor = null): Payment
    {
        $existing = $order->payments()->where('status', Payment::STATUS_PAID)->latest('id')->first();

        if ($existing) {
            return $existing;
        }

        $total = (int) $order->total_amount;

        return $this->createClinicPayment(
            $order,
            $total,
            $total,
            'cash',
            null,
            $actor,
            null,
            'cash'
        );
    }

    /**
     * Catat pembayaran offline (tunai/EDC/transfer/QRIS di klinik) untuk Pet Shop.
     *
     * Nominal divalidasi di server: uang yang diterima boleh lebih besar dari
     * tagihan (kelebihan becomes kembalian), tapi tidak boleh kurang. Total
     * tagihan SELALU diambil dari order di database, bukan dari form.
     *
     * @return array{payment:Payment,outstanding_before:int,amount_received:int,change_amount:int}
     */
    public function recordOfflinePayment(
        ProductOrder $order,
        int $amountReceived,
        string $method,
        ?string $reference,
        User $actor,
        ?string $paidAt = null,
        ?string $notes = null
    ): array {
        $allowed = ['cash', 'debit_card', 'credit_card', 'bank_transfer', 'qris'];

        if (!in_array($method, $allowed, true)) {
            throw new RuntimeException('Metode pembayaran tidak dikenal.');
        }

        if ($amountReceived < 0) {
            throw new RuntimeException('Nominal uang diterima tidak valid.');
        }

        return DB::transaction(function () use ($order, $amountReceived, $method, $reference, $actor, $paidAt, $notes) {
            /** @var ProductOrder $locked */
            $locked = ProductOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinal()) {
                throw new RuntimeException('Pesanan sudah selesai/dibatalkan; pembayaran tidak dapat dicatat.');
            }

            if ($locked->payment_status === ProductOrder::PAYMENT_PAID) {
                throw new RuntimeException('Pesanan ini sudah lunas.');
            }

            if ($locked->payment_method === ProductOrder::METHOD_ONLINE) {
                $settled = $locked->payments()->where('status', Payment::STATUS_PAID)->exists();

                if ($settled) {
                    throw new RuntimeException('Pembayaran online sudah diterima; tidak perlu mencatat pembayaran manual.');
                }
            }

            $total = (int) $locked->total_amount;
            $outstanding = $total;

            if ($amountReceived < $outstanding) {
                throw new RuntimeException(sprintf(
                    'Uang diterima (%s) kurang dari sisa tagihan (%s). Transaksi tidak dapat diselesaikan.',
                    number_format($amountReceived, 0, ',', '.'),
                    number_format($outstanding, 0, ',', '.')
                ));
            }

            $change = $amountReceived - $outstanding;

            $payment = $this->createClinicPayment(
                $locked,
                $outstanding,
                $amountReceived,
                $method,
                $reference,
                $actor,
                $paidAt !== null ? \Illuminate\Support\Carbon::parse($paidAt) : null,
                'offline',
                $notes
            );

            $locked->forceFill(['payment_status' => ProductOrder::PAYMENT_PAID])->save();

            if ($locked->status === ProductOrder::STATUS_PENDING_PAYMENT) {
                $from = $locked->status;
                $locked->forceFill(['status' => ProductOrder::STATUS_AWAITING_CONFIRMATION])->save();
                $this->orders->log($locked, $from, ProductOrder::STATUS_AWAITING_CONFIRMATION, 'clinic_admin', $actor->id, 'Pembayaran di klinik dicatat');
            }

            return [
                'payment' => $payment,
                'outstanding_before' => $outstanding,
                'amount_received' => $amountReceived,
                'change_amount' => $change,
            ];
        });
    }

    /**
     * Satu-satunya tempat pembuatan baris `payments` untuk transaksi offline.
     *
     * `gross_amount` = nominal yang benar-benar menjadi pendapatan (total
     * tagihan). Nominal diterima & kembalian dicatat terpisah supaya laporan
     * keuangan tidak menghitung kembalian sebagai pendapatan.
     */
    private function createClinicPayment(
        ProductOrder $order,
        int $grossAmount,
        int $amountReceived,
        string $method,
        ?string $reference,
        ?User $actor,
        ?\Illuminate\Support\Carbon $paidAt,
        string $gateway,
        ?string $notes = null
    ): Payment {
        $payment = Payment::create([
            'payment_code' => Payment::generatePaymentCode(),
            'provider' => 'cash',
            'payment_type' => Payment::TYPE_PET_SHOP,
            'clinic_id' => $order->clinic_id,
            'user_id' => $order->user_id,
            'payable_type' => ProductOrder::class,
            'payable_id' => $order->id,
            'provider_order_id' => strtoupper($gateway) . '-' . $order->order_number,
            'environment' => (string) config('services.midtrans.environment', 'sandbox'),
            'gross_amount' => $grossAmount,
            'amount_received' => $amountReceived,
            'change_amount' => max(0, $amountReceived - $grossAmount),
            'currency' => 'IDR',
            'payment_method' => $method,
            'status' => Payment::STATUS_PAID,
            'provider_status' => 'paid_at_clinic',
            'paid_at' => $paidAt ?? now(),
            'metadata' => [
                'order_number' => $order->order_number,
                'gateway' => $gateway,
                'amount_received' => $amountReceived,
                'change_amount' => max(0, $amountReceived - $grossAmount),
                'payment_reference' => $reference,
                'notes' => $notes,
                'recorded_by' => $actor?->id,
                'recorded_by_name' => $actor?->name,
            ],
        ]);

        $this->recordHistory(
            $payment,
            null,
            Payment::STATUS_PAID,
            'clinic_admin',
            $gateway === 'offline' ? 'Pembayaran di klinik dicatat' : 'Pembayaran tunai di klinik',
            $actor?->id
        );

        return $payment;
    }

    /**
     * Terapkan status provider ke payment + domain terkait.
     *
     * @return array{changed:bool, status:string}
     */
    public function applyProviderNotification(Payment $payment, array $payload, string $source = 'webhook'): array
    {
        $providerStatus = strtolower(trim((string) ($payload['transaction_status'] ?? '')));
        $internalStatus = $this->mapProviderStatus($providerStatus, $payload);

        if ($internalStatus === null) {
            return ['changed' => false, 'status' => $payment->status];
        }

        return DB::transaction(function () use ($payment, $payload, $providerStatus, $internalStatus, $source) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            $isMoneyPositive = (float) ($payload['gross_amount'] ?? 0) > 0;

            if ($internalStatus === Payment::STATUS_PAID && !$isMoneyPositive) {
                Log::warning('Ignoring paid notification with non-positive amount', [
                    'payment_id' => $locked->id,
                    'order_id' => $locked->provider_order_id,
                ]);

                return ['changed' => false, 'status' => $locked->status];
            }

            if ($locked->status === $internalStatus) {
                $locked->forceFill([
                    'provider_status' => $providerStatus,
                    'provider_transaction_id' => $payload['transaction_id'] ?? $locked->provider_transaction_id,
                ])->save();

                return ['changed' => false, 'status' => $locked->status];
            }

            if (!$locked->canMoveTo($internalStatus)) {
                Log::info('Ignoring backwards payment status', [
                    'payment_id' => $locked->id,
                    'from' => $locked->status,
                    'to' => $internalStatus,
                    'provider' => $providerStatus,
                ]);

                return ['changed' => false, 'status' => $locked->status];
            }

            $from = $locked->status;
            $attributes = [
                'status' => $internalStatus,
                'provider_status' => $providerStatus,
                'provider_transaction_id' => $payload['transaction_id'] ?? $locked->provider_transaction_id,
                'payment_method' => $payload['payment_type'] ?? $locked->payment_method,
            ];

            if ($internalStatus === Payment::STATUS_PAID && $locked->paid_at === null) {
                $attributes['paid_at'] = now();
            }

            if (in_array($internalStatus, [
                Payment::STATUS_PARTIALLY_REFUNDED,
                Payment::STATUS_REFUNDED,
            ], true)) {
                $refundAmount = (int) round((float) ($payload['refund_amount'] ?? 0));
                $attributes['refunded_amount'] = $internalStatus === Payment::STATUS_REFUNDED
                    ? (int) $locked->gross_amount
                    : min((int) $locked->gross_amount, (int) $locked->refunded_amount + $refundAmount);
            }

            $locked->forceFill($attributes)->save();
            $this->recordHistory($locked, $from, $internalStatus, $source, 'Status provider: ' . $providerStatus);

            $this->applyToPayable($locked, $internalStatus, $payload);

            // Notifikasi hanya saat pembayaran BARU menjadi lunas. Transisi ini
            // terjadi sekali, jadi webhook, sinkronisasi aplikasi, dan
            // pembayaran Pet Shop tidak pernah menghasilkan notifikasi ganda.
            // Dikirim SETELAH commit: panggilan HTTP ke FCM tidak boleh
            // memperpanjang lock transaksi pembayaran.
            if ($internalStatus === Payment::STATUS_PAID) {
                $paidPayment = $locked->fresh();
                DB::afterCommit(fn () => $this->notifyPaymentReceived($paidPayment));
            }

            return ['changed' => true, 'status' => $internalStatus];
        });
    }

    /**
     * Minta pengembalian dana ke provider (Midtrans).
     *
     * Dipakai dua domain:
     *  - Pet Shop: dana kembali ke pembeli;
     *  - Booking konsultasi: dipakai saat admin memilih "Kembalikan via
     *    Midtrans" untuk pasien yang membayar online. Dana kembali ke metode
     *    pembayaran asal (VA/QRIS/e-wallet), sehingga klinik tidak perlu tahu
     *    nomor rekening pasien. Ledger booking tetap ditulis terpisah oleh
     *    RefundService setelah provider menerima permintaan.
     *
     * @return array{success:bool, message:?string, refund:?PaymentRefund}
     */
    public function requestRefund(Payment $payment, int $amount, string $reason, ?User $actor = null): array
    {
        if (!in_array($payment->payment_type, [Payment::TYPE_PET_SHOP, Payment::TYPE_CONSULTATION], true)) {
            return [
                'success' => false,
                'message' => 'Refund untuk pembayaran ini tidak didukung otomatis; catat secara manual.',
                'refund' => null,
            ];
        }

        $refund = DB::transaction(function () use ($payment, $amount, $reason, $actor) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (!$locked->isPaid()) {
                throw new RuntimeException('Pembayaran belum berhasil; tidak ada dana yang dapat dikembalikan.');
            }

            $remaining = (int) $locked->gross_amount - (int) $locked->refunded_amount;
            if ($amount <= 0 || $amount > $remaining) {
                throw new RuntimeException('Nominal refund melebihi sisa pembayaran.');
            }

            $refund = PaymentRefund::create([
                'payment_id' => $locked->id,
                'refund_code' => PaymentRefund::generateRefundCode(),
                'amount' => $amount,
                'reason' => $reason,
                'status' => PaymentRefund::STATUS_REQUESTED,
                'requested_by' => $actor?->id,
            ]);

            $locked->forceFill(['status' => Payment::STATUS_REFUND_PENDING])->save();
            $this->recordHistory($locked, Payment::STATUS_PAID, Payment::STATUS_REFUND_PENDING, 'clinic_admin', 'Refund diminta: ' . $reason);

            return $refund;
        });

        // Tunai/legacy tanpa route terkunci: refund dikonfirmasi manual.
        if ($payment->provider !== 'midtrans' || ($payment->partner_id === null && $payment->routing_source === null)) {
            $refund->forceFill([
                'note' => 'Refund manual: konfirmasi setelah dana dikembalikan ke pembeli.',
            ])->save();

            return ['success' => true, 'message' => null, 'refund' => $refund->fresh()];
        }

        if ($payment->partner_id !== null) {
            $result = $this->partnerGateway->refund($payment->fresh(), $amount, $reason);
        } else {
            $account = $this->resolver->resolveLocked($payment->fresh());
            $result = $account
                ? $this->gateway->refund($account, (string) $payment->provider_order_id, $amount, $reason)
                : ['success' => false, 'message' => 'Route pembayaran tidak ditemukan.'];
        }

        if ($result['success'] ?? false) {
            $refund->forceFill([
                'status' => PaymentRefund::STATUS_PENDING,
                'provider_refund_id' => $result['refund_id'] ?? null,
            ])->save();

            return ['success' => true, 'message' => null, 'refund' => $refund->fresh()];
        }

        $refund->forceFill([
            'status' => PaymentRefund::STATUS_FAILED,
            'note' => $result['message'] ?? 'Provider menolak refund.',
        ])->save();

        return [
            'success' => false,
            'message' => $result['message'] ?? 'Refund ditolak provider.',
            'refund' => $refund->fresh(),
        ];
    }

    /**
     * Konfirmasi hasil refund (dari admin atau webhook provider).
     * Status payment TIDAK pernah menjadi refunded tanpa langkah ini.
     */
    public function confirmRefund(PaymentRefund $refund, bool $succeeded, ?string $note = null, ?User $actor = null): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $succeeded, $note, $actor) {
            $locked = PaymentRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($locked->payment_id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentRefund::STATUS_SUCCEEDED) {
                return $locked;
            }

            if (!$succeeded) {
                $locked->forceFill([
                    'status' => PaymentRefund::STATUS_FAILED,
                    'note' => $note,
                    'processed_at' => now(),
                ])->save();

                if ($payment->status === Payment::STATUS_REFUND_PENDING) {
                    $payment->forceFill(['status' => Payment::STATUS_PAID])->save();
                    $this->recordHistory($payment, Payment::STATUS_REFUND_PENDING, Payment::STATUS_PAID, 'clinic_admin', 'Refund gagal: ' . ($note ?? '-'));
                }

                return $locked;
            }

            $newRefunded = min((int) $payment->gross_amount, (int) $payment->refunded_amount + (int) $locked->amount);
            $newStatus = $newRefunded >= (int) $payment->gross_amount
                ? Payment::STATUS_REFUNDED
                : Payment::STATUS_PARTIALLY_REFUNDED;

            $locked->forceFill([
                'status' => PaymentRefund::STATUS_SUCCEEDED,
                'note' => $note,
                'processed_at' => now(),
            ])->save();

            $payment->forceFill([
                'refunded_amount' => $newRefunded,
                'status' => $newStatus,
            ])->save();

            $this->recordHistory($payment, Payment::STATUS_REFUND_PENDING, $newStatus, 'clinic_admin', 'Refund dikonfirmasi');

            if ($payment->payable_type === ProductOrder::class) {
                $order = ProductOrder::whereKey($payment->payable_id)->lockForUpdate()->first();
                if ($order) {
                    $order->forceFill([
                        'payment_status' => $newStatus === Payment::STATUS_REFUNDED
                            ? ProductOrder::PAYMENT_REFUNDED
                            : ProductOrder::PAYMENT_PARTIALLY_REFUNDED,
                    ])->save();
                }
            }

            return $locked;
        });
    }

    /**
     * Catat notifikasi mentah (termasuk yang signature-nya tidak valid) untuk
     * audit. Payload TIDAK berisi secret; hanya body provider.
     */
    public function logNotification(array $payload, bool $signatureValid, ?Payment $payment, ?string $note = null): PaymentNotification
    {
        return PaymentNotification::create([
            'payment_id' => $payment?->id,
            'provider' => 'midtrans',
            'provider_order_id' => $payload['order_id'] ?? null,
            'signature_valid' => $signatureValid,
            'transaction_status' => $payload['transaction_status'] ?? null,
            'status_code' => (string) ($payload['status_code'] ?? ''),
            'gross_amount' => (string) ($payload['gross_amount'] ?? ''),
            'payload' => $payload,
            'processed' => false,
            'processing_note' => $note,
            'ip_address' => request()->ip(),
        ]);
    }

    public function recordHistory(Payment $payment, ?string $from, string $to, string $source, ?string $note = null, ?int $actorId = null): void
    {
        PaymentStatusHistory::create([
            'payment_id' => $payment->id,
            'from_status' => $from,
            'to_status' => $to,
            'provider_status' => $payment->provider_status,
            'source' => $source,
            'note' => $note,
            'actor_id' => $actorId,
        ]);
    }

    /**
     * Mapping status provider → status internal.
     */
    public function mapProviderStatus(string $providerStatus, array $payload): ?string
    {
        $fraud = strtolower(trim((string) ($payload['fraud_status'] ?? '')));

        return match ($providerStatus) {
            'settlement' => Payment::STATUS_PAID,
            'capture' => in_array($fraud, ['', 'accept'], true) ? Payment::STATUS_PAID : Payment::STATUS_FAILED,
            'pending', 'authorize' => Payment::STATUS_PENDING,
            'deny', 'failure' => Payment::STATUS_FAILED,
            'cancel' => Payment::STATUS_CANCELLED,
            'expire' => Payment::STATUS_EXPIRED,
            'refund' => Payment::STATUS_REFUNDED,
            'partial_refund' => Payment::STATUS_PARTIALLY_REFUNDED,
            'chargeback' => Payment::STATUS_CHARGEBACK,
            default => null,
        };
    }

    private function bookingAmountFor(Booking $booking, string $kind): int
    {
        $paid = (float) $booking->paid_amount;

        return match ($kind) {
            'dp' => $this->dpAmount($booking),
            'full' => $this->fullAmount($booking, $paid),
            'remaining' => $this->remainingAmount($booking, $paid),
            default => throw new RuntimeException(__('payments.invalid_payment_intent')),
        };
    }

    private function dpAmount(Booking $booking): int
    {
        if ($booking->payment_type !== 'dp' || (float) $booking->dp_amount <= 0) {
            throw new RuntimeException(__('payments.not_dp_booking'));
        }

        if ((float) $booking->paid_amount > 0) {
            throw new RuntimeException(__('payments.dp_already_recorded'));
        }

        return max(0, (int) round((float) $booking->dp_amount));
    }

    private function fullAmount(Booking $booking, float $paid): int
    {
        if ($paid > 0) {
            throw new RuntimeException(__('payments.partial_already_recorded'));
        }

        $amount = (int) round((float) $booking->total_amount - $paid);

        if ($amount <= 0) {
            throw new RuntimeException(__('payments.nothing_to_pay'));
        }

        return $amount;
    }

    private function remainingAmount(Booking $booking, float $paid): int
    {
        // Berlaku untuk booking DP maupun booking biasa yang sudah dibayar
        // sebagian: yang penting sudah ada uang masuk dan masih ada sisa.
        if ($paid <= 0) {
            throw new RuntimeException(__('payments.complete_first_payment'));
        }

        $amount = (int) round(max(0, (float) ($booking->remaining_amount ?? 0)));

        if ($amount <= 0) {
            throw new RuntimeException(__('payments.nothing_to_pay'));
        }

        return $amount;
    }

    private function findReusableBookingPayment(Booking $booking, int $amount, array $channels = []): ?Payment
    {
        $candidates = Payment::where('payable_type', Booking::class)
            ->where('payable_id', $booking->id)
            ->where('gross_amount', $amount)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('redirect_url')
            // Sisakan margin 2 menit: token yang hampir habis tidak boleh
            // dipakai lagi karena Snap akan langsung menampilkan "expired".
            ->where('expires_at', '>', now()->addMinutes(2))
            ->latest('id')
            ->limit(10)
            ->get();

        foreach ($candidates as $payment) {
            if ($this->paymentMatchesChannels($payment, $channels)) {
                return $payment;
            }
        }

        return null;
    }

    /** Normalisasi kode kanal agar urutan/duplikat tidak mengubah perbandingan. */
    private function normalizeSnapChannels(?array $channels): array
    {
        // Alias historis → kode resmi Snap. `qris` dan `mandiri_va` bukan
        // nilai `enabled_payments` yang terdokumentasi (QRIS generik memakai
        // `other_qris`, Mandiri memakai `echannel`). Memetakan di satu tempat
        // membuat token yang dibuat dari versi aplikasi lama tetap valid dan
        // perbandingan token-lama/kanal-baru tetap konsisten.
        $aliases = [
            'qris' => 'other_qris',
            'mandiri_va' => 'echannel',
            'mandiri' => 'echannel',
        ];

        $normalized = array_values(array_unique(array_filter(array_map(
            function ($code) use ($aliases) {
                if (!is_string($code)) {
                    return '';
                }

                $code = strtolower(trim($code));

                return $aliases[$code] ?? $code;
            },
            $channels ?? []
        ))));
        sort($normalized);
        return $normalized;
    }

    /**
     * Token hanya boleh dipakai ulang bila daftar kanalnya sama.
     * Payment lama tanpa metadata dianggap memakai daftar default.
     */
    private function paymentMatchesChannels(Payment $payment, array $channels): bool
    {
        $stored = $this->normalizeSnapChannels(
            is_array($payment->metadata['enabled_payments'] ?? null)
                ? $payment->metadata['enabled_payments']
                : []
        );
        return $stored === $channels;
    }

    private function bookingOrderId(Booking $booking, string $kind, ?string $requested): string
    {
        $millis = (int) (microtime(true) * 1000);

        if ($requested !== null && $requested !== '') {
            $pattern = $kind === 'remaining'
                ? '/^BOOKING-' . $booking->id . '-REMAINING-\\d+$/'
                : '/^BOOKING-' . $booking->id . '-\\d+$/';

            if (preg_match($pattern, $requested)) {
                return $requested;
            }
        }

        return $kind === 'remaining'
            ? 'BOOKING-' . $booking->id . '-REMAINING-' . $millis
            : 'BOOKING-' . $booking->id . '-' . $millis;
    }

    /**
     * Bagian payload Snap untuk pembagian dana.
     *
     * Kosong bila `split_settings` belum dihitung (default), sehingga payload
     * yang dikirim ke Midtrans identik dengan sebelumnya.
     */
    private function splitPayload(Payment $payment): array
    {
        $settings = $payment->split_settings;

        return empty($settings) ? [] : ['transaction_split_settings' => $settings];
    }

    private function bookingSnapPayload(
        Booking $booking,
        Payment $payment,
        string $kind,
        ?array $enabledPayments = null
    ): array {
        $petName = $booking->pet?->name ?: 'Pet';
        $label = match ($kind) {
            'dp' => 'DP Booking',
            'remaining' => 'Pelunasan Booking',
            default => 'Pembayaran Booking',
        };

        return [
            'transaction_details' => [
                'order_id' => $payment->provider_order_id,
                'gross_amount' => (int) $payment->gross_amount,
            ],
            'customer_details' => [
                'first_name' => $booking->user?->name ?? 'Pelanggan',
                'email' => $booking->user?->email,
            ],
            'item_details' => [[
                'id' => ($kind === 'remaining' ? 'REMAINING-' : 'BOOKING-') . $booking->id,
                'price' => (int) $payment->gross_amount,
                'quantity' => 1,
                'name' => $label . ' - ' . $petName,
            ]],
            'callbacks' => [
                'finish' => $this->snapFinishUrl(),
            ],
            // Pilihan metode dari aplikasi HARUS diteruskan ke Snap. Tanpa
            // ini Snap menampilkan semua kanal walaupun user sudah memilih
            // satu metode di aplikasi.
            'enabled_payments' => $this->resolveSnapPayments($enabledPayments),
            'credit_card' => ['secure' => true],
            // Samakan masa berlaku Snap dengan kolom `expires_at` lokal (30
            // menit). Tanpa ini Midtrans memakai default-nya sendiri sehingga
            // token masih dianggap valid oleh backend tetapi sudah kedaluwarsa
            // di halaman pembayaran.
            'expiry' => [
                'start_time' => now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => 30,
            ],
        ] + $this->splitPayload($payment);
    }

    private function medicalRecordOrderId(MedicalRecord $record): string
    {
        // Milidetik menjaga dua tap bersamaan tidak menabrak kolom unik
        // `extra_payment_order_id` / `payment_events.order_id`.
        return 'MEDREC-' . $record->id . '-' . (int) (microtime(true) * 1000);
    }

    private function medicalRecordSnapPayload(MedicalRecord $record, Payment $payment): array
    {
        $petName = $record->pet?->name ?: 'Pet';
        $booking = $record->booking;

        return [
            'transaction_details' => [
                'order_id' => $payment->provider_order_id,
                'gross_amount' => (int) $payment->gross_amount,
            ],
            'customer_details' => [
                'first_name' => $booking?->user?->name ?? 'Pelanggan',
                'email' => $booking?->user?->email,
            ],
            'item_details' => [[
                'id' => 'MEDREC-' . $record->id,
                'price' => (int) $payment->gross_amount,
                'quantity' => 1,
                'name' => 'Biaya Tambahan - ' . $petName,
            ]],
            'callbacks' => [
                'finish' => $this->snapFinishUrl(),
            ],
            'enabled_payments' => $this->enabledPayments(),
            'credit_card' => ['secure' => true],
        ];
    }

    private function petShopSnapPayload(ProductOrder $order, Payment $payment): array
    {
        return [
            'transaction_details' => [
                'order_id' => $payment->provider_order_id,
                'gross_amount' => (int) $payment->gross_amount,
            ],
            'customer_details' => [
                'first_name' => $order->customer_name ?: 'Pelanggan',
                'phone' => $order->customer_phone ?: null,
            ],
            'item_details' => [[
                'id' => 'SHOP-' . $order->id,
                'price' => (int) $payment->gross_amount,
                'quantity' => 1,
                'name' => 'Pesanan ' . $order->order_number,
            ]],
            'callbacks' => [
                'finish' => $this->snapFinishUrl(),
            ],
            'enabled_payments' => $this->enabledPayments(),
            'credit_card' => ['secure' => true],
        ] + $this->splitPayload($payment);
    }

    /**
     * Halaman finish mengikuti environment Midtrans. Sebelumnya selalu
     * sandbox, sehingga transaksi production bisa mengarah ke host yang salah.
     */
    private function snapFinishUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/payment/finish'
            : 'https://app.sandbox.midtrans.com/payment/finish';
    }

    private function enabledPayments(): array
    {
        // Hanya kode yang terdokumentasi Midtrans Snap. `mandiri_va` diganti
        // `echannel` (Mandiri Bill) dan `qris` diganti `other_qris` (QRIS
        // generik) supaya Snap tidak menolak daftar kanal.
        return [
            'credit_card',
            'gopay',
            'shopeepay',
            'bca_va',
            'bni_va',
            'bri_va',
            'echannel',
            'permata_va',
            'cimb_va',
            'other_qris',
            'dana',
            'ovo',
        ];
    }

    /**
     * Batasi kanal Snap ke metode yang dipilih user. Nilai di luar daftar
     * yang dikenal diabaikan; bila tidak ada yang valid, kembali ke daftar
     * lengkap supaya pembayaran tidak gagal karena satu kode salah.
     */
    private function resolveSnapPayments(?array $requested): array
    {
        // `array_unique` penting: daftar default sudah memuat `other_qris` dan
        // `echannel`. Tanpa dedupe, `array_intersect` mengembalikan kanal yang
        // sama dua kali dan Snap menolak payload `enabled_payments` ganda.
        $allowed = array_values(array_unique(array_merge(
            $this->enabledPayments(),
            ['echannel', 'other_qris']
        )));
        $requested = $this->normalizeSnapChannels($requested);

        $filtered = array_values(array_intersect($allowed, $requested));

        return $filtered !== [] ? $filtered : $this->enabledPayments();
    }

    private function applyToPayable(Payment $payment, string $internalStatus, array $payload): void
    {
        if ($payment->payable_type === ProductOrder::class) {
            $order = ProductOrder::whereKey($payment->payable_id)->lockForUpdate()->first();

            if (!$order) {
                Log::warning('Payment has no matching product order', ['payment_id' => $payment->id]);
                return;
            }

            if ($internalStatus === Payment::STATUS_PAID) {
                // Pesanan yang sudah ditutup (expired/cancelled/rejected) tetapi
                // dananya tetap masuk berarti uang ada di merchant sementara barang
                // tidak akan dikirim: kewajiban refund, bukan pendapatan. Dulu
                // percabangan ini menulis `payment_status = paid` tanpa melihat
                // status pesanan, sehingga stok sudah dilepas, pesanan `expired`,
                // dan tidak ada satu baris pun yang menyatakan dana harus kembali.
                $closedBeforePayment = $order->isFinal() && $order->status !== ProductOrder::STATUS_COMPLETED;

                if ($closedBeforePayment) {
                    $order->forceFill(['payment_status' => ProductOrder::PAYMENT_REFUND_PENDING])->save();

                    $this->orders->log(
                        $order,
                        $order->status,
                        $order->status,
                        'webhook',
                        null,
                        'Pembayaran diterima setelah pesanan ditutup (' . $order->status . '); dana perlu dikembalikan'
                    );

                    Log::warning('Pembayaran Pet Shop diterima untuk pesanan yang sudah ditutup', [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'order_status' => $order->status,
                        'payment_id' => $payment->id,
                        'gross_amount' => $payment->gross_amount,
                    ]);

                    return;
                }

                $order->forceFill(['payment_status' => ProductOrder::PAYMENT_PAID])->save();

                if ($order->status === ProductOrder::STATUS_PENDING_PAYMENT) {
                    $from = $order->status;
                    $order->forceFill(['status' => ProductOrder::STATUS_AWAITING_CONFIRMATION])->save();
                    $this->orders->log($order, $from, ProductOrder::STATUS_AWAITING_CONFIRMATION, 'webhook', null, 'Pembayaran diterima');
                }

                return;
            }

            if (in_array($internalStatus, [
                Payment::STATUS_FAILED,
                Payment::STATUS_EXPIRED,
                Payment::STATUS_CANCELLED,
            ], true)) {
                if ($order->payment_status !== ProductOrder::PAYMENT_PAID) {
                    $mapped = match ($internalStatus) {
                        Payment::STATUS_FAILED => ProductOrder::PAYMENT_FAILED,
                        Payment::STATUS_EXPIRED => ProductOrder::PAYMENT_EXPIRED,
                        default => ProductOrder::PAYMENT_CANCELLED,
                    };
                    $order->forceFill(['payment_status' => $mapped])->save();

                    if ($order->status === ProductOrder::STATUS_PENDING_PAYMENT) {
                        $this->stock->release($order, 'release', 'Pembayaran gagal/kedaluwarsa');
                        $from = $order->status;
                        $order->forceFill([
                            'status' => ProductOrder::STATUS_EXPIRED,
                            'cancelled_at' => now(),
                            'cancellation_reason' => 'Pembayaran tidak diselesaikan',
                        ])->save();
                        $this->orders->log($order, $from, ProductOrder::STATUS_EXPIRED, 'webhook', null, 'Pembayaran gagal/kedaluwarsa');
                    }
                }

                return;
            }

            if ($internalStatus === Payment::STATUS_REFUND_PENDING) {
                $order->forceFill(['payment_status' => ProductOrder::PAYMENT_REFUND_PENDING])->save();
                return;
            }

            if ($internalStatus === Payment::STATUS_PARTIALLY_REFUNDED) {
                $order->forceFill(['payment_status' => ProductOrder::PAYMENT_PARTIALLY_REFUNDED])->save();
                return;
            }

            if ($internalStatus === Payment::STATUS_REFUNDED) {
                $order->forceFill(['payment_status' => ProductOrder::PAYMENT_REFUNDED])->save();
                return;
            }

            if ($internalStatus === Payment::STATUS_CHARGEBACK) {
                $order->forceFill(['payment_status' => ProductOrder::PAYMENT_CHARGEBACK])->save();
            }

            return;
        }

        if ($payment->payable_type === MedicalRecord::class) {
            $record = MedicalRecord::whereKey($payment->payable_id)->lockForUpdate()->first();

            if (!$record) {
                Log::warning('Payment has no matching medical record', ['payment_id' => $payment->id]);
                return;
            }

            // Aturan dana tambahan tetap sama (event unik per order id,
            // status tidak mundur). Payment row sekarang menjadi sumber
            // status yang sama dengan domain lain.
            $this->bookingPaymentStatus->applyMedicalRecordTransactionStatus(
                $record,
                (string) $payment->provider_order_id,
                (string) ($payload['transaction_status'] ?? $payment->provider_status ?? ''),
                $payment->payment_method,
                $payload['gross_amount'] ?? $payment->gross_amount,
                $payload
            );

            return;
        }

        if ($payment->payable_type === Booking::class) {
            $booking = Booking::whereKey($payment->payable_id)->lockForUpdate()->first();

            if (!$booking) {
                Log::warning('Payment has no matching booking', ['payment_id' => $payment->id]);
                return;
            }

            // Booking tetap memakai aturan lama (DP/remaining, tidak mundur).
            $this->bookingPaymentStatus->applyTransactionStatus(
                $booking,
                $payment->provider_order_id,
                (string) ($payload['transaction_status'] ?? $payment->provider_status ?? ''),
                $payment->payment_method,
                $payload['gross_amount'] ?? $payment->gross_amount,
                $payload
            );
        }
    }

    /**
     * Kabari pemilik bahwa dana pembayaran sudah diterima.
     *
     * Kegagalan FCM tidak boleh menggagalkan transaksi yang sudah sah —
     * status pembayaran adalah sumber kebenaran, notifikasi hanya pelengkap.
     */
    private function notifyPaymentReceived(Payment $payment): void
    {
        try {
            $fcm = app(\App\Services\FCMService::class);
            $amount = 'Rp' . number_format((int) $payment->gross_amount, 0, ',', '.');

            if ($payment->payable_type === Booking::class) {
                $booking = Booking::find($payment->payable_id);

                if ($booking === null || $booking->user_id === null) {
                    return;
                }

                $remaining = max(0, (float) ($booking->remaining_amount ?? 0));
                $body = $remaining > 0.01
                    ? "Pembayaran {$amount} untuk booking #{$booking->id} sudah diterima. Sisa tagihan Rp" . number_format($remaining, 0, ',', '.') . '.'
                    : "Pembayaran {$amount} untuk booking #{$booking->id} sudah diterima. Tagihan lunas.";

                $fcm->sendToUser((int) $booking->user_id, 'Pembayaran diterima', $body, [
                    'type' => 'payment',
                    'category' => 'payment',
                    'payment_id' => $payment->id,
                    'booking_id' => (int) $booking->id,
                    'clinic_id' => $booking->clinic_id,
                ]);

                return;
            }

            if ($payment->payable_type === ProductOrder::class) {
                $order = ProductOrder::find($payment->payable_id);

                if ($order === null || $order->user_id === null) {
                    return;
                }

                $fcm->sendToUser((int) $order->user_id, 'Pembayaran pesanan diterima', "Pembayaran {$amount} untuk pesanan {$order->order_number} sudah kami terima.", [
                    'type' => 'payment',
                    'category' => 'payment',
                    'payment_id' => $payment->id,
                    'pet_shop_order_id' => (int) $order->id,
                    'clinic_id' => $order->clinic_id,
                ]);

                return;
            }

            if ($payment->payable_type === MedicalRecord::class) {
                $record = MedicalRecord::find($payment->payable_id);
                $booking = $record?->booking;

                if ($record === null || $booking === null || $booking->user_id === null) {
                    return;
                }

                $fcm->sendToUser((int) $booking->user_id, 'Biaya tambahan dibayar', "Pembayaran {$amount} untuk biaya tambahan pemeriksaan sudah kami terima.", [
                    'type' => 'payment',
                    'category' => 'payment',
                    'payment_id' => $payment->id,
                    'medical_record_id' => (int) $record->id,
                    'booking_id' => (int) $booking->id,
                    'clinic_id' => $booking->clinic_id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Notifikasi pembayaran gagal dikirim', [
                'payment_id' => $payment->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function makeProviderOrderId(ProductOrder $order): string
    {
        // Unik per percobaan (milidetik), tetap dapat ditelusuri ke order.
        return 'SHOP-' . $order->id . '-' . (int) (microtime(true) * 1000);
    }
}

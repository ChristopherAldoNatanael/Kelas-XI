@extends('layouts.admin')

@section('title', $order->order_number . ' — ' . __('petshop.order_detail'))
@section('header', __('petshop.order_detail'))

@php
    $payment = $order->payments->sortByDesc('id')->first();
    $nextStatuses = \App\Models\ProductOrder::TRANSITIONS[$order->status] ?? [];
    $actionLabels = [
        'accepted' => 'accept_order',
        'preparing' => 'start_preparing',
        'ready_for_pickup' => 'mark_ready',
        'completed' => 'complete_order',
        'rejected' => 'reject_order',
    ];
    // Pesanan yang sudah punya kode pengambilan sebaiknya diselesaikan dari
    // halaman Pengambilan (kode diverifikasi). Tombol di sini tetap tersedia
    // untuk kasus kode hilang/rusak, tetapi diberi penanda jelas.
    $pickupUrl = route('admin.pet-shop.pickups.index', ['search' => $order->order_number]);
    $canCompleteHere = in_array('completed', $nextStatuses, true);
    $hasActivePass = $order->pickupPass !== null;
@endphp

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        :title="$order->order_number"
        :eyebrow="__('petshop.order_detail')"
        icon="receipt_long"
        :description="$order->pickup_clinic_name">
        <x-slot:actions>
            <a href="{{ route('admin.pet-shop.orders.index') }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                {{ __('petshop.back') }}
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-admin.panel :title="__('petshop.order_items')" class="lg:col-span-2" flush>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="admin-table-head">
                        <tr>
                            <th scope="col" class="px-5 py-3">{{ __('petshop.product_name') }}</th>
                            <th scope="col" class="px-5 py-3">{{ __('petshop.sku') }}</th>
                            <th scope="col" class="px-5 py-3 text-right">{{ __('petshop.price') }}</th>
                            <th scope="col" class="px-5 py-3 text-center">Qty</th>
                            <th scope="col" class="px-5 py-3 text-right">{{ __('petshop.subtotal') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                        @foreach($order->items as $item)
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $item->product_name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $item->variant_name }}</p>
                                </td>
                                <td class="px-5 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">{{ $item->sku }}</td>
                                <td class="px-5 py-3 text-right text-sm tabular-nums text-slate-700 dark:text-slate-300">
                                    {{ format_rupiah($item->discount_price ?? $item->unit_price) }}
                                </td>
                                <td class="px-5 py-3 text-center text-sm tabular-nums text-slate-700 dark:text-slate-300">{{ $item->quantity }}</td>
                                <td class="px-5 py-3 text-right text-sm font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                                    {{ format_rupiah($item->subtotal) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-slate-100 dark:border-slate-800">
                        <tr>
                            <td colspan="4" class="px-5 py-2 text-right text-xs text-slate-500 dark:text-slate-400">{{ __('petshop.subtotal') }}</td>
                            <td class="px-5 py-2 text-right text-sm tabular-nums text-slate-700 dark:text-slate-300">{{ format_rupiah($order->subtotal) }}</td>
                        </tr>
                        @if($order->discount_total > 0)
                            <tr>
                                <td colspan="4" class="px-5 py-2 text-right text-xs text-slate-500 dark:text-slate-400">{{ __('petshop.discount') }}</td>
                                <td class="px-5 py-2 text-right text-sm tabular-nums text-emerald-600 dark:text-emerald-400">− {{ format_rupiah($order->discount_total) }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td colspan="4" class="px-5 py-3 text-right text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('petshop.total') }}</td>
                            <td class="px-5 py-3 text-right text-base font-bold tabular-nums text-slate-900 dark:text-white">{{ format_rupiah($order->total_amount) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-admin.panel>

        <div class="space-y-4">
            <x-admin.panel :title="__('common.status')">
                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.order_status') }}</span>
                        <x-petshop.status-badge :status="$order->status" />
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_status_label') }}</span>
                        <x-petshop.status-badge :status="$order->payment_status" type="payment" />
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_method_label') }}</span>
                        <span class="font-medium text-slate-700 dark:text-slate-300">{{ __('petshop.payment_method.' . $order->payment_method) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.created_at') }}</span>
                        <span class="text-slate-700 dark:text-slate-300">{{ $order->created_at?->format('d/m/Y H:i') }}</span>
                    </div>
                    @if($order->reservation_expires_at)
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.expires_at') }}</span>
                            <span class="text-slate-700 dark:text-slate-300">{{ format_tanggal($order->reservation_expires_at, 'datetime') }}</span>
                        </div>
                    @endif
                </div>

                @if(!empty($nextStatuses))
                    <div class="mt-4 space-y-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                        @foreach($nextStatuses as $nextStatus)
                            @continue(!isset($actionLabels[$nextStatus]))
                            @if($nextStatus === 'rejected')
                                <details>
                                    <summary class="admin-btn-danger w-full cursor-pointer list-none text-center">
                                        {{ __('petshop.reject_order') }}
                                    </summary>
                                    <form method="POST" action="{{ route('admin.pet-shop.orders.transition', $order) }}" class="mt-2 space-y-2">
                                        @csrf
                                        <input type="hidden" name="status" value="rejected">
                                        <input name="reason" required maxlength="200" class="admin-input" placeholder="{{ __('petshop.reject_reason') }}">
                                        <button type="submit" class="admin-btn-danger w-full">{{ __('petshop.reject_order') }}</button>
                                    </form>
                                </details>
                            @elseif($nextStatus === 'completed')
                                @if($hasActivePass)
                                    <a href="{{ $pickupUrl }}" class="admin-btn-primary w-full justify-center">
                                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">qr_code_scanner</span>
                                        {{ __('petshop.complete_with_code') }}
                                    </a>
                                    <p class="text-[11px] leading-5 text-slate-500 dark:text-slate-400">
                                        {{ __('petshop.complete_with_code_hint') }}
                                    </p>
                                    <details>
                                        <summary class="cursor-pointer list-none text-center text-[11px] font-semibold text-slate-500 underline decoration-dotted underline-offset-2 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200">
                                            {{ __('petshop.complete_without_code') }}
                                        </summary>
                                        <form method="POST" action="{{ route('admin.pet-shop.orders.transition', $order) }}" class="mt-2"
                                              data-confirm="{{ __('petshop.complete_without_code_confirm') }}">
                                            @csrf
                                            <input type="hidden" name="status" value="completed">
                                            <button type="submit" class="admin-btn-secondary w-full">
                                                {{ __('petshop.complete_without_code') }}
                                            </button>
                                        </form>
                                    </details>
                                @else
                                    <form method="POST" action="{{ route('admin.pet-shop.orders.transition', $order) }}">
                                        @csrf
                                        <input type="hidden" name="status" value="completed">
                                        <button type="submit" class="admin-btn-primary w-full">
                                            {{ __('petshop.' . $actionLabels[$nextStatus]) }}
                                        </button>
                                    </form>
                                @endif
                            @else
                                <form method="POST" action="{{ route('admin.pet-shop.orders.transition', $order) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $nextStatus }}">
                                    <button type="submit" class="admin-btn-secondary w-full">
                                        {{ __('petshop.' . $actionLabels[$nextStatus]) }}
                                    </button>
                                </form>
                            @endif
                        @endforeach
                    </div>
                @endif
            </x-admin.panel>

            <x-admin.panel :title="__('petshop.pickup_info')">
                <div class="space-y-1 text-sm">
                    <p class="font-semibold text-slate-800 dark:text-slate-200">{{ $order->pickup_clinic_name }}</p>
                    <p class="text-slate-500 dark:text-slate-400">{{ $order->pickup_clinic_address }}</p>
                    @if($order->pickup_clinic_phone)
                        <p class="text-slate-500 dark:text-slate-400">{{ $order->pickup_clinic_phone }}</p>
                    @endif
                    <p class="pt-3 text-xs text-slate-500">{{ __('petshop.customer') }}: {{ $order->customer_name }}</p>
                    @if($order->customer_phone)
                        <p class="text-xs text-slate-500">{{ $order->customer_phone }}</p>
                    @endif
                    @if($order->notes)
                        <p class="pt-2 text-xs italic text-slate-500 dark:text-slate-400">“{{ $order->notes }}”</p>
                    @endif
                </div>

                {{-- Pickup pass: hanya tampil setelah pesanan siap diambil. --}}
                @if($order->pickupPass && $order->pickupPass->isUsable())
                    <div class="mt-4 rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('petshop.pickup_pass') }}</p>
                        <p class="mt-1 font-mono text-base font-bold tracking-widest text-slate-900 dark:text-white">
                            {{ substr($order->pickupPass->manual_code, 0, 4) }}-{{ substr($order->pickupPass->manual_code, 4) }}
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ __('petshop.pickup_pass_expires', ['date' => $order->pickupPass->expires_at?->format('d/m/Y H:i') ?? '-']) }}
                        </p>
                        <a href="{{ route('admin.pet-shop.pickups.index', ['code' => substr($order->pickupPass->manual_code, 0, 4) . '-' . substr($order->pickupPass->manual_code, 4)]) }}"
                           class="admin-btn-secondary mt-3 w-full justify-center">{{ __('petshop.pickup_open_verification') }}</a>
                    </div>
                @endif

                {{-- Catat pembayaran offline. Form & pratinjau kembalian dipakai
                     bersama dengan halaman verifikasi pengambilan. --}}
                @if(! $order->isPaid() && ! $order->isFinal())
                    <div class="mt-4 border-t border-slate-100 pt-4 dark:border-slate-800">
                        <p class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('petshop.pickup_record_payment_title') }}</p>
                        @include('admin.pet-shop.partials.offline-payment-form', ['order' => $order])
                    </div>
                @endif

                @if($order->hasSettledPayment())
                    <a href="{{ route('admin.pet-shop.orders.receipt', $order) }}"
                       class="admin-btn-ghost mt-3 w-full justify-center">
                        <span class="material-symbols-outlined text-[17px]" aria-hidden="true">picture_as_pdf</span>
                        {{ __('petshop.download_receipt') }}
                    </a>
                @endif
            </x-admin.panel>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-admin.panel :title="__('petshop.payment_history')">
            @if($payment)
                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_status_label') }}</span>
                        <x-petshop.status-badge :status="$payment->status" type="payment" />
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_channel') }}</span>
                        <x-admin.badge
                            :label="$payment->isOffline() ? __('petshop.channel_offline_label') : __('petshop.channel_online_label')"
                            :tone="$payment->isOffline() ? 'primary' : 'amber'" />
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_code') }}</span>
                        <span class="font-mono text-xs text-slate-600 dark:text-slate-300">{{ $payment->payment_code ?? '—' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.total') }}</span>
                        <span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">{{ format_rupiah($payment->gross_amount) }}</span>
                    </div>

                    {{-- Uang diterima & kembalian hanya ada pada transaksi offline;
                         transaksi online tidak pernah menampilkan kembalian. --}}
                    @if($payment->isOffline())
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.pickup_amount_received') }}</span>
                            <span class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                                {{ $payment->amount_received !== null ? format_rupiah((int) $payment->amount_received) : '—' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.pickup_change') }}</span>
                            <span class="font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">
                                {{ $payment->change_amount !== null ? format_rupiah((int) $payment->change_amount) : '—' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.pickup_recorded_by') }}</span>
                            <span class="text-slate-700 dark:text-slate-300">{{ $payment->metadata['recorded_by_name'] ?? '—' }}</span>
                        </div>
                    @endif

                    @if(! empty($payment->metadata['payment_reference']) || $payment->provider_transaction_id)
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_reference') }}</span>
                            <span class="max-w-[60%] truncate text-right font-mono text-xs text-slate-600 dark:text-slate-300">
                                {{ $payment->metadata['payment_reference'] ?? $payment->provider_transaction_id }}
                            </span>
                        </div>
                    @endif

                    @if(! empty($payment->metadata['notes']))
                        <p class="text-xs italic text-slate-500 dark:text-slate-400">“{{ $payment->metadata['notes'] }}”</p>
                    @endif
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.payment_method_label') }}</span>
                        <span class="text-slate-700 dark:text-slate-300">{{ $payment->payment_method ? __('petshop.payment_method.' . $payment->payment_method) : '—' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">Provider</span>
                        <span class="font-mono text-xs text-slate-600 dark:text-slate-300">{{ $payment->provider }} · {{ $payment->environment }}</span>
                    </div>
                    @if($payment->merchant_id)
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.merchant_id') }}</span>
                            <span class="font-mono text-xs text-slate-600 dark:text-slate-300">{{ $payment->merchant_id }}</span>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-500 dark:text-slate-400">{{ __('petshop.date') }}</span>
                        <span class="text-xs text-slate-600 dark:text-slate-300">{{ $payment->paid_at?->format('d/m/Y H:i') ?? $payment->created_at?->format('d/m/Y H:i') }}</span>
                    </div>

                    @if($payment->refunds->isNotEmpty())
                        <div class="mt-3 space-y-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('petshop.refunds') }}</p>
                            @foreach($payment->refunds as $refund)
                                <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $refund->refund_code }}</span>
                                        <x-admin.badge :label="$refund->status" :tone="$refund->status === 'succeeded' ? 'primary' : ($refund->status === 'failed' ? 'rose' : 'amber')" />
                                    </div>
                                    <p class="mt-1 text-sm font-semibold tabular-nums text-slate-800 dark:text-slate-200">{{ format_rupiah($refund->amount) }}</p>
                                    @if($refund->note)
                                        <p class="mt-1 text-[11px] text-slate-500">{{ $refund->note }}</p>
                                    @endif

                                    @if($refund->proof_path)
                                        <a href="{{ $refund->proofUrl() }}" target="_blank" rel="noopener"
                                           class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-900/30 dark:text-emerald-300">
                                            Lihat bukti transfer
                                        </a>
                                    @endif

                                    @if(in_array($refund->status, ['requested','pending'], true))
                                        <form method="POST" action="{{ route('admin.pet-shop.refunds.confirm', $refund) }}"
                                              enctype="multipart/form-data" class="mt-2 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                                            @csrf
                                            <input name="note" class="admin-input flex-1 !py-1.5 !text-xs" placeholder="{{ __('petshop.refund_note') }}">
                                            <select name="result" class="admin-input !py-1.5 !text-xs sm:w-40">
                                                <option value="succeeded">{{ __('petshop.refund_succeeded') }}</option>
                                                <option value="failed">{{ __('petshop.refund_failed') }}</option>
                                            </select>
                                            <input type="file" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf"
                                                   class="block w-full text-[11px] text-slate-500 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-2 file:py-1.5 file:text-[11px] file:font-semibold file:text-slate-700 dark:file:bg-slate-800 dark:file:text-slate-200 sm:w-auto">
                                            <button type="submit" class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">{{ __('petshop.confirm_refund') }}</button>
                                        </form>
                                        <p class="mt-1 text-[10px] text-slate-500">Unggah bukti transfer (JPG/PNG/PDF, maks. 5 MB) agar pembeli dapat melihatnya di aplikasi.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                <x-admin.empty-state icon="payments" :title="__('petshop.no_payment')" />
            @endif
        </x-admin.panel>

        <x-admin.panel :title="__('petshop.timeline')">
            @forelse($order->statusHistories as $history)
                <div class="relative flex gap-3 border-b border-slate-100 py-3 last:border-0 dark:border-slate-800">
                    <span class="mt-1 flex h-2 w-2 flex-shrink-0 rounded-full bg-emerald-500"></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-slate-800 dark:text-slate-200">
                            {{ __('petshop.status.' . $history->to_status) }}
                        </p>
                        <p class="text-[11px] text-slate-500">
                            {{ $history->created_at?->format('d/m/Y H:i') }}
                            · {{ $history->source }}
                            @if($history->note)
                                · {{ $history->note }}
                            @endif
                        </p>
                    </div>
                </div>
            @empty
                <x-admin.empty-state icon="history" :title="__('petshop.timeline_empty')" />
            @endforelse
        </x-admin.panel>
    </div>
</div>
@endsection


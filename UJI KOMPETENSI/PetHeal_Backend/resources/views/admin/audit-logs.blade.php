@extends('layouts.admin')

@section('title', __('admin.audit_title') . ' — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', __('menu.audit_logs'))

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        :title="__('admin.audit_title')"
        :eyebrow="__('admin.eyebrow_security')"
        icon="history"
        :description="__('admin.audit_desc')" />

    <x-admin.panel :title="__('admin.audit_title')" :subtitle="__('admin.audit_desc')" flush>
        <x-slot:actions>
            <a href="{{ route('admin.audit-logs.export', request()->query()) }}" class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">
                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">download</span>
                Ekspor CSV
            </a>
            <x-admin.badge :label="__('admin.total') . ' · ' . $logs->total()" tone="slate" />
        </x-slot:actions>

        {{-- Filter membuat audit log bisa dipakai menyelidiki insiden.
             Sebelumnya hanya 50 baris terbaru tanpa filter (audit R-1). --}}
        <form method="GET" action="{{ route('admin.audit-logs') }}" class="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                <div>
                    <label for="audit-from" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Dari tanggal</label>
                    <input id="audit-from" type="date" name="from" value="{{ request('from') }}" class="admin-input">
                </div>
                <div>
                    <label for="audit-to" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Sampai tanggal</label>
                    <input id="audit-to" type="date" name="to" value="{{ request('to') }}" class="admin-input">
                </div>
                <div>
                    <label for="audit-action" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Aksi</label>
                    <select id="audit-action" name="action" class="admin-input">
                        <option value="">Semua aksi</option>
                        @foreach($actions as $action)
                            <option value="{{ base64_encode($action) }}" @selected(request('action') === base64_encode($action))>{{ \App\Support\AdminStatus::auditActionLabel($action) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="audit-user" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Pengguna</label>
                    <select id="audit-user" name="user_id" class="admin-input">
                        <option value="">Semua pengguna</option>
                        @foreach($users as $staffUser)
                            <option value="{{ $staffUser->id }}" @selected((string) request('user_id') === (string) $staffUser->id)>{{ $staffUser->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="audit-q" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Cari teks</label>
                    <input id="audit-q" type="search" name="q" value="{{ request('q') }}" class="admin-input" placeholder="mis. booking #123">
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button type="submit" class="admin-btn-primary !px-3 !py-1.5 !text-[11px]">
                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">filter_alt</span>
                    Terapkan filter
                </button>
                @if(request()->hasAny(['from', 'to', 'action', 'user_id', 'q']))
                    <a href="{{ route('admin.audit-logs') }}" class="admin-btn-ghost !px-3 !py-1.5 !text-[11px]">Reset</a>
                @endif
                <p class="text-[11px] text-slate-500">Ekspor mengikuti filter yang sedang aktif (maksimal 5.000 baris).</p>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left">
                <thead class="admin-table-head">
                    <tr>
                        <th scope="col" class="px-5 py-3">{{ __('admin.audit_col_time') }}</th>
                        <th scope="col" class="px-5 py-3">{{ __('crud.user_col') }}</th>
                        <th scope="col" class="px-5 py-3">{{ __('admin.audit_col_action') }}</th>
                        <th scope="col" class="px-5 py-3">{{ __('crud.description_col') }}</th>
                        <th scope="col" class="px-5 py-3">{{ __('admin.audit_col_ip') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                    @forelse($logs as $log)
                        <tr class="admin-table-row">
                            <td class="whitespace-nowrap px-5 py-3 text-sm tabular-nums text-slate-500">
                                {{ optional($log->created_at)->locale(app()->getLocale())->translatedFormat('d M Y H:i:s') }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-sm font-medium text-slate-800 dark:text-slate-200">
                                {{ $log->user->name ?? __('common.none') }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <x-admin.badge :label="\App\Support\AdminStatus::auditActionLabel($log->action)" tone="blue" />
                            </td>
                            <td class="max-w-md px-5 py-3 text-sm text-slate-500">{{ $log->description }}</td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono text-xs text-slate-500">{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state
                                    :title="__('admin.no_audit_title')"
                                    :description="__('admin.no_audit_desc')"
                                    icon="history"
                                    tone="slate" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            {{ $logs->links() }}
        </x-slot:footer>
    </x-admin.panel>
</div>
@endsection

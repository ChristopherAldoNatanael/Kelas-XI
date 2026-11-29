@php
    $me = auth()->user();
    $initial = \Illuminate\Support\Str::substr($me->name ?? 'A', 0, 1);
    $roleLabel = match ($me->role ?? '') {
        'super_admin' => __('admin.role_label_super_admin'),
        'clinic_admin' => __('admin.role_label_clinic_admin'),
        'admin' => __('admin.role_label_admin'),
        default => ucfirst((string) ($me->role ?? __('admin.role_label_admin'))),
    };
    $pending = $emailChange ?? null;
@endphp

<div class="space-y-5">
    <x-admin.panel :title="__('admin.account_info_title')" :subtitle="__('admin.account_info_desc')">
        <div class="mb-6 flex items-center gap-4 rounded-xl border border-slate-200/70 bg-slate-50/60 p-4 dark:border-slate-800 dark:bg-slate-800/40">
            <div class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-primary text-lg font-semibold text-white" aria-hidden="true">
                {{ $initial }}
            </div>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $me->name }}</p>
                <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $me->email }}</p>
            </div>
            <span class="ml-auto flex-shrink-0 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                {{ $roleLabel }}
            </span>
        </div>

        <form method="POST" action="{{ route('admin.settings.profile') }}" class="space-y-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="settings-name" class="admin-label">{{ __('auth.full_name') }}</label>
                    <input id="settings-name" type="text" name="name" value="{{ old('name', $me->name) }}" required autocomplete="name"
                           class="admin-input @error('name') admin-input-error @enderror">
                    @error('name') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="settings-phone" class="admin-label">{{ __('admin.profile_phone') }}</label>
                    <input id="settings-phone" type="text" name="phone" value="{{ old('phone', $me->phone) }}" autocomplete="tel"
                           inputmode="tel" placeholder="0812xxxxxxx"
                           class="admin-input @error('phone') admin-input-error @enderror">
                    @error('phone') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
                <button type="submit" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">save</span>
                    {{ __('admin.save_changes') }}
                </button>
                <a href="{{ route('admin.settings', ['tab' => 'keamanan']) }}" class="text-sm font-medium text-slate-500 transition hover:text-primary dark:text-slate-400">
                    {{ __('admin.change_password_link') }}
                </a>
            </div>
        </form>
    </x-admin.panel>

    <x-admin.panel :title="__('admin.email_change_title')" :subtitle="__('admin.email_change_desc')">
        <div class="rounded-xl border border-slate-200/70 bg-slate-50/60 px-4 py-3 dark:border-slate-800 dark:bg-slate-800/40">
            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ __('auth.email') }}</p>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $me->email }}</p>
                <x-admin.badge :label="__('admin.email_verified_badge')" tone="primary" dot />
            </div>
            <p class="mt-1 text-[11px] leading-5 text-slate-500">{{ __('admin.email_login_hint') }}</p>
        </div>

        @if($pending && !empty($pending['email']))
            <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900/60 dark:bg-amber-900/20">
                <p class="text-xs font-semibold text-amber-900 dark:text-amber-200">
                    {{ __('admin.email_change_pending', ['email' => $pending['email'], 'minutes' => $pending['ttl'] ?? 10]) }}
                </p>
            </div>

            <form method="POST" action="{{ route('admin.settings.email.update') }}" class="mt-4 space-y-4" data-code-form>
                @csrf
                <div>
                    <label class="admin-label" for="email-code-1">{{ __('admin.email_change_code_label') }}</label>
                    <div class="flex gap-2" role="group" aria-labelledby="email-code-1">
                        @for($i = 0; $i < 6; $i++)
                            <input id="email-code-{{ $i + 1 }}"
                                   type="text" name="code[]" inputmode="numeric" pattern="[0-9]*" maxlength="1"
                                   value="{{ old('code.' . $i) }}"
                                   aria-label="{{ __('auth.reset_code_digit_aria', ['position' => $i + 1]) }}"
                                   autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                                   class="h-12 w-11 rounded-xl border border-slate-200 bg-white text-center text-lg font-bold tabular-nums text-slate-800 outline-none focus:border-primary focus:ring-2 focus:ring-primary/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                   required>
                        @endfor
                    </div>
                    @error('code') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="admin-btn-primary">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">verified_user</span>
                        {{ __('admin.email_change_verify') }}
                    </button>
                </div>
            </form>

            <form method="POST" action="{{ route('admin.settings.email.cancel') }}" class="mt-2">
                @csrf
                <button type="submit" class="text-xs font-semibold text-slate-500 underline-offset-2 hover:text-rose-600 hover:underline">
                    {{ __('admin.email_change_cancel') }}
                </button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.settings.email.otp') }}" class="mt-5 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="new_email" class="admin-label">{{ __('admin.email_change_new') }}</label>
                        <input id="new_email" type="email" name="new_email" value="{{ old('new_email') }}" required autocomplete="email"
                               class="admin-input @error('new_email') admin-input-error @enderror" placeholder="nama@klinik.com">
                        @error('new_email') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="current_password" class="admin-label">{{ __('admin.email_change_current_password') }}</label>
                        <input id="current_password" type="password" name="current_password" required autocomplete="current-password"
                               class="admin-input @error('current_password') admin-input-error @enderror">
                        @error('current_password') <p class="admin-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <button type="submit" class="admin-btn-secondary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">forward_to_inbox</span>
                    {{ __('admin.email_change_send') }}
                </button>
            </form>
        @endif
    </x-admin.panel>
</div>

@push('scripts')
<script>
    (function () {
        var inputs = Array.prototype.slice.call(document.querySelectorAll('[data-code-form] input[name="code[]"]'));
        if (!inputs.length) return;

        inputs.forEach(function (input, index) {
            input.addEventListener('input', function () {
                input.value = input.value.replace(/\D/g, '').slice(0, 1);
                if (input.value && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                }
            });
            input.addEventListener('keydown', function (event) {
                if (event.key === 'Backspace' && !input.value && index > 0) {
                    inputs[index - 1].focus();
                }
            });
            input.addEventListener('paste', function (event) {
                var text = (event.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
                if (!text) return;
                event.preventDefault();
                inputs.forEach(function (box, i) { box.value = text[i] || ''; });
                inputs[Math.min(text.length, inputs.length - 1)].focus();
            });
        });
    })();
</script>
@endpush

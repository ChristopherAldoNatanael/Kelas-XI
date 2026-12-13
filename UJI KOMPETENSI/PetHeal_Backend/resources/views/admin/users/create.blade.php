@extends('layouts.admin')

@section('title', __('admin.add_patient') . ' — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', __('admin.add_patient'))

@section('content')
<div class="mx-auto max-w-2xl space-y-6">
    <x-admin.page-header
        :title="__('admin.new_patient')"
        :eyebrow="__('admin.eyebrow_management')"
        icon="group"
        :description="__('admin.new_patient_desc')">
        <x-slot:actions>
            <a href="{{ route('admin.users.index') }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                {{ __('admin.back') }}
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.panel :title="__('admin.user_info')">
        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-5">
            @csrf

            <div>
                <label for="name" class="admin-label">{{ __('admin.full_name') }} <span class="text-rose-500">*</span></label>
                <input id="name" type="text" name="name" required value="{{ old('name') }}"
                       placeholder="{{ __('admin.name_placeholder') }}" class="admin-input">
                @error('name') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="email" class="admin-label">{{ __('common.email') }} <span class="text-rose-500">*</span></label>
                <input id="email" type="email" name="email" required value="{{ old('email') }}"
                       placeholder="{{ __('admin.email_placeholder') }}" class="admin-input">
                @error('email') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="phone" class="admin-label">{{ __('admin.phone_number') }}</label>
                <input id="phone" type="text" name="phone" value="{{ old('phone') }}"
                       placeholder="{{ __('admin.phone_placeholder') }}" class="admin-input">
                @error('phone') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="admin-label">{{ __('admin.initial_password') }} <span class="text-rose-500">*</span></label>
                <input id="password" type="password" name="password" required autocomplete="new-password"
                       aria-describedby="pws-status-password pws-rules-password"
                       placeholder="{{ __('admin.password_min_8') }}" class="admin-input">
                <x-password-strength for="password" />
                <p class="admin-hint">{{ __('admin.initial_password_hint') }}</p>
                @error('password') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-5 dark:border-slate-800">
                <a href="{{ route('admin.users.index') }}" class="admin-btn-ghost">{{ __('common.cancel') }}</a>
                <button type="submit" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">save</span>
                    {{ __('admin.save_patient') }}
                </button>
            </div>
        </form>
    </x-admin.panel>
</div>
@endsection

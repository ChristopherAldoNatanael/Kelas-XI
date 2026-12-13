@extends('admin.auth.layout')

@section('title', __('auth.reset_title'))

@section('aside_title', __('auth.reset_aside_title'))
@section('aside_desc', __('auth.reset_aside_desc'))

@section('auth_content')
    <span class="eyebrow">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2 4 6v6c0 5 3.4 9.4 8 10 4.6-.6 8-5 8-10V6l-8-4z"/><path d="m9 12 2 2 4-4"/></svg>
        {{ __('auth.reset_eyebrow') }}
    </span>

    <h1>{{ __('auth.reset_title') }}</h1>
    <p class="lead">{{ __('auth.reset_lead') }}</p>

    @if(session('success'))
        <div class="note success" role="status">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="note warning" role="status">{{ session('warning') }}</div>
    @endif
    @if(session('error'))
        <div class="note error" role="alert">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="note error" role="alert">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.password.update') }}" id="resetForm" novalidate>
        @csrf

        <div class="field">
            <label for="email">{{ __('auth.email') }}</label>
            @if($email !== '')
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" readonly>
                <p class="hint">
                    @if($activeUntil)
                        {{ __('auth.reset_code_active', ['time' => $activeUntil->locale(app()->getLocale())->translatedFormat('H:i')]) }}
                    @else
                        {{ __('auth.reset_code_hint', ['minutes' => $ttl]) }}
                    @endif
                </p>
            @else
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="nama@klinik.com">
                <p class="hint">{{ __('auth.reset_email_missing') }}</p>
            @endif
        </div>

        <div class="field">
            <label for="code-1">{{ __('auth.reset_code_label') }}</label>
            <div class="code-grid" data-code-grid>
                @for($i = 0; $i < 6; $i++)
                    <input id="code-{{ $i + 1 }}"
                           type="text"
                           name="code[]"
                           inputmode="numeric"
                           pattern="[0-9]*"
                           maxlength="1"
                           autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}"
                           aria-label="{{ __('auth.reset_code_digit_aria', ['position' => $i + 1]) }}"
                           value="{{ old('code.' . $i) }}"
                           required>
                @endfor
            </div>
            <p class="hint">{{ __('auth.reset_code_validity', ['minutes' => $ttl]) }}</p>
        </div>

        <div class="field">
            <label for="password">{{ __('auth.reset_new_password') }}</label>
            <input id="password" type="password" name="password" required autocomplete="new-password"
                   aria-describedby="pws-status-password pws-rules-password"
                   placeholder="{{ __('auth.reset_password_placeholder') }}">
            <x-password-strength for="password" />
        </div>

        <div class="field">
            <label for="password_confirmation">{{ __('auth.reset_confirm_password') }}</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" placeholder="{{ __('auth.reset_confirm_placeholder') }}">
        </div>

        <button type="submit" class="btn" id="resetSubmit">{{ __('auth.reset_submit') }}</button>
    </form>

    <div class="meta-row">
        <span>{{ __('auth.reset_no_code') }}</span>
        <form method="POST" action="{{ route('admin.password.send') }}" style="margin:0">
            @csrf
            <input type="hidden" name="email" value="{{ $email }}">
            <button type="submit" class="resend" @disabled($email === '')>{{ __('auth.reset_resend') }}</button>
        </form>
    </div>

    <div class="foot-links">
        <a class="btn-link" href="{{ route('admin.login') }}">&larr; {{ __('auth.back_to_login') }}</a>
        <a class="btn-link" href="{{ route('admin.password.request') }}">{{ __('auth.reset_use_other_email') }}</a>
    </div>

    <script>
        (function () {
            var inputs = Array.prototype.slice.call(document.querySelectorAll('[data-code-grid] input'));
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
                    inputs.forEach(function (box, i) {
                        box.value = text[i] || '';
                    });
                    var next = Math.min(text.length, inputs.length - 1);
                    inputs[next].focus();
                });
            });

            document.getElementById('resetForm').addEventListener('submit', function () {
                var btn = document.getElementById('resetSubmit');
                btn.disabled = true;
                btn.textContent = @json(__('auth.reset_submitting'));
            });
        })();
    </script>
@endsection

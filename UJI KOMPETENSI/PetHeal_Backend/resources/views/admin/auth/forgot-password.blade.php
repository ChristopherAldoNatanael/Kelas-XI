@extends('admin.auth.layout')

@section('title', __('auth.forgot_title'))

@section('aside_title', __('auth.forgot_aside_title'))
@section('aside_desc', __('auth.forgot_aside_desc'))

@section('auth_content')
    <span class="eyebrow">
        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        {{ __('auth.forgot_eyebrow') }}
    </span>

    <h1>{{ __('auth.forgot_title') }}</h1>
    <p class="lead">{{ __('auth.forgot_lead') }}</p>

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

    <form method="POST" action="{{ route('admin.password.send') }}" novalidate>
        @csrf
        <div class="field">
            <label for="email">{{ __('auth.email') }}</label>
            <input id="email" type="email" name="email" value="{{ old('email', request('email')) }}"
                   required autofocus autocomplete="email" placeholder="nama@klinik.com">
            <p class="hint">{{ __('auth.forgot_hint') }}</p>
        </div>

        @include('partials.human-verification', ['purpose' => 'admin_password_send'])

        <button type="submit" class="btn" disabled data-hv-locked>{{ __('auth.forgot_send') }}</button>
    </form>

    <div class="foot-links">
        <a class="btn-link" href="{{ route('admin.login') }}">&larr; {{ __('auth.back_to_login') }}</a>
        <a class="btn-link" href="{{ route('admin.register') }}">{{ __('auth.join_clinic') }}</a>
    </div>
@endsection

@extends('layouts.public')

{{-- Aragon Reforged sign-in page. Same form as auth/login.blade.php: POST /login with username, password,
     remember (LoginController@login). /login is guest-only, so while previewing open it via /reforged/login. --}}

@section('title', 'Sign in - Aragon Reforged')

@section('content')
<div class="rf-login">
    <section class="rf-login-brand" aria-hidden="true">
        <img src="{{ asset('assets/reforged/logo.png') }}" alt="" width="184" height="158">
        <h2>Welcome back</h2>
        <p>Sign in with the same username and password you use in game.</p>
        <ul>
            <li><i class="fas fa-user-shield"></i> Your in-game account</li>
            <li><i class="fas fa-lock"></i> Encrypted connection</li>
        </ul>
    </section>

    <section class="rf-panel rf-login-form" aria-labelledby="rf-login-title">
        <h1 id="rf-login-title">Sign in</h1>
        <p class="rf-login-sub">Use your in-game credentials.</p>

        @if (!empty($previewOnly))
            <div class="rf-alert rf-alert-info"><i class="fas fa-eye"></i> Preview: you're already signed in, so this form just sends you back.</div>
        @endif

        @if ($errors->any())
            <div class="rf-alert rf-alert-error" role="alert"><i class="fas fa-exclamation-circle"></i> {{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="rf-field">
                <label for="username">Username</label>
                <div class="rf-input-icon">
                    <i class="fas fa-user" aria-hidden="true"></i>
                    <input type="text" id="username" name="username" class="rf-input @error('username') is-invalid @enderror" value="{{ old('username') }}" required autofocus autocomplete="username" placeholder="Your in-game username">
                </div>
            </div>

            <div class="rf-field">
                <label for="password">Password</label>
                <div class="rf-input-icon">
                    <i class="fas fa-key" aria-hidden="true"></i>
                    <input type="password" id="password" name="password" class="rf-input @error('password') is-invalid @enderror" required autocomplete="current-password" placeholder="Your in-game password">
                    <button type="button" class="rf-input-toggle" aria-label="Show password" aria-pressed="false" onclick="rfTogglePassword(this)"><i class="fas fa-eye"></i></button>
                </div>
            </div>

            <label class="rf-check">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                <span>Remember me</span>
            </label>

            <button type="submit" class="rf-btn rf-btn-primary rf-btn-lg rf-login-submit"><i class="fas fa-right-to-bracket"></i> Sign in</button>
        </form>

        <p class="rf-login-help">Trouble signing in? Ask on <a href="{{ config('services.discord.invite_url', '#') }}" target="_blank" rel="noopener">Discord</a>.</p>
    </section>
</div>
@endsection

@push('scripts')
<script>
function rfTogglePassword(btn) {
    var input = document.getElementById('password');
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    btn.innerHTML = '<i class="fas ' + (show ? 'fa-eye-slash' : 'fa-eye') + '"></i>';
}
</script>
@endpush

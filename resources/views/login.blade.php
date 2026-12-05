@extends('layout')
@section('title', 'Sign in')
@section('content')
<main class="login-view">
    <div class="login-main">
        <header class="login-header">
            <a class="brand" href="{{ route('login') }}">
                <span class="brand-icon">@include('icon', ['name' => 'layers'])</span>
                <span class="brand-text">Munim<span>360</span></span>
            </a>
            <button type="button" class="icon-button login-theme" @click="toggleTheme" :aria-label="dark ? 'Use light mode' : 'Use dark mode'" title="Toggle color theme" x-cloak>
                <span x-show="!dark">@include('icon', ['name' => 'moon'])</span>
                <span x-show="dark">@include('icon', ['name' => 'sun'])</span>
            </button>
        </header>

        <section class="login-form" aria-labelledby="login-title">
            <h1 id="login-title">Welcome back</h1>
            <p>Sign in to your Munim360 workspace.</p>

            <form action="{{ route('login') }}" method="post" class="login-fields"
                  x-data="{ showPassword: false, submitting: false }"
                  @submit="submitting = true" @pageshow.window="submitting = false">
                @csrf
                <div class="login-field">
                    <label for="login-email">Email address</label>
                    <div class="login-input">
                        @include('icon', ['name' => 'mail', 'class' => 'login-input-icon'])
                        <input id="login-email" name="email" type="email" value="{{ old('email') }}" autocomplete="username"
                               placeholder="you@business.com" autocapitalize="none" spellcheck="false" required
                               @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                    </div>
                    @error('email')
                        <p id="login-email-error" class="error-text" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="login-field">
                    <label for="login-password">Password</label>
                    <div class="login-input">
                        @include('icon', ['name' => 'lock-keyhole', 'class' => 'login-input-icon'])
                        <input id="login-password" name="password" type="password" :type="showPassword ? 'text' : 'password'"
                               autocomplete="current-password" placeholder="Enter your password" required
                               @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                        <button type="button" class="icon-button login-visibility" @click="showPassword = !showPassword"
                                aria-controls="login-password" aria-label="Show password" :aria-pressed="showPassword"
                                :title="showPassword ? 'Hide password' : 'Show password'" x-cloak>
                            <span x-show="!showPassword">@include('icon', ['name' => 'eye'])</span>
                            <span x-show="showPassword">@include('icon', ['name' => 'eye-off'])</span>
                        </button>
                    </div>
                    @error('password')
                        <p id="login-password-error" class="error-text" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <label class="check-label login-remember">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember'))> Keep me signed in
                </label>
                <button class="button button-primary login-submit" :disabled="submitting" :aria-busy="submitting">
                    <span x-show="submitting" x-cloak>@include('icon', ['name' => 'loader-circle'])</span>
                    <span x-text="submitting ? 'Signing in…' : 'Sign in'">Sign in</span>
                </button>
            </form>
        </section>
    </div>

    <section class="login-visual" aria-labelledby="login-visual-title">
        <div class="login-visual-copy">
            <h2 id="login-visual-title">Inventory and billing<br>
                in one place</h2>
            <p>Track sales, stock levels and invoice payments.</p>
        </div>
        <div class="login-scene" aria-hidden="true">
            <div class="login-chart">
                <div class="login-chart-heading">
                    <span class="login-chart-icon">@include('icon', ['name' => 'chart-no-axes-combined'])</span>
                    <strong>Sales preview</strong>
                </div>
                <div class="login-chart-total"><strong>₹48,250</strong><span>+12.4%</span></div>
                <div class="login-bars">
                    @foreach ([31, 54, 43, 69, 60, 88, 74] as $height)
                        <div class="login-bar-slot">
                            <span class="login-bar" style="--bar-height: {{ $height }}%; --bar-delay: {{ $loop->index * 75 }}ms"></span>
                        </div>
                    @endforeach
                </div>
                <div class="login-chart-days"><span>Mon</span><span>Wed</span><span>Fri</span><span>Sun</span></div>
            </div>
            <div class="login-event login-event-stock">
                <span class="login-event-icon">@include('icon', ['name' => 'package-check'])</span>
                <div><strong>Stock updated</strong><small>12 units received</small></div>
            </div>
            <div class="login-event login-event-paid">
                <span class="login-event-icon">@include('icon', ['name' => 'badge-check'])</span>
                <div><strong>Invoice paid</strong><small>₹12,500 received</small></div>
            </div>
        </div>
    </section>
</main>
@endsection

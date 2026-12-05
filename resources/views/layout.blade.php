<!doctype html>
<html lang="en" x-data="shell" :class="{dark: dark}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#4f46e5">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>@yield('title', 'Overview') · Munim360</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('icons/app-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/app-192.png') }}">
    <script>try { document.documentElement.classList.toggle('dark', localStorage.getItem('munim360-theme') === 'dark'); } catch (error) {}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php
    $navGroups = [
        'Workspace' => [
            ['dashboard', 'layout-dashboard', 'Overview'], ['products', 'package', 'Products'],
            ['inventory', 'boxes', 'Inventory'], ['purchases', 'shopping-cart', 'Purchases'],
            ['sales', 'shopping-bag', 'Sales'], ['invoices', 'receipt-text', 'Invoices'],
        ],
        'Manage' => [
            ['customers', 'users', 'Customers'], ['suppliers', 'truck', 'Suppliers'],
            ['expenses', 'wallet', 'Expenses'], ['reports', 'chart-no-axes-combined', 'Reports'],
            ['settings', 'settings', 'Settings'],
        ],
    ];
@endphp
@auth
    <a class="skip-link" href="#main-content">Skip to content</a>
    <div class="app-shell" :class="{'sidebar-mini': collapsed}">
        <button type="button" x-cloak x-show="mobileNav" class="mobile-overlay" @click="mobileNav = false" aria-label="Close menu"></button>
        <aside class="sidebar" :class="{'sidebar-open': mobileNav}" aria-label="Workspace sidebar">
            <div class="brand-row">
                <a class="brand" href="{{ route('dashboard') }}">
                    <span class="brand-icon">@include('icon', ['name' => 'layers'])</span><span class="brand-text">Munim<span>360</span></span>
                </a>
                <button type="button" class="icon-button collapse-button" @click="toggleSidebar" :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'" title="Toggle sidebar">@include('icon', ['name' => 'panel-left'])</button>
                <button type="button" class="icon-button mobile-close" @click="mobileNav = false" aria-label="Close menu">@include('icon', ['name' => 'x'])</button>
            </div>
            <nav class="main-nav" aria-label="Main navigation">
                @foreach ($navGroups as $group => $links)
                    <div class="nav-group">
                        <p>{{ $group }}</p>
                        @foreach ($links as [$route, $icon, $label])
                            @continue($route === 'settings' && !auth()->user()->can('admin'))
                            @php($active = request()->routeIs($route, $route.'.*'))
                            <a href="{{ route($route) }}" class="nav-item {{ $active ? 'nav-active' : '' }}" @if($active) aria-current="page" @endif title="{{ $label }}">
                                @include('icon', ['name' => $icon]) <span>{{ $label }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>
            <div class="side-footer">
                <button type="button" class="install-card" @click="installApp" x-show="!installed" title="Install app">
                    <span class="install-icon">@include('icon', ['name' => 'download'])</span>
                    <span><strong>Install app</strong><small>Pin Munim360 to your device</small></span>
                </button>
                <div class="side-account">
                    <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="account-name"><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }}</small></span>
                    <form action="{{ route('logout') }}" method="post">@csrf
                        <button class="icon-button logout-button" aria-label="Sign out" title="Sign out">@include('icon', ['name' => 'log-out'])</button>
                    </form>
                </div>
            </div>
        </aside>
        <div class="app-main">
            <header class="topbar">
                <div class="topbar-context">
                    <button type="button" class="icon-button mobile-menu" @click="mobileNav = true" :aria-expanded="mobileNav" aria-label="Open navigation">@include('icon', ['name' => 'menu'])</button>
                    <a class="topbar-workspace" href="{{ route('dashboard') }}">{{ $workspace->business_name }}</a>
                    @include('icon', ['name' => 'chevron-right'])
                    <span>@yield('title', 'Overview')</span>
                </div>
                <div class="topbar-actions">
                    <button type="button" class="top-search" @click="openSearch" aria-label="Search workspace">
                        @include('icon', ['name' => 'search']) <span>Search workspace</span><kbd>Ctrl K</kbd>
                    </button>
                    <button type="button" class="icon-button top-icon" @click="toggleTheme" :aria-label="dark ? 'Use light mode' : 'Use dark mode'" title="Toggle color theme">
                        <span x-show="!dark">@include('icon', ['name' => 'moon'])</span><span x-show="dark" x-cloak>@include('icon', ['name' => 'sun'])</span>
                    </button>
                    <a class="icon-button top-icon" href="{{ route('inventory', ['stock' => 'attention']) }}" aria-label="Stock alerts" title="Stock alerts">@include('icon', ['name' => 'bell'])</a>
                    <span class="topbar-divider"></span>
                    <button type="button" class="avatar top-avatar" @click="openDialog('account')" aria-label="Account menu" title="Account">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</button>
                </div>
            </header>
            <main id="main-content" class="content" tabindex="-1">@yield('content')</main>
        </div>
    </div>
    <dialog id="workspace-search" class="modal command-modal" @click.self="$el.close()">
        <form action="{{ route('products') }}" method="get" class="command-form">
            @include('icon', ['name' => 'search']) <input name="q" aria-label="Search products by name, SKU, or barcode" placeholder="Search products, SKU or barcode…" autofocus required>
            <button type="button" class="icon-button" @click="$el.closest('dialog').close()" aria-label="Close search">@include('icon', ['name' => 'x'])</button>
        </form>
        <div class="command-links">
            <a href="{{ route('sales.create') }}">@include('icon', ['name' => 'plus']) New sale</a>
            <a href="{{ route('invoices') }}">@include('icon', ['name' => 'receipt-text']) Invoices</a>
            <a href="{{ route('inventory') }}">@include('icon', ['name' => 'boxes']) Inventory</a>
        </div>
    </dialog>
    <dialog id="account" class="modal" @click.self="$el.close()"><div class="modal-content">
        <div class="dialog-head"><h2>Account</h2><button type="button" class="icon-button" @click="$el.closest('dialog').close()" aria-label="Close account menu">@include('icon', ['name' => 'x'])</button></div>
        <p class="muted">{{ auth()->user()->email }}</p>
        <form action="{{ route('logout') }}" method="post">@csrf<button class="button button-secondary">@include('icon', ['name' => 'log-out']) Sign out</button></form>
    </div></dialog>
    <dialog id="install-help" class="modal" @click.self="$el.close()"><div class="modal-content">
        <div class="dialog-head"><h2>Install Munim360</h2><button type="button" class="icon-button" @click="$el.closest('dialog').close()" aria-label="Close installation help">@include('icon', ['name' => 'x'])</button></div>
        <p class="muted">On iPhone or iPad, open Safari’s Share menu and choose Add to Home Screen. On desktop or Android, look for Install app or Add to Home Screen in the browser menu.</p>
    </div></dialog>
@else
    @yield('content')
@endauth
<div id="workspace-notices">
@if (session('success') || ($errors->any() && !request()->routeIs('login')))
    <div class="toast {{ $errors->any() ? 'toast-error' : '' }}" x-data="{ shown: true }" x-init="setTimeout(() => shown = false, 6500)" x-show="shown" x-transition role="{{ $errors->any() ? 'alert' : 'status' }}">
        @include('icon', ['name' => $errors->any() ? 'circle-alert' : 'circle-check'])
        <span>{{ session('success') ?? $errors->first() }}</span>
        <button type="button" class="icon-button" @click="shown = false" aria-label="Dismiss message">@include('icon', ['name' => 'x'])</button>
    </div>
@endif
</div>
<div id="page-dialogs">@stack('dialogs')</div>
</body>
</html>

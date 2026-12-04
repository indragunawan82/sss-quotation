<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Ajukan kebutuhan spare part unit Anda kepada Sumber Sukma Sejahtera.">
    <title>@yield('title', 'Permintaan Spare Part') | SSS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col">
<a href="#main" class="skip-link">Lewati ke konten</a>
<header class="site-header">
    <div class="site-shell flex items-center justify-between gap-3">
        <a href="{{ route('home') }}" class="brand-link" aria-label="SSS, beranda">
            <span class="brand-frame">
                <img class="brand-logo" src="{{ asset('brand/logo.png') }}" alt="Sumber Sukma Sejahtera" width="4000" height="2250">
            </span>
        </a>
        <nav aria-label="Navigasi utama" class="flex shrink-0 items-center gap-2 sm:gap-4">
            @auth
                <a class="nav-link" href="{{ route('admin.index') }}" @if(request()->routeIs('admin.*')) aria-current="page" @endif>Dashboard</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="nav-link">Keluar</button>
                </form>
            @else
                <a class="nav-link nav-link-outline" href="{{ route('login') }}">Login Admin</a>
            @endauth
        </nav>
    </div>
</header>

<main id="main" class="flex-1">
    @if (session('notice'))
        <div class="site-shell pt-5">
            <div role="status" class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-navy">{{ session('notice') }}</div>
        </div>
    @endif
    @yield('content')
</main>

<footer class="mt-16 border-t border-slate-200 bg-white">
    <div class="site-shell flex flex-wrap items-center justify-between gap-3 py-6 text-xs text-slate-600">
        <span>&copy; {{ date('Y') }} Sumber Sukma Sejahtera</span>
        <span>Service &middot; Spare Part &middot; Installation</span>
    </div>
</footer>
@stack('scripts')
</body>
</html>

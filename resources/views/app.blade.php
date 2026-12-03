@php($site = app(\App\Services\Cms\SiteSettingService::class)->publicView())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ $site['seo']['title'] ?: $site['site_name'] }}</title>
    @if ($site['seo']['description'] ?: $site['description'])
        <meta name="description" content="{{ $site['seo']['description'] ?: $site['description'] }}">
    @endif
    @if ($site['seo']['keywords'])
        <meta name="keywords" content="{{ $site['seo']['keywords'] }}">
    @endif
    <link rel="icon" href="{{ $site['favicon_url'] ?? '/favicon.ico' }}">
    {{-- Installable app (public/manifest.webmanifest, public/sw.js). --}}
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#065f46">
    <link rel="apple-touch-icon" href="/app-icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Sathi">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    {{-- Member-portal theme before first paint (see resources/js/composables/useTheme.ts). --}}
    <script>
        (function () {
            try {
                if (location.pathname.indexOf('/app') !== 0) return;
                var t = localStorage.getItem('sathi:theme');
                if (t === 'dark' || (t !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>
    @vite('resources/js/app.ts')
    @inertiaHead
</head>
<body class="font-sans antialiased">
    @inertia
</body>
</html>

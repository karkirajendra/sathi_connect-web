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
    @vite('resources/js/app.ts')
    @inertiaHead
</head>
<body class="font-sans antialiased">
    @inertia
</body>
</html>

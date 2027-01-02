<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>403 - {{ __('site.forbidden') }} | Wolffiles.eu</title>
    @vite(['resources/css/app.css'])
    @include('partials.favicon')
</head>
<body class="bg-gray-900 text-gray-100 min-h-screen flex items-center justify-center">
    <div class="text-center px-4">
        <h1 class="text-9xl font-bold text-amber-500/30">403</h1>
        <h2 class="text-3xl font-bold text-white mt-4">{{ __('site.access_denied') }}</h2>
        <p class="text-gray-400 mt-4 max-w-md mx-auto">
            {{ __('site.you_dont_have_permission_to_access_this_area') }}
        </p>
        <div class="mt-8">
            <a href="{{ url('/') }}" class="bg-amber-600 hover:bg-amber-700 text-white px-8 py-3 rounded-lg font-medium transition-colors">
                {{ __('site.back_to_home') }}
            </a>
        </div>
    </div>
</body>
</html>

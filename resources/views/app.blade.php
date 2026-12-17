<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-mwt-css-scope="{{ \App\Support\Frontend\StylesheetScope::resolve(request()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title inertia>{{ config('app.name', 'Laravel') }}</title>


    @include('partials.appearance-bootstrap')

    @if (isset($mwtCriticalImagePreload['srcset'], $mwtCriticalImagePreload['sizes']))
        <link rel="preload" as="image" type="image/webp" imagesrcset="{{ $mwtCriticalImagePreload['srcset'] }}" imagesizes="{{ $mwtCriticalImagePreload['sizes'] }}" fetchpriority="high" data-mwt-critical-image-preload @if (isset($mwtCriticalImagePreload['media'])) media="{{ $mwtCriticalImagePreload['media'] }}" @endif>
    @endif

    @routes
    @viteReactRefresh
    @vite([\App\Support\Frontend\StylesheetScope::entry(request()), 'resources/css/appearance.css', 'resources/js/app.tsx'])
    @foreach (\App\Support\Frontend\AdminEditorStylesheet::urls(request()) as $editorStylesheet)
        <link rel="stylesheet" href="{{ $editorStylesheet }}" data-mwt-editor-stylesheet>
    @endforeach
    @inertiaHead
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>
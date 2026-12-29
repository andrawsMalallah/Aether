{{-- The only Blade view: the document every Vue page loads into. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title data-inertia>{{ isset($title) ? "$title · Aether" : 'Aether' }}</title>
    @isset($summary)
        <meta name="description" content="{{ $summary }}">
    @endisset
    <link rel="icon" type="image/svg+xml" href="{{ Vite::asset('resources/images/favicon.svg') }}">
    {{-- Only here: the large heading waits for its font. On the sign-in pages this delays the first text. --}}
    @if ($page['component'] === 'Home')
        @foreach (['onest', 'bricolage-grotesque'] as $font)
            <link rel="preload" href="{{ Vite::asset("resources/fonts/{$font}-variable.woff2") }}" as="font" type="font/woff2" crossorigin>
        @endforeach
    @endif
    {{-- Deliberately blocking: the theme must be set before the first paint. --}}
    <script src="{{ Vite::asset('resources/js/theme.js') }}"></script>
    {{-- With the page's own script, which the main script would otherwise request only after it has run. --}}
    @vite(['resources/js/inertia.js', "resources/js/pages/{$page['component']}.vue"])
</head>
<body>
    <noscript>This page needs JavaScript. Turn it on in your browser, then reload.</noscript>
    @inertia
</body>
</html>

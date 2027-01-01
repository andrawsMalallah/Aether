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
    {{-- These two let people install Aether as an app. Fixed addresses, as phones keep them. --}}
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    {{-- The bar at the top of an installed app on an iPhone: black with white text. --}}
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    {{-- The bar at the top of a phone. theme.js gives it the colour of the page, or black in the installed app in light mode. --}}
    <meta name="theme-color" content="#ffffff">
    {{-- Only here: the large heading waits for its font. On the sign-in pages this delays the first text. --}}
    @if ($page['component'] === 'Home')
        @foreach (['onest', 'bricolage-grotesque'] as $font)
            <link rel="preload" href="{{ Vite::asset("resources/fonts/{$font}-variable.woff2") }}" as="font" type="font/woff2" crossorigin>
        @endforeach
    @endif
    {{-- Deliberately blocking: the theme must be set before the first paint. --}}
    <script src="{{ Vite::asset('resources/js/theme.js') }}"></script>
    {{-- With the page's own script, which the main script would otherwise request only after it has run. --}}
    {{-- Named here, not imported by the script: the CSP blocks the inline styles the dev server would add. --}}
    @vite(['resources/css/app.css', 'resources/js/inertia.js', "resources/js/pages/{$page['component']}.vue"])
</head>
<body>
    <noscript>This page needs JavaScript. Turn it on in your browser, then reload.</noscript>
    @inertia
    {{-- Shown until Vue draws the page, as the script can arrive late. --}}
    <div class="boot-loader" role="status">
        <svg viewBox="-11 -11 70 70" role="img" aria-label="Loading Aether">
            <circle class="boot-loader__ring" cx="24" cy="24" r="30" />
            <path class="boot-loader__peak" d="M8 40 24 8l16 32" />
            <circle class="boot-loader__centre" cx="24" cy="33" r="6.5" />
            <circle class="boot-loader__sun" cx="24" cy="-6" r="4.5" />
        </svg>
    </div>
</body>
</html>

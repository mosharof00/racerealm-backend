<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        @php($systemFavicon = data_get($system ?? [], 'favicon_url'))

        @if($systemFavicon)
            <link rel="icon" href="{{ $systemFavicon }}" sizes="any">
            <link rel="apple-touch-icon" href="{{ $systemFavicon }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="icon" href="/favicon.svg" type="image/svg+xml">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        @viteReactRefresh
        @vite(['resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        {{-- Old browsers can't run the admin panel and would show a blank page. Keep this script in old-style JavaScript. --}}
        <div id="old-browser" role="alert" style="display: none; margin: 48px auto; max-width: 480px; padding: 24px; border: 1px solid #d4d4d8; border-radius: 8px; background: #ffffff; color: #18181b; font-family: Arial, sans-serif; line-height: 1.5;">
            <strong style="display: block; margin-bottom: 8px; font-size: 18px;">Please update your browser</strong>
            This page needs a newer browser. Update Chrome, Safari, Edge or Firefox to the latest version, then open this page again.
        </div>
        <script>
            (function() {
                var supported = 'noModule' in document.createElement('script')
                    && window.CSS && CSS.supports && CSS.supports('color', 'oklch(0.5 0 0)');

                if (!supported) {
                    document.getElementById('old-browser').style.display = 'block';
                }
            })();
        </script>
        <noscript>
            <p style="margin: 48px auto; max-width: 480px; padding: 0 24px; font-family: Arial, sans-serif;">Please turn on JavaScript in your browser to use this page.</p>
        </noscript>
        @inertia
    </body>
</html>

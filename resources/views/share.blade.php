<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $preview['title'] ?? $appName }}</title>
    <meta property="og:site_name" content="{{ $appName }}">
    <meta property="og:title" content="{{ $preview['title'] ?? $appName }}">
    <meta property="og:description" content="{{ $preview['text'] ?? 'Run, race and share with your club on '.$appName.'.' }}">
    @if (! empty($preview['image']))
        <meta property="og:image" content="{{ $preview['image'] }}">
    @endif
    <meta name="robots" content="noindex">
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Inter, sans-serif; background: #061115; color: #fff; }
        main { max-width: 480px; margin: 0 auto; padding: 40px 20px; }
        .brand { color: #2196F3; font-weight: 700; letter-spacing: .02em; }
        .card { background: #101B20; border-radius: 16px; padding: 20px; margin-top: 20px; }
        img { width: 100%; border-radius: 12px; margin-top: 14px; }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { color: rgba(255,255,255,.75); line-height: 1.5; white-space: pre-line; margin: 0; }
        .hint { margin-top: 24px; font-size: 14px; color: rgba(255,255,255,.55); }
    </style>
</head>
<body>
<main>
    <div class="brand">{{ $appName }}</div>
    <div class="card">
        @if ($preview)
            <h1>{{ $preview['title'] }}</h1>
            @if ($preview['text'] !== '')
                <p>{{ $preview['text'] }}</p>
            @endif
            @if (! empty($preview['image']))
                <img src="{{ $preview['image'] }}" alt="">
            @endif
        @else
            <h1>This is no longer available</h1>
            <p>It may have been removed by the person who shared it.</p>
        @endif
    </div>
    <p class="hint">Open the {{ $appName }} app to see more, like and comment.</p>
</main>
</body>
</html>

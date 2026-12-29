@props(['title', 'theme' => 'layouts.theme'])
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | Acme</title>
    <style>
        body { margin: 0; font: 16px/1.5 system-ui, sans-serif }
        header, footer { background: #183644; color: white; padding: 16px 5% }
        header { position: sticky; top: 0; z-index: 1 }
        main { max-width: 1120px; width: 90%; margin: 32px auto }
        @include($theme)
    </style>
</head>
<body>
<header>Acme website</header>
<main>{{ $slot }}</main>
<footer>Acme footer</footer>
</body>
</html>

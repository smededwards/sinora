<!doctype html>
<html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta name="description"
            content="Sinora is a calm personal RSS and Atom reader for keeping your reading queue private and in sync.">
        <meta name="theme-color" content="#f4f3ef" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#151716" media="(prefers-color-scheme: dark)">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="Sinora">
        <meta property="og:title" content="Sinora — personal RSS and Atom reader">
        <meta property="og:description"
            content="A calm personal RSS and Atom reader for keeping your reading queue private and in sync.">
        <meta property="og:image" content="{{ url('/sinora-icon.svg') }}">
        <meta name="twitter:card" content="summary">
        <meta name="twitter:title" content="Sinora — personal RSS and Atom reader">
        <meta name="twitter:description"
            content="A calm personal RSS and Atom reader for keeping your reading queue private and in sync.">
        <link rel="icon" href="/sinora-icon.svg" type="image/svg+xml">
        <link rel="manifest" href="/manifest.webmanifest">
        <title>Sinora — personal RSS and Atom reader</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body>
        <div id="app"></div>
    </body>

</html>

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title inertia>{{ config('app.name', 'OCC') }}</title>

    {{-- What Google shows, and the picture and words of a link shared on Messenger or Facebook. --}}
    @php($about = 'The official Student Information System of Opol Community College. Sign in to see your classes, schedule, grades and enrollment.')
    <meta name="description" content="{{ $about }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ config('app.name', 'OCC') }}">
    <meta property="og:description" content="{{ $about }}">
    <meta property="og:image" content="{{ asset('link-preview.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">

    <!-- Fonts -->
    <link rel="icon" type="image/png" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <!-- <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" /> -->
    <!-- <link href="[https://fonts.bunny.net/css?family=roboto:300,400,500,700&display=swap](https://fonts.bunny.net/css?family=roboto:300,400,500,700&display=swap)" rel="stylesheet" /> -->
    <link href="https://fonts.bunny.net/css?family=inter:300,400,500,600,700&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @routes
    {{-- What a student's phone fetches ahead after signing in (resources/js/Lib/fetchAhead.js). --}}
    <script>window.studentPageFiles = @json(\App\Support\StudentPageFiles::urls());</script>
    @viteReactRefresh
    @vite(['resources/js/app.jsx', "resources/js/Pages/{$page['component']}.jsx"])
    @inertiaHead
    @PwaHead
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>
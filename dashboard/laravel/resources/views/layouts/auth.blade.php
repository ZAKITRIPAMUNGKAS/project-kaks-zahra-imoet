<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Masuk ke Serap')</title>
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('android-chrome-192x192.png') }}">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<meta name="theme-color" content="#003841">
<meta property="og:type" content="website">
<meta property="og:title" content="Serap">
<meta property="og:description" content="Pantau sisa anggaran BK, BT, dan BL dalam satu ruang kerja.">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ url('/images/serap/og-preview.jpg') }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="Serap">
<meta name="twitter:description" content="Pantau sisa anggaran BK, BT, dan BL dalam satu ruang kerja.">
<meta name="twitter:image" content="{{ url('/images/serap/og-preview.jpg') }}">
  <link rel="preload" href="/fonts/inter.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ asset('css/serap-login.css') }}">
  <link rel="stylesheet" href="{{ asset('css/serap-motion.css') }}">
</head>
<body class="auth-body">
  @yield('content')
</body>
</html>

<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Masuk ke Serap')</title>
<link rel="icon" type="image/svg+xml" href="{{ asset('images/serap/bni.svg') }}">
  <link rel="preload" href="/fonts/inter.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="{{ asset('css/serap-login.css') }}">
  <link rel="stylesheet" href="{{ asset('css/serap-motion.css') }}">
</head>
<body class="auth-body">
  @yield('content')
</body>
</html>

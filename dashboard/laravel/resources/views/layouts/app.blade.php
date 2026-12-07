<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>@yield('title', 'Saldo SSE — Serap')</title>
<link rel="stylesheet" href="{{ asset('css/midnight.css') }}">
<link rel="stylesheet" href="{{ asset('css/serap-shell.css') }}">
<style>
  .nav-form { display: inline; margin: 0; }
  .pill { display: inline-flex; align-items: center; gap: 4px; padding: 2px 10px; border-radius: 999px; font-size: var(--fs-xs); font-weight: 600; }
  .pill.success { background: var(--success-bg); color: var(--success-fg); }
  .pill.warning { background: var(--warning-bg); color: var(--warning-fg); }
  .pill.error { background: var(--error-bg); color: var(--error-fg); }
  .pill.neutral { background: var(--surface-sunken); color: var(--text-muted); }
  .form-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
  .input, select.input, textarea.input { width: 100%; padding: .55rem .75rem; border: 1px solid var(--border); border-radius: var(--r-sm); font: inherit; background: var(--white); color: var(--text); }
  textarea.input { font-family: var(--mono); font-size: var(--fs-sm); }
  .field-label { display: block; font-size: var(--fs-sm); font-weight: 600; margin-bottom: .35rem; }
  .stack { display: flex; flex-direction: column; gap: 1rem; }
  .row-actions { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
</style>
</head>
<body @auth class="serap-shell" @endauth>
<a class="skip-link" href="#main">Lewati ke konten</a>
<div class="app">
  @auth
  @php
    $serapUser = auth()->user();
    $serapPages = [
      'dashboard' => 'Ringkasan',
      'history' => 'Riwayat',
      'import.*' => 'Impor data',
      'mapping.*' => 'Pemetaan',
      'users.*' => 'Akun',
      'balances.*' => 'Rincian saldo',
      'export' => 'Ekspor',
    ];
    $serapPage = null;
    foreach ($serapPages as $pattern => $label) {
      if (request()->routeIs($pattern)) { $serapPage = $label; break; }
    }
    $serapPage ??= trim($__env->yieldContent('title', 'Ringkasan')) ?: 'Ringkasan';
    $serapPage = trim(explode('—', $serapPage)[0]) ?: 'Ringkasan';
  @endphp
  <aside class="serap-sidebar">
    <a class="serap-sidebar-brand" href="{{ route('dashboard') }}" aria-label="Serap, Pantau sisa anggaran">
      <img class="serap-logo" src="{{ asset('images/serap/bni.svg') }}" alt="BNI" width="116" height="40">
      <span>
        <strong class="serap-product">Serap</strong>
        <span class="serap-tagline">Pantau sisa anggaran</span>
      </span>
    </a>
    <nav class="serap-nav" aria-label="Navigasi utama">
      <div class="serap-nav-group">
        <p class="serap-nav-heading">Ruang kerja</p>
        <div class="serap-nav-list">
          <a class="serap-nav-link" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1"/><rect x="13.5" y="3.5" width="7" height="7" rx="1"/><rect x="3.5" y="13.5" width="7" height="7" rx="1"/><rect x="13.5" y="13.5" width="7" height="7" rx="1"/></svg>
            <span>Ringkasan</span>
          </a>
          <a class="serap-nav-link" href="{{ route('dashboard') }}#data-saldo">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="1.5"/><path d="M3.5 10h17M3.5 15h17M9.5 10v9.5"/></svg>
            <span>Data saldo</span>
          </a>
          <a class="serap-nav-link" href="{{ route('history') }}" @if(request()->routeIs('history')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1L3.5 8.5"/><path d="M3.5 3.5v5h5M12 7.5V12l3 2"/></svg>
            <span>Riwayat</span>
          </a>
          @if($serapUser->isOperator())
          <a class="serap-nav-link" href="{{ route('import.efs') }}" @if(request()->routeIs('import.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7.5 8.5 12 4l4.5 4.5M4 14v5.5h16V14"/></svg>
            <span>Impor data</span>
          </a>
          @endif
        </div>
      </div>
      @if($serapUser->isOperator() || $serapUser->isAdmin())
      <div class="serap-nav-group">
        <p class="serap-nav-heading">Pengaturan</p>
        <div class="serap-nav-list">
          @if($serapUser->isOperator())
          <a class="serap-nav-link" href="{{ route('mapping.index') }}" @if(request()->routeIs('mapping.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2.8l1.6 2.2 2.7-.5.9 2.6 2.6.9-.5 2.7L21.5 12l-2.2 1.6.5 2.7-2.6.9-.9 2.6-2.7-.5L12 21.2 10.4 19l-2.7.5-.9-2.6-2.6-.9.5-2.7L2.5 12 4.7 10.4l-.5-2.7 2.6-.9.9-2.6 2.7.5z"/></svg>
            <span>Pemetaan</span>
          </a>
          @endif
          @if($serapUser->isAdmin())
          <a class="serap-nav-link" href="{{ route('users.index') }}" @if(request()->routeIs('users.*')) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4.5 5.8v5.6c0 4.4 3 8 7.5 9.6 4.5-1.6 7.5-5.2 7.5-9.6V5.8z"/><path d="m13 8-3 4.5h3.5L11 17"/></svg>
            <span>Akun</span>
          </a>
          @endif
        </div>
      </div>
      @endif
    </nav>
    <div class="serap-operator">
      <span class="serap-avatar" aria-hidden="true">{{ strtoupper(substr($serapUser->name, 0, 2)) }}</span>
      <div class="serap-operator-text">
        <span class="serap-operator-name" title="{{ $serapUser->name }}">{{ $serapUser->name }}</span>
        <span class="serap-operator-role">Akses {{ strtolower($serapUser->role) }}</span>
      </div>
      <form class="serap-logout nav-form" method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" aria-label="Keluar" title="Keluar">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h4.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H14M10 8l-4 4 4 4M6 12h9"/></svg>
        </button>
      </form>
    </div>
  </aside>
  @endauth
  <div class="workspace">
    @auth
    <nav class="serap-breadcrumb" aria-label="Jejak halaman">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 11 12 3.5 20.5 11M5.5 9.5V20h5v-6h3v6h5V9.5"/></svg>
      <ol>
        <li><span>Ruang kerja</span></li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg><span aria-current="page">{{ $serapPage }}</span></li>
      </ol>
    </nav>
    @endauth
    <main class="content" id="main" tabindex="-1">
      @if(session('status'))
        <div class="notice success" role="status" style="margin-bottom: 1rem;">
          <div><strong>Berhasil</strong><p>{{ session('status') }}</p></div>
        </div>
      @endif

      @if($errors->any())
        <div class="notice error" role="alert" style="margin-bottom: 1rem;">
          <div>
            <strong>Terdapat kesalahan</strong>
            <ul style="margin: .35rem 0 0; padding-left: 1.2rem;">
              @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
              @endforeach
            </ul>
          </div>
        </div>
      @endif

      @yield('content')
    </main>
  </div>
</div>
</body>
</html>

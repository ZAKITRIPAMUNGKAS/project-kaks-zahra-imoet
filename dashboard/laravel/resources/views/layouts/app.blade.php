<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light">
<title>@yield('title', 'Serap — Pantau sisa anggaran')</title>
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
<link rel="stylesheet" href="{{ asset('css/midnight.css') }}?v={{ filemtime(public_path('css/midnight.css')) }}">
<link rel="stylesheet" href="{{ asset('css/serap-shell.css') }}?v={{ filemtime(public_path('css/serap-shell.css')) }}">
<link rel="stylesheet" href="{{ asset('css/serap-motion.css') }}?v={{ filemtime(public_path('css/serap-motion.css')) }}">
<style>
  .input, select.input, textarea.input { width: 100%; padding: .55rem .75rem; border: 1px solid var(--border); border-radius: var(--r-sm); font: inherit; background: var(--white); color: var(--text); }
  textarea.input { font-family: var(--mono); font-size: var(--fs-sm); }
  .field-label { display: block; font-size: var(--fs-sm); font-weight: 600; margin-bottom: .35rem; }
  .stack { display: flex; flex-direction: column; gap: 1rem; }
  .row-actions { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
</style>
</head>
<body class="@auth serap-shell @endauth">
<a class="skip-link" href="#main">Lewati ke konten</a>
<div class="app">
  @auth
  <aside class="serap-sidebar" aria-label="Navigasi Serap">
    <button type="button" class="serap-nav-toggle" aria-label="Menu navigasi" aria-controls="serap-navigation" aria-expanded="false" hidden>
      <x-icon name="menu" />
    </button>
    <a class="serap-sidebar-brand" href="{{ route('dashboard') }}">
      <img class="serap-logo" src="{{ asset('images/serap/serap-logo-light.png') }}" width="600" height="148" alt="Serap">
      <span class="serap-tagline">Pantau sisa anggaran</span>
    </a>

    <nav id="serap-navigation" class="serap-nav" aria-label="Navigasi utama">
      <div class="serap-nav-group">
        <p class="serap-nav-heading">Ruang kerja</p>
        <div class="serap-nav-list">
          <a class="serap-nav-link" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
            <x-icon name="layout-grid" />
            <span>Ringkasan</span>
          </a>
          <a class="serap-nav-link" href="{{ route('data-saldo') }}" @if(request()->routeIs('data-saldo', 'balances.detail')) aria-current="page" @endif>
            <x-icon name="table-2" />
            <span>Data saldo</span>
          </a>
          <a class="serap-nav-link" href="{{ route('history') }}" @if(request()->routeIs('history')) aria-current="page" @endif>
            <x-icon name="history" />
            <span>Riwayat</span>
          </a>
          <a class="serap-nav-link" href="{{ route('presentation') }}" @if(request()->routeIs('presentation*')) aria-current="page" @endif>
            <x-icon name="presentation" />
            <span>Presentasi</span>
          </a>
          @if(auth()->user()->isAdmin())
          <a class="serap-nav-link" href="{{ route('import.efs') }}" @if(request()->routeIs('import.*')) aria-current="page" @endif>
            <x-icon name="upload" />
            <span>Impor data</span>
          </a>
          @endif
        </div>
      </div>

      @if(auth()->user()->isAdmin())
      <div class="serap-nav-group">
        <p class="serap-nav-heading">Pengaturan</p>
        <div class="serap-nav-list">
          <a class="serap-nav-link" href="{{ route('mapping.index') }}" @if(request()->routeIs('mapping.*')) aria-current="page" @endif>
            <x-icon name="settings" />
            <span>Parameter</span>
          </a>
          <a class="serap-nav-link" href="{{ route('users.index') }}" @if(request()->routeIs('users.*')) aria-current="page" @endif>
            <x-icon name="shield-check" />
            <span>Akses &amp; peran</span>
          </a>
          <a class="serap-nav-link" href="{{ route('groups.index') }}" @if(request()->routeIs('groups.*')) aria-current="page" @endif>
            <x-icon name="layers" />
            <span>Grup anggaran</span>
          </a>
          <a class="serap-nav-link" href="{{ route('activity.index') }}" @if(request()->routeIs('activity.*')) aria-current="page" @endif>
            <x-icon name="clipboard-list" />
            <span>Log aktivitas</span>
          </a>
        </div>
      </div>
      @endif
    </nav>

    <div class="serap-operator">
      <span class="serap-avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
      <div class="serap-operator-text">
        <strong class="serap-operator-name" title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</strong>
        <span class="serap-operator-role">{{ ucfirst(auth()->user()->role) }}</span>
      </div>
      <form class="serap-logout" method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" title="Keluar" aria-label="Keluar">
          <x-icon name="log-out" />
        </button>
      </form>
    </div>
  </aside>

  @php
    $settingsActive = request()->routeIs('mapping.*', 'users.*', 'groups.*', 'activity.*', 'presentation*');
  @endphp
  <nav class="serap-tabbar" aria-label="Navigasi cepat">
    <a class="serap-tab" href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
      <x-icon name="layout-grid" /><span>Ringkasan</span>
    </a>
    <a class="serap-tab" href="{{ route('data-saldo') }}" @if(request()->routeIs('data-saldo', 'balances.detail')) aria-current="page" @endif>
      <x-icon name="table-2" /><span>Data saldo</span>
    </a>
    <a class="serap-tab" href="{{ route('history') }}" @if(request()->routeIs('history')) aria-current="page" @endif>
      <x-icon name="history" /><span>Riwayat</span>
    </a>
    @if(auth()->user()->isAdmin())
      <a class="serap-tab" href="{{ route('import.efs') }}" @if(request()->routeIs('import.*')) aria-current="page" @endif>
        <x-icon name="upload" /><span>Impor</span>
      </a>
      <button type="button" class="serap-tab" id="serap-more-toggle" aria-controls="serap-more" aria-expanded="false" @if($settingsActive) data-current="true" @endif>
        <x-icon name="ellipsis" /><span>Lainnya</span>
      </button>
    @else
      <a class="serap-tab" href="{{ route('presentation') }}" @if(request()->routeIs('presentation*')) aria-current="page" @endif>
        <x-icon name="presentation" /><span>Presentasi</span>
      </a>
    @endif
  </nav>
  @if(auth()->user()->isAdmin())
    <div class="serap-more" id="serap-more" hidden>
      <div class="serap-more-backdrop" data-more-close></div>
      <div class="serap-more-sheet" role="dialog" aria-modal="true" aria-labelledby="serap-more-title">
        <div class="serap-more-head">
          <p id="serap-more-title">Lainnya</p>
          <button type="button" class="serap-more-close" data-more-close aria-label="Tutup">&times;</button>
        </div>
        <a class="serap-more-link" href="{{ route('presentation') }}" @if(request()->routeIs('presentation*')) aria-current="page" @endif><x-icon name="presentation" /><span>Ekspor presentasi</span><x-icon name="chevron-right" /></a>
        <a class="serap-more-link" href="{{ route('mapping.index') }}" @if(request()->routeIs('mapping.*')) aria-current="page" @endif><x-icon name="settings" /><span>Parameter</span><x-icon name="chevron-right" /></a>
        <a class="serap-more-link" href="{{ route('users.index') }}" @if(request()->routeIs('users.*')) aria-current="page" @endif><x-icon name="shield-check" /><span>Akses &amp; peran</span><x-icon name="chevron-right" /></a>
        <a class="serap-more-link" href="{{ route('groups.index') }}" @if(request()->routeIs('groups.*')) aria-current="page" @endif><x-icon name="layers" /><span>Grup anggaran</span><x-icon name="chevron-right" /></a>
        <a class="serap-more-link" href="{{ route('activity.index') }}" @if(request()->routeIs('activity.*')) aria-current="page" @endif><x-icon name="clipboard-list" /><span>Log aktivitas</span><x-icon name="chevron-right" /></a>
      </div>
    </div>
  @endif
  @endauth

  <div class="workspace">
    @auth
    <nav class="serap-breadcrumb" aria-label="Lokasi halaman">
      <x-icon name="house" />
      <ol>
        <li><a href="{{ route('dashboard') }}" style="color: inherit; text-decoration: none;">Ruang kerja</a></li>
        <li>
          <x-icon name="chevron-right" />
          <span aria-current="page">@yield('crumb', 'Ringkasan')</span>
        </li>
      </ol>
      <div class="serap-topbar-tools">
        <a class="serap-topbar-history" href="{{ route('history') }}" title="Lihat penerbitan terbaru" aria-label="Lihat penerbitan terbaru">
          <x-icon name="bell" />
        </a>
        @if(config('app.demo_data'))
          <span class="serap-simulation">Data simulasi</span>
        @endif
        <div class="serap-topbar-user">
          <x-icon name="user-round" />
          <span class="sr-only">{{ auth()->user()->name }}</span>
        </div>
      </div>
    </nav>
    @endauth

    <main class="content" id="main" tabindex="-1">
      @if(session('status'))
        <div class="notice success" role="status" style="margin-bottom: 1rem;">
          <x-icon name="check" />
          <div><strong>Berhasil</strong><p>{{ session('status') }}</p></div>
        </div>
      @endif

      @if($errors->any())
        <div class="notice error" role="alert" style="margin-bottom: 1rem;">
          <x-icon name="triangle-alert" />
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
@auth
<script>
  const navToggle = document.querySelector('.serap-nav-toggle');
  const sidebar = navToggle.closest('.serap-sidebar');

  navToggle.hidden = false;
  navToggle.addEventListener('click', () => {
    navToggle.setAttribute('aria-expanded', navToggle.getAttribute('aria-expanded') === 'false');
  });
  sidebar.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && navToggle.offsetWidth > 0 && navToggle.getAttribute('aria-expanded') === 'true') {
      navToggle.setAttribute('aria-expanded', 'false');
      navToggle.focus();
    }
  });

  const moreToggle = document.getElementById('serap-more-toggle');
  const moreSheet = document.getElementById('serap-more');
  if (moreToggle && moreSheet) {
    const mobileNavigation = window.matchMedia('(max-width: 52rem)');
    const background = document.querySelectorAll('.serap-sidebar, .serap-tabbar, .workspace');
    const setMore = (open, restoreFocus = true) => {
      moreSheet.hidden = !open;
      moreToggle.setAttribute('aria-expanded', String(open));
      document.body.classList.toggle('serap-more-open', open);
      background.forEach((element) => { element.inert = open; });
      if (open) {
        moreSheet.querySelector('.serap-more-link')?.focus();
      } else if (restoreFocus) {
        moreToggle.focus();
      }
    };
    moreToggle.addEventListener('click', () => setMore(moreSheet.hidden));
    moreSheet.addEventListener('click', (event) => {
      if (event.target.closest('[data-more-close]')) {
        setMore(false);
      }
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !moreSheet.hidden) {
        setMore(false);
      }
    });
    mobileNavigation.addEventListener('change', (event) => {
      if (!event.matches && !moreSheet.hidden) {
        setMore(false, false);
      }
    });
  }
</script>
@endauth
<script>
  // Label each cell with its column header so tables can collapse into cards on narrow screens.
  for (const table of document.querySelectorAll('table.ledger-table:not(.keep-scroll)')) {
    const labels = [...table.querySelectorAll('thead th')].map((th) => th.textContent.trim());
    const rows = [...table.querySelectorAll('tbody tr')].map((row) => {
      let column = 0;
      return [...row.children].map((cell) => {
        const entry = { cell, column, span: cell.colSpan || 1 };
        column += entry.span;
        return entry;
      });
    });
    // Columns holding long text put their label above the value instead of beside it.
    const longColumns = new Set();
    for (const { cell, column, span } of rows.flat()) {
      if (span === 1 && cell.textContent.replace(/\s+/g, ' ').trim().length > 32) {
        longColumns.add(column);
      }
    }
    for (const { cell, column, span } of rows.flat()) {
      if (span > 1) {
        cell.classList.add('is-full');
        continue;
      }
      if (labels[column] && !cell.hasAttribute('data-label')) {
        cell.dataset.label = labels[column];
      }
      cell.classList.toggle('is-long', longColumns.has(column));
    }
    table.classList.add('is-stackable');
  }
</script>
<script>
  // Paint negative amounts red: "Rp −1.234,00", "−Rp 12 jt", "Rp -1.234".
  for (const amount of document.querySelectorAll('.numeric')) {
    if (!amount.closest('.serap-insight') && /(^|\s|Rp\s?)[−-]\s?(Rp\s?)?\d/.test(amount.textContent.trim())) {
      amount.classList.add('is-negative');
    }
  }
</script>
<div class="serap-progress" id="serap-progress" aria-hidden="true"></div>
<div class="serap-loader-pill" id="serap-loader" role="status" aria-live="polite" aria-hidden="true">
  <span class="serap-loader-spin" aria-hidden="true"></span>
  <span>Memuat data...</span>
</div>
<script>
(() => {
  const bar = document.getElementById('serap-progress');
  const pill = document.getElementById('serap-loader');
  const showLoad = () => {
    bar?.classList.add('is-active');
    pill?.classList.add('is-active');
    pill?.setAttribute('aria-hidden', 'false');
  };
  const hideLoad = () => {
    bar?.classList.remove('is-active');
    pill?.classList.remove('is-active');
    pill?.setAttribute('aria-hidden', 'true');
  };
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
    const href = a.getAttribute('href') || '';
    if (href.startsWith('#') || href.includes('/ekspor/')) return;
    if (a.origin === window.location.origin) showLoad();
  });
  document.addEventListener('submit', (e) => {
    if (!e.defaultPrevented) showLoad();
  });
  window.addEventListener('pageshow', hideLoad);

  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) return;
  const targets = document.querySelectorAll('.content .panel, .content .serap-insight, .content .serap-balance');
  const vh = window.innerHeight || 900;
  const io = new IntersectionObserver((entries) => {
    for (const entry of entries) {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible');
        io.unobserve(entry.target);
      }
    }
  }, { threshold: 0.08 });
  targets.forEach((el) => {
    const rect = el.getBoundingClientRect();
    if (rect.top < vh * 0.92) return;
    el.classList.add('reveal-on-scroll');
    io.observe(el);
  });
})();
</script>
</body>
</html>

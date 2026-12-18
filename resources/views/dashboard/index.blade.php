@extends('layouts.app')
@section('title', "Ringkasan Saldo {$category} — Serap")
@section('crumb', 'Ringkasan')

@section('content')
@php
  $periodLabel = static fn (string $period, string $format = 'F Y') => $period === 'initial'
    ? 'Rekap awal'
    : \Illuminate\Support\Carbon::createFromFormat('!Y-m', $period)->locale('id')->translatedFormat($format);
  $filters = array_filter(['q' => $search, 'source' => $source, 'freq' => $frequency === 'harian' ? 'harian' : ''], static fn (string $value) => $value !== '');
  $rupiah = static function (?string $amount): string {
    $formatted = \App\Support\Rupiah::format($amount);
    return str_ends_with($formatted, ',00') ? substr($formatted, 0, -3) : $formatted;
  };
  $dateLabel = static fn ($date, string $format = 'd F Y') => $date?->locale('id')->translatedFormat($format) ?? '—';
@endphp

<header class="page-head serap-head">
  <div>
    <div class="serap-title">
      <h1>Ringkasan saldo</h1>
      <button type="button" class="serap-copy" title="Salin tautan" aria-label="Salin tautan">
        <x-icon name="link-2" />
      </button>
      <span class="sr-only" id="serap-copy-status" role="status"></span>
    </div>
    <p>
      @if($snapshot)
        {{ $periodLabel($snapshot->period) }} · Versi {{ $snapshot->is_active ? 'terbit' : 'arsip' }} {{ $snapshot->versionLabel() }}
      @else
        Belum ada saldo yang diterbitkan untuk kategori {{ $categoryLabel($category) }}{{ $displayPeriod ? ' · '.$periodLabel($displayPeriod) : '' }}.
      @endif
    </p>
  </div>
  <div class="page-actions serap-controls">
    @if($periods->isNotEmpty())
      <form method="GET" action="{{ route('dashboard') }}" class="serap-select-form">
        <input type="hidden" name="category" value="{{ $category }}">
        @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label class="serap-select serap-select-period">
          <x-icon name="calendar-days" />
          <select name="period" onchange="this.form.submit()" aria-label="Pilih periode">
            @if($displayPeriod !== null && ! $periods->contains($displayPeriod))
              <option value="{{ $displayPeriod }}" selected>{{ $periodLabel($displayPeriod) }} (belum terbit)</option>
            @endif
            @foreach($periods as $p)
              <option value="{{ $p }}" @selected($displayPeriod === $p)>{{ $periodLabel($p) }}</option>
            @endforeach
          </select>
        </label>
        <noscript><button class="button secondary" type="submit">Pilih periode</button></noscript>
      </form>
    @endif
    @if($snapshot)
      <form method="GET" action="{{ route('dashboard') }}" class="serap-select-form">
        @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label class="serap-select serap-select-version">
          <select name="snapshot" onchange="this.form.submit()" aria-label="Pilih versi saldo">
            @foreach($versions as $version)
              <option value="{{ $version->id }}" @selected($version->id === $snapshot->id)>{{ $version->versionLabel() }} ({{ $version->is_active ? 'Terbit' : 'Arsip' }})</option>
            @endforeach
          </select>
        </label>
        <noscript><button class="button secondary" type="submit">Pilih versi</button></noscript>
      </form>
      <form method="GET" action="{{ route('dashboard') }}" class="serap-select-form">
        <input type="hidden" name="snapshot" value="{{ $snapshot->id }}">
        @foreach(\Illuminate\Support\Arr::except($filters, 'freq') as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <label class="serap-select serap-frequency">
          <select name="freq" onchange="this.form.submit()" aria-label="Frekuensi saldo">
            <option value="bulanan" @selected($frequency === 'bulanan')>Bulanan</option>
            <option value="harian" @selected($frequency === 'harian')>Per tanggal</option>
          </select>
        </label>
        <noscript><button class="button secondary" type="submit">Terapkan</button></noscript>
      </form>
      <div class="serap-export-group">
        <a class="serap-export" href="{{ route('export', $snapshot) }}">
          <x-icon name="download" />
          Ekspor Excel
        </a>
        <details class="serap-actions-menu">
          <summary aria-label="Opsi saldo tambahan"><x-icon name="ellipsis" /></summary>
          <div class="serap-actions-menu-list">
            <a href="{{ route('history', ['category' => $category]) }}">Riwayat penerbitan</a>
            <a href="#saldo-tanggal">Saldo per tanggal</a>
            <a href="#data-saldo">Rincian saldo</a>
            <a href="{{ route('presentation', ['kategori' => [$category]]) }}">Ekspor presentasi (PPT)</a>
          </div>
        </details>
      </div>
    @endif
  </div>
</header>

@if($snapshot && !$snapshot->is_active)
  <div class="notice info" style="margin-top: 1rem;">
    <x-icon name="history" />
    <div>
      <strong>Anda melihat versi lama.</strong>
      <p>Versi ini tersimpan di riwayat, tetapi bukan saldo aktif.</p>
    </div>
  </div>
@endif

@include('dashboard.overview')

@if($dailyRows->isNotEmpty())
<section id="saldo-tanggal" class="panel ledger" aria-labelledby="saldo-tanggal-title">
  <header class="section-head">
    <div>
      <h2 id="saldo-tanggal-title">Saldo per tanggal</h2>
      <p class="muted">
        @if($frequency === 'harian')
          Saldo {{ $categoryLabel($category) }} pada {{ $dailyRows->count() }} tanggal terbit terakhir.
        @else
          Saldo {{ $categoryLabel($category) }} setiap tanggal terbit pada {{ $periodLabel($snapshot->period) }}.
        @endif
        Tiap tanggal memakai versi terakhirnya.
      </p>
    </div>
    @if($frequency !== 'harian')
      <a class="button quiet" href="{{ route('dashboard', ['snapshot' => $snapshot->id, 'freq' => 'harian'] + \Illuminate\Support\Arr::except($filters, 'freq')) }}">Lihat tren per tanggal</a>
    @endif
  </header>
  <div class="table-scroller" tabindex="0" role="region" aria-label="Tabel saldo per tanggal">
    <table class="ledger-table daily-table">
      <thead>
        <tr>
          <th scope="col">Tanggal</th>
          <th scope="col">Versi</th>
          <th scope="col" class="numeric">Saldo</th>
          <th scope="col" class="numeric">Perubahan</th>
        </tr>
      </thead>
      <tbody>
        @foreach($dailyRows as $entry)
          @php
            $change = $entry['change'];
            $direction = $change === null ? null : bccomp($change, '0', 2);
            $changeClass = match ($direction) { null => '', -1 => 'is-down', 0 => 'is-flat', default => 'is-up' };
          @endphp
          <tr @if($entry['snapshot']->id === $snapshot->id) aria-current="true" @endif>
            <td><time datetime="{{ $entry['date']->toDateString() }}">{{ $dateLabel($entry['date']) }}</time></td>
            <td><a href="{{ route('dashboard', ['snapshot' => $entry['snapshot']->id] + $filters) }}">{{ $entry['snapshot']->versionLabel() }}</a>@if(! $entry['snapshot']->is_active) <span class="pill neutral">Arsip</span>@endif</td>
            <td class="numeric amount">{{ $rupiah($entry['balance']) }}</td>
            <td class="numeric daily-change {{ $changeClass }}">{{ $change === null ? '—' : ($direction > 0 ? '+' : '').$rupiah($change) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>
@endif

<section id="data-saldo" class="panel ledger" aria-labelledby="detail-title">
  <header class="section-head ledger-head">
    <div class="ledger-title">
      <h2 id="detail-title">Rincian saldo <span class="ledger-count">{{ number_format($rows->total(), 0, ',', '.') }} akun</span></h2>
      <p class="muted">Saldo terbit dan sumber setiap akun.</p>
    </div>
    <div class="ledger-tools">
    <a class="button quiet ledger-history" href="{{ route('history', ['category' => $category]) }}">
      <x-icon name="history" /> Lihat riwayat
    </a>
    <form method="GET" action="{{ route('dashboard') }}" class="filters">
      <input type="hidden" name="category" value="{{ $category }}">
      @if($snapshot)
        <input type="hidden" name="snapshot" value="{{ $snapshot->id }}">
      @elseif($displayPeriod)
        <input type="hidden" name="period" value="{{ $displayPeriod }}">
      @endif
      @if($source !== '')<input type="hidden" name="source" value="{{ $source }}">@endif
      <label class="search">
        <x-icon name="search" />
        <span class="sr-only">Cari Task, SL, atau Nama SL</span>
        <input type="search" name="q" value="{{ $search }}" placeholder="Cari akun">
      </label>
    </form>
    </div>
  </header>

  <div class="table-scroller" id="balance-table" tabindex="0" role="region" aria-label="Tabel rincian saldo">
    <table class="ledger-table saldo-table">
      <colgroup>
        <col class="col-task">
        <col class="col-sl">
        <col>
        <col class="col-go">
      </colgroup>
      <thead>
        <tr>
          <th scope="col">Task</th>
          <th scope="col">SL</th>
          <th scope="col">Nama SL</th>
          <th scope="col"><span class="sr-only">Buka</span></th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $row)
          <tr>
            <td><span class="task-badge">{{ $row->efs_task_number ?: '—' }}</span></td>
            <td class="sl-code">{{ $row->rekap_code }}</td>
            <td class="account-name">
              <a href="{{ route('balances.detail', ['snapshot' => $snapshot, 'row' => $row->id]) }}">{{ $row->account_name }}</a>
            </td>
            <td class="row-go"><x-icon name="chevron-right" /></td>
          </tr>
        @empty
          <tr>
            <td colspan="4" class="muted" style="text-align: center; padding: 2rem;">Tidak ada akun yang cocok atau belum ada saldo terbit.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <footer class="ledger-footer">
    <span class="muted">Menampilkan <strong>{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }}</strong> dari {{ $rows->total() }} akun</span>
    @if($rows->hasPages())
      <div class="ledger-pagination">
        {{ $rows->onEachSide(1)->links('vendor.pagination.serap', ['label' => 'Halaman rincian saldo']) }}
      </div>
    @endif
  </footer>
</section>
<script>
  document.querySelector('.serap-copy').addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const status = document.getElementById('serap-copy-status');
    try {
      await navigator.clipboard.writeText(window.location.href);
      status.textContent = button.title = 'Tautan disalin';
    } catch {
      status.textContent = button.title = 'Tautan gagal disalin';
    }
  });

  const trend = document.querySelector('.serap-trend');
  if (trend) {
    const tooltip = trend.querySelector('.serap-trend-tip');
    const balance = tooltip.querySelector('strong');
    const period = tooltip.querySelector('span');
    const currentBalance = balance.textContent;
    const currentPeriod = period.textContent;
    const currentPeriodClass = period.className;

    for (const point of trend.querySelectorAll('.serap-dot')) {
      const showPoint = () => {
        balance.textContent = point.dataset.balance;
        period.textContent = point.dataset.period;
        period.className = '';
      };
      const showCurrent = () => {
        balance.textContent = currentBalance;
        period.textContent = currentPeriod;
        period.className = currentPeriodClass;
      };
      point.addEventListener('pointerenter', showPoint);
      point.addEventListener('focus', showPoint);
      point.addEventListener('click', showPoint);
      point.addEventListener('pointerleave', () => {
        if (document.activeElement !== point) showCurrent();
      });
      point.addEventListener('blur', showCurrent);
    }
  }
</script>
@endsection

@extends('layouts.app')
@section('title', "Ringkasan Saldo {$category} — Serap")
@section('crumb', 'Ringkasan')

@section('content')
@php
  $totalRows = $snapshot?->rows->where('is_subtotal', false)->count() ?? 0;
  $periodLabel = static fn (string $period, string $format = 'F Y') => $period === 'initial'
    ? 'Rekap awal'
    : \Illuminate\Support\Carbon::createFromFormat('!Y-m', $period)->locale('id')->translatedFormat($format);
  $filters = array_filter(['q' => $search, 'source' => $source], static fn (string $value) => $value !== '');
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
        Belum ada saldo yang diterbitkan untuk kategori {{ $category }}{{ $displayPeriod ? ' · '.$periodLabel($displayPeriod) : '' }}.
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
      @if($snapshot->period !== 'initial')
        <label class="serap-select serap-frequency">
          <select aria-label="Frekuensi saldo">
            <option>Bulanan</option>
          </select>
        </label>
      @endif
      <div class="serap-export-group">
        <a class="serap-export" href="{{ route('export', $snapshot) }}">
          <x-icon name="download" />
          Ekspor Excel
        </a>
        <details class="serap-actions-menu">
          <summary aria-label="Opsi saldo tambahan"><x-icon name="ellipsis" /></summary>
          <div class="serap-actions-menu-list">
            <a href="{{ route('history', ['category' => $category]) }}">Riwayat penerbitan</a>
            <a href="#data-saldo">Rincian saldo</a>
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

<section id="data-saldo" class="panel ledger" aria-labelledby="detail-title">
  <header class="section-head">
    <div>
      <h2 id="detail-title">Rincian saldo</h2>
      <p class="muted">Saldo terbit dan sumber setiap akun.</p>
    </div>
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
        <span class="sr-only">Cari kode atau nama akun</span>
        <input type="search" name="q" value="{{ $search }}" placeholder="Cari akun">
      </label>
    </form>
  </header>

  <div class="table-scroller" id="balance-table" tabindex="0" role="region" aria-label="Tabel rincian saldo">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Kode</th>
          <th scope="col">Nama akun</th>
          <th scope="col" class="numeric">Saldo tersedia</th>
          <th scope="col">Sumber saldo</th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $row)
          @php
            $sourceLabel = match ($row->source) {
              'efs' => 'EFS setelah jurnal',
              'carried_forward' => 'Dibawa dari basis',
              default => 'Rekap awal',
            };
          @endphp
          <tr>
            <td class="account-code">{{ $row->rekap_code }}@if($row->efs_task_number && $row->efs_task_number !== $row->rekap_code) <span class="muted">({{ $row->efs_task_number }})</span>@endif</td>
            <td>
              <a href="{{ route('balances.detail', ['snapshot' => $snapshot, 'row' => $row->id]) }}">{{ $row->account_name }}</a>
              <span class="muted provenance-inline">{{ $sourceLabel }}</span>
            </td>
            <td class="numeric amount">{{ \App\Support\Rupiah::format($row->balance_after_journal) }}</td>
            <td class="provenance">{{ $sourceLabel }}</td>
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
    <span class="muted">{{ $rows->count() }} dari {{ $totalRows }} akun ditampilkan</span>
    <a class="button quiet" href="{{ route('history', ['category' => $category]) }}">
      Lihat riwayat <x-icon name="arrow-right" />
    </a>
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

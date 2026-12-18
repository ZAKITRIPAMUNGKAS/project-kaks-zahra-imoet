@extends('layouts.app')
@section('title', 'Data Saldo — Serap')
@section('crumb', 'Data saldo')

@section('content')
<header class="page-head serap-head">
  <div>
    <h1>Data saldo</h1>
    <p>Saldo terbit per akun untuk Beban Kantor (BK), Beban Teknologi dan Telekomunikasi (BT), dan Beban Lainnya (BL).</p>
  </div>
  <div class="page-actions serap-controls">
    <form method="GET" action="{{ route('data-saldo') }}" class="row-actions">
      <input type="hidden" name="category" value="{{ $category }}">
      <label class="search">
        <x-icon name="search" />
        <span class="sr-only">Cari kode atau nama akun</span>
        <input type="search" name="q" value="{{ $search }}" placeholder="Cari akun...">
      </label>
    </form>
    @if(auth()->user()->isAdmin())
      <a class="button primary" href="{{ route('import.efs') }}">
        <x-icon name="upload" />
        Impor data
      </a>
    @endif
  </div>
</header>

<nav class="row-actions" style="margin-bottom: 1rem;" aria-label="Filter kategori">
  @foreach(['ALL' => 'Semua', 'BK' => $categoryLabel('BK'), 'BT' => $categoryLabel('BT'), 'BL' => $categoryLabel('BL')] as $key => $label)
    <a class="button {{ $category === $key ? 'primary' : 'secondary' }}" href="{{ route('data-saldo', ['category' => $key, 'q' => $search]) }}" @if($category === $key) aria-current="true" @endif>
      {{ $label }} · {{ $counts[$key] ?? 0 }}
    </a>
  @endforeach
</nav>

@if(isset($groupRows) && $groupRows->isNotEmpty())
<section class="panel ledger" style="margin-bottom: 1.25rem;" aria-labelledby="group-summary-title">
  <header class="section-head">
    <div>
      <h2 id="group-summary-title">Ringkasan grup anggaran</h2>
      <p class="muted">Gabungan beberapa anggaran yang dijadikan satu grup.</p>
    </div>
  </header>
  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Kategori</th>
          <th scope="col">Nama beban</th>
          <th scope="col">Anggaran tergabung</th>
          <th scope="col" class="numeric">Total gabungan</th>
        </tr>
      </thead>
      <tbody>
        @foreach($groupRows as $gr)
          <tr>
            <td><strong>{{ $categoryLabel($gr['category']) }}</strong></td>
            <td><strong>{{ $gr['name'] }}</strong></td>
            <td>{{ implode(', ', $gr['rekap_codes']) }}</td>
            <td class="numeric amount">Rp {{ number_format((float) $gr['combined_balance'], 2, ',', '.') }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>
@endif

<section class="panel ledger" aria-labelledby="data-saldo-title">
  <header class="section-head">
    <div>
      <h2 id="data-saldo-title">Daftar akun terbit</h2>
      <p class="muted">Menampilkan {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} dari {{ $rows->total() }} akun.</p>
    </div>
  </header>

  @if($rows->isNotEmpty())
  <p class="account-table-hint">Geser tabel untuk melihat kategori, sumber saldo, dan versi.</p>
  <div class="table-scroller" tabindex="0" role="region" aria-label="Tabel daftar akun terbit">
    <table class="ledger-table account-table">
      <thead>
        <tr>
          <th scope="col">Kode</th>
          <th scope="col">Nama akun</th>
          <th scope="col" class="numeric">Saldo tersedia</th>
          <th scope="col">Kategori</th>
          <th scope="col">Sumber saldo</th>
          <th scope="col">Versi</th>
        </tr>
      </thead>
      <tbody>
        @foreach($rows as $row)
          <tr>
            <td class="account-code">{{ $row['rekap_code'] }}@if($row['efs_task_number'] && $row['efs_task_number'] !== $row['rekap_code']) <span class="muted">({{ $row['efs_task_number'] }})</span>@endif</td>
            <td>{{ $row['account_name'] }}</td>
            <td class="numeric amount">Rp {{ number_format((float) $row['balance_after_journal'], 2, ',', '.') }}</td>
            <td><strong>{{ $categoryLabel($row['category']) }}</strong></td>
            <td class="provenance">
              @if($row['source'] === 'efs')
                EFS setelah jurnal
              @elseif($row['source'] === 'carried_forward')
                Dibawa dari basis
              @else
                Rekap awal
              @endif
            </td>
            <td>
              <a class="button quiet" href="{{ route('dashboard', ['snapshot' => $row['snapshot_id']]) }}">{{ $row['version'] }}</a>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @else
    <div class="empty"><p>Belum ada data saldo terbit yang cocok.</p></div>
  @endif
  @if($rows->hasPages())
    <div class="ledger-pagination">
      {{ $rows->onEachSide(0)->links('vendor.pagination.serap', ['label' => 'Halaman data saldo']) }}
    </div>
  @endif
</section>
@endsection

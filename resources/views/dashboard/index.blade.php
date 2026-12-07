@extends('layouts.app')
@section('title', "Ringkasan Saldo {$category} — Saldo SSE")

@section('content')
<header class="page-head">
  <div>
    <h1>Ringkasan saldo</h1>
    <p class="muted">
      @if($snapshot)
        Periode {{ $snapshot->period }} · {{ $snapshot->versionLabel() }}
        @if($snapshot->effective_on) · Efektif {{ $snapshot->effective_on->format('d M Y') }} @endif
      @else
        Belum ada saldo yang diterbitkan untuk kategori {{ $category }}.
      @endif
    </p>
  </div>
  <div class="page-actions">
    @if($periods->isNotEmpty())
      <form method="GET" action="{{ route('dashboard') }}" class="row-actions">
        <input type="hidden" name="category" value="{{ $category }}">
        <label class="field compact">
          <span>Periode</span>
          <select name="period" onchange="this.form.submit()">
            @foreach($periods as $p)
              <option value="{{ $p }}" @selected($snapshot && $snapshot->period === $p)>{{ $p }}</option>
            @endforeach
          </select>
        </label>
      </form>
    @endif
    @if($snapshot)
      <a class="button secondary" href="{{ route('export', $snapshot) }}">Ekspor Excel (.xlsx)</a>
    @endif
    @if(auth()->user()->isOperator())
      <a class="button primary" href="{{ route('import.efs', ['category' => $category]) }}">Impor EFS</a>
    @endif
  </div>
</header>

@if($snapshot && !$snapshot->is_active)
  <div class="notice info" style="margin-bottom: 1rem;">
    <div>
      <strong>Anda melihat versi lama ({{ $snapshot->versionLabel() }}).</strong>
      <p>Versi ini tersimpan di riwayat, tetapi bukan versi aktif untuk periode {{ $snapshot->period }}.</p>
    </div>
  </div>
@endif

@include('dashboard.overview')

<section class="panel ledger" id="data-saldo">
  <header class="section-head">
    <div>
      <h2>Rincian saldo</h2>
      <p class="muted">Saldo sebelum dan sesudah jurnal beserta sumber setiap akun.</p>
    </div>
    <form method="GET" action="{{ route('dashboard') }}" class="filters row-actions">
      <input type="hidden" name="category" value="{{ $category }}">
      @if($snapshot)<input type="hidden" name="snapshot" value="{{ $snapshot->id }}">@endif
      <input class="input" type="search" name="q" value="{{ $search }}" aria-label="Cari kode atau nama akun" placeholder="Cari kode atau nama akun…" style="width: 240px;">
      <select class="input" name="source" aria-label="Sumber saldo" style="width: auto;">
        <option value="">Semua sumber</option>
        <option value="efs" @selected($source === 'efs')>EFS</option>
        <option value="rekap" @selected($source === 'rekap')>Rekap awal</option>
        <option value="carried_forward" @selected($source === 'carried_forward')>Dibawa dari basis</option>
      </select>
      <button class="button secondary" type="submit">Cari</button>
    </form>
  </header>

  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Kode Rekap</th>
          <th scope="col">Task Number EFS</th>
          <th scope="col">Nama Akun</th>
          <th scope="col" class="numeric">Sebelum Jurnal</th>
          <th scope="col" class="numeric">Saldo Tersedia</th>
          <th scope="col">Sumber</th>
        </tr>
      </thead>
      <tbody>
        @forelse($rows as $row)
          <tr>
            <td><code>{{ $row->rekap_code }}</code></td>
            <td><code>{{ $row->efs_task_number ?? '—' }}</code></td>
            <td><a href="{{ route('balances.detail', ['snapshot' => $snapshot, 'row' => $row->id]) }}">{{ $row->account_name }}</a></td>
            <td class="numeric">
              {{ \App\Support\Rupiah::format($row->balance_before_journal) }}
            </td>
            <td class="numeric">{{ \App\Support\Rupiah::format($row->balance_after_journal) }}</td>
            <td>
              @if($row->source === 'efs')
                <span class="pill success">EFS</span>
              @elseif($row->source === 'carried_forward')
                <span class="pill warning">Dibawa dari basis</span>
              @else
                <span class="pill neutral">Rekap awal</span>
              @endif
              @if($row->origin_period)<small>{{ $row->origin_period === 'initial' ? 'Saldo awal' : $row->origin_period }}</small>@endif
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="6" class="muted" style="text-align: center; padding: 2rem;">Tidak ada baris saldo untuk ditampilkan.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>
@endsection

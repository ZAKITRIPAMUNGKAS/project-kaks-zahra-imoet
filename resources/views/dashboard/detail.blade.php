@extends('layouts.app')
@section('title', $account->account_name . ' — Serap')

@section('crumb', 'Detail akun')

@section('content')
<header class="page-head">
  <div>
    <h1>{{ $account->account_name }}</h1>
    <p class="muted">{{ $categoryLabel($snapshot->category) }} · Kode rekap {{ $account->rekap_code }}@if($account->efs_task_number) · Task Number {{ $account->efs_task_number }}@endif</p>
    @if($account->efs_task_name && $account->efs_task_name !== $account->account_name)
      <p class="muted">Nama task EFS: {{ $account->efs_task_name }}</p>
    @endif
  </div>
  <div class="page-actions">
    <a class="button secondary" href="{{ route('dashboard', ['snapshot' => $snapshot->id]) }}">Kembali ke saldo versi ini</a>
  </div>
</header>

<div class="bento">
  <section class="panel balance-summary" aria-labelledby="saldo-akun">
    <header class="card-head"><h2 id="saldo-akun">Saldo tersedia</h2></header>
    <p class="summary-amount numeric">{{ \App\Support\Rupiah::format($account->balance_after_journal) }}</p>
    @if($account->balance_before_journal !== null)
      <p>Saldo sebelum jurnal: <strong class="numeric">{{ \App\Support\Rupiah::format($account->balance_before_journal) }}</strong></p>
    @endif
  </section>
  <section class="panel" aria-labelledby="sumber-akun">
    <header class="card-head"><h2 id="sumber-akun">Sumber saldo</h2></header>
    <dl class="compare-list">
      <div class="compare-row"><dt>Sumber</dt><dd>{{ match ($account->source) { 'efs' => 'EFS setelah jurnal', 'carried_forward' => 'Dibawa dari basis', default => 'Rekap awal' } }}</dd></div>
      @if($account->originSnapshot && $account->origin_snapshot_id !== $snapshot->id)
        <div class="compare-row"><dt>Asal saldo yang dibawa</dt><dd><a href="{{ route('dashboard', ['snapshot' => $account->origin_snapshot_id]) }}">{{ $account->origin_period === 'initial' ? 'Rekap awal' : $account->origin_period }} · {{ $account->originSnapshot->versionLabel() }}</a></dd></div>
        <div class="compare-row"><dt>Berkas asal</dt><dd>{{ $account->originSnapshot->source_filename }}</dd></div>
      @endif
      <div class="compare-row"><dt>Periode dan versi</dt><dd>{{ $snapshot->period === 'initial' ? 'Rekap awal' : $snapshot->period }} · {{ $snapshot->versionLabel() }}</dd></div>
      <div class="compare-row"><dt>Tanggal efektif versi</dt><dd>{{ $snapshot->effective_on?->format('d/m/Y') ?? '—' }}</dd></div>
      <div class="compare-row"><dt>Berkas versi</dt><dd>{{ $snapshot->source_filename }}</dd></div>
      <div class="compare-row"><dt>Diterbitkan oleh</dt><dd>{{ $snapshot->publisher->name }}</dd></div>
    </dl>
  </section>
</div>

<div class="account-breakdown">
  @php $components = collect($account->metrics ?? [])->except('Alokasi'); @endphp
  @if($components->isNotEmpty())
    <section class="panel" aria-labelledby="komponen-efs">
      <header class="card-head"><h2 id="komponen-efs">Komponen EFS</h2></header>
      <dl class="compare-list">
        @foreach($components as $label => $amount)
          <div class="compare-row"><dt>{{ $label }}</dt><dd class="numeric">{{ \App\Support\Rupiah::format($amount) }}</dd></div>
        @endforeach
      </dl>
    </section>
  @endif

  <section class="panel ledger" aria-labelledby="riwayat-akun">
    <header class="section-head"><div><h2 id="riwayat-akun">Riwayat saldo akun</h2><p class="muted">Versi terbit untuk kode {{ $account->rekap_code }} di kategori {{ $categoryLabel($snapshot->category) }}.</p></div></header>
    <div class="table-scroller" tabindex="0" aria-label="Riwayat saldo akun">
      <table class="ledger-table">
        <thead><tr><th scope="col">Periode</th><th scope="col">Versi</th><th scope="col" class="numeric">Saldo tersedia</th><th scope="col">Status</th></tr></thead>
        <tbody>
          @foreach($history as $entry)
            <tr>
              <td>{{ $entry->snapshot->period === 'initial' ? 'Rekap awal' : $entry->snapshot->period }}</td>
              <td><a href="{{ route('balances.detail', ['snapshot' => $entry->snapshot_id, 'row' => $entry->id]) }}" @if($entry->id === $account->id) aria-current="page" @endif>{{ $entry->snapshot->versionLabel() }}</a></td>
              <td class="numeric">{{ \App\Support\Rupiah::format($entry->balance_after_journal) }}</td>
              <td><span class="pill {{ $entry->snapshot->is_active ? 'success' : 'neutral' }}">{{ $entry->snapshot->is_active ? 'Aktif pada periode' : 'Tersimpan' }}</span></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    {{ $history->links() }}
  </section>
</div>
@endsection

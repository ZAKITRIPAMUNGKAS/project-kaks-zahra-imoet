@extends('layouts.app')
@section('title', "Tinjau Saldo {$draft->category} — Saldo SSE")
@section('crumb', 'Tinjau saldo')

@section('content')
@php
  $rec = $draft->reconciliation ?? [];
  $hasDiff = (bool) ($rec['has_hierarchy_difference'] ?? false);
  $totalPublished = $rec['total_published'] ?? ($rec['total_detail_after'] ?? '0.00');
  $efsCount = collect($draft->preview_rows ?? [])->where('source', 'efs')->count();
  $carriedCount = collect($draft->preview_rows ?? [])->where('source', 'carried_forward')->count();
@endphp

<section class="workflow" aria-label="Alur impor saldo">
  <header class="page-head">
    <div>
      <h1>Tinjau saldo {{ $draft->category }}</h1>
      <p class="muted">
        {{ $draft->period }}
        @if($draft->effective_on) · Tanggal efektif {{ $draft->effective_on->format('d M Y') }} @endif
      </p>
    </div>
    <div class="page-actions">
      @if($draft->status === 'published')
        <span class="pill success">Sudah diterbitkan</span>
      @elseif(!empty($draft->blocking_errors))
        <span class="pill error">Terblokir ({{ count($draft->blocking_errors) }})</span>
      @else
        <span class="pill neutral">Draf · #{{ $draft->id }}</span>
      @endif
    </div>
  </header>

  <ol class="stepper" aria-label="Tahap impor">
    <li data-state="done"><span class="step-index">1</span><span>Unggah</span></li>
    <li data-state="done"><span class="step-index">2</span><span>Pemetaan</span></li>
    <li @if($draft->status !== 'published') aria-current="step" @else data-state="done" @endif><span class="step-index">3</span><span>Tinjau</span></li>
    <li @if($draft->status === 'published') aria-current="step" @else data-state="upcoming" @endif><span class="step-index">4</span><span>Terbitkan</span></li>
  </ol>

  @if(!empty($draft->blocking_errors))
    <div class="notice error" role="alert" style="margin-bottom: 1rem;">
      <x-icon name="triangle-alert" />
      <div>
        <strong>Penerbitan diblokir karena kesalahan berikut:</strong>
        <ul style="margin: .5rem 0 0; padding-left: 1.25rem;">
          @foreach($draft->blocking_errors as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </div>
    </div>
  @endif

  <div class="bento review-body">
    <section class="balance-hero" aria-labelledby="review-balance-title">
      <h2 class="hero-label" id="review-balance-title">Saldo yang akan diterbitkan</h2>
      <p class="hero-amount numeric">Rp {{ number_format((float) $totalPublished, 0, ',', '.') }}</p>
      <p class="hero-meta">Jumlah rincian {{ $draft->category }} setelah jurnal</p>
      <p class="hero-detail">
        <x-icon name="file-text" />
        {{ $efsCount }} saldo diperbarui · {{ $carriedCount }} dibawa dari basis
      </p>
    </section>

    <section class="panel reconcile-panel" aria-labelledby="compare-title">
      @if(!empty($rec['parents']))
        @php($firstParent = $rec['parents'][0])
        <h2 id="compare-title">Rekonsiliasi <span class="muted">· Induk {{ $firstParent['task_number'] }}</span></h2>
        <dl class="compare-list">
          <div class="compare-row"><dt>Saldo induk</dt><dd class="numeric">Rp {{ number_format((float) $firstParent['parent_after'], 0, ',', '.') }}</dd></div>
          <div class="compare-row"><dt>Jumlah rincian</dt><dd class="numeric">Rp {{ number_format((float) $firstParent['detail_sum_after'], 0, ',', '.') }}</dd></div>
          <div class="compare-row difference"><dt>Selisih</dt><dd class="numeric">Rp {{ number_format((float) $firstParent['difference_after'], 0, ',', '.') }}</dd></div>
        </dl>
        <p class="muted formula">Jumlah rincian dikurangi saldo induk.</p>
      @else
        <h2 id="compare-title">Rekonsiliasi</h2>
        <dl class="compare-list">
          <div class="compare-row"><dt>Jumlah baris</dt><dd class="numeric">{{ count($draft->preview_rows ?? []) }}</dd></div>
          <div class="compare-row"><dt>Total rincian</dt><dd class="numeric">Rp {{ number_format((float) $totalPublished, 0, ',', '.') }}</dd></div>
        </dl>
        <p class="muted formula">Tidak ada baris induk pada berkas ini.</p>
      @endif
    </section>
  </div>

  @if($hasDiff)
    <div class="notice warning" style="margin-top: 1rem;">
      <x-icon name="triangle-alert" />
      <div>
        <strong>Saldo induk dan rincian tidak sama.</strong>
        <p>Saldo terbit memakai jumlah rincian. Nilai induk tetap tercatat sebagai pembanding dan tidak ikut dijumlahkan.</p>
      </div>
    </div>
  @endif

  @if($draft->canPublish())
    <form method="POST" action="{{ route('import.publish', $draft) }}">
      @csrf
      @if($hasDiff)
        <section class="panel review-control" aria-labelledby="control-title" style="margin-top: 1rem;">
          <div>
            <h2 id="control-title">Pengakuan selisih</h2>
            <p class="muted" id="ack-note">Pengakuan dicatat bersama akun admin dan waktu penerbitan.</p>
          </div>
          <label class="check-row">
            <input id="acknowledge" type="checkbox" name="acknowledge_differences" value="1" required aria-describedby="ack-note"
              onchange="document.getElementById('publish-btn').disabled = !this.checked;">
            <span>Saya sudah memeriksa dan memahami selisih ini.</span>
          </label>
        </section>
      @endif

      <footer class="action-bar" style="margin-top: 1rem;">
        <a class="button secondary" href="{{ route('import.efs', ['category' => $draft->category]) }}">
          <x-icon name="arrow-left" />Kembali
        </a>
        <div class="publish-guard">
          @if($hasDiff)
            <p class="muted">Centang pengakuan untuk melanjutkan.</p>
          @endif
          <button type="submit" id="publish-btn" class="button primary" @if($hasDiff) disabled @endif>
            Terbitkan saldo <x-icon name="arrow-right" />
          </button>
        </div>
      </footer>
    </form>
  @endif

  <section class="panel ledger" style="margin-top: 1.25rem;">
    <header class="section-head">
      <div><h2>Pratinjau baris saldo</h2><p class="muted">Kode, nilai sebelum/sesudah jurnal, dan sumber setiap akun.</p></div>
    </header>
    <div class="table-scroller" tabindex="0">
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
          @forelse($draft->preview_rows ?? [] as $row)
            <tr>
              <td class="account-code">{{ $row['rekap_code'] }}@if(!empty($row['efs_task_number']) && $row['efs_task_number'] !== $row['rekap_code']) <span class="muted">({{ $row['efs_task_number'] }})</span>@endif</td>
              <td>{{ $row['account_name'] }}</td>
              <td class="numeric amount">Rp {{ number_format((float) $row['balance_after_journal'], 0, ',', '.') }}</td>
              <td class="provenance">
                @if($row['source'] === 'efs')
                  EFS setelah jurnal
                @elseif($row['source'] === 'carried_forward')
                  Dibawa dari basis
                @else
                  Rekap awal
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="4" class="muted" style="text-align: center; padding: 1.5rem;">Tidak ada baris pratinjau.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
</section>
@endsection

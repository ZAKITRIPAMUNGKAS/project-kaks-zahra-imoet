@extends('layouts.app')
@section('title', "Tinjau Draf {$draft->category} — Saldo SSE")

@section('content')
@php
  $recon = $draft->reconciliation ?? [];
  $blockingErrors = $draft->blocking_errors ?? [];
  $previewRows = $draft->preview_rows ?? [];
  $parents = $recon['parents'] ?? [];
  $hasDiff = (bool) ($recon['has_hierarchy_difference'] ?? false);
  $sourceLabels = ['efs' => 'EFS', 'rekap' => 'Rekap', 'carried_forward' => 'Dibawa dari basis'];
@endphp
<header class="page-head">
  <div>
    <h1>Tinjau draf {{ $draft->kind === 'efs' ? 'EFS' : 'rekap' }} {{ $draft->category }}</h1>
    <p class="muted">
      Periode {{ $draft->period }}
      @if($draft->effective_on) · Efektif {{ $draft->effective_on->format('d M Y') }} @endif
      · {{ $draft->source_filename }}
      · Dibuat oleh {{ $draft->creator?->name ?? '—' }}
    </p>
  </div>
  <div class="page-actions">
    @if($draft->status === 'published')
      <span class="pill neutral">Diterbitkan</span>
    @elseif($draft->status === 'blocked' || !empty($blockingErrors))
      <span class="pill error">Terblokir</span>
    @else
      <span class="pill success">Siap diterbitkan</span>
    @endif
    <a class="button secondary" href="{{ $draft->kind === 'efs' ? route('import.efs', ['category' => $draft->category]) : route('import.rekap', ['category' => $draft->category]) }}">Kembali</a>
  </div>
</header>

@if(!empty($blockingErrors))
  <div class="notice error" role="alert" style="margin-bottom: 1rem;">
    <div>
      <strong>Draf tidak dapat diterbitkan ({{ count($blockingErrors) }} kesalahan)</strong>
      <ul style="margin: .35rem 0 0; padding-left: 1.2rem;">
        @foreach($blockingErrors as $blockingError)
          <li>{{ is_array($blockingError) ? json_encode($blockingError, JSON_UNESCAPED_UNICODE) : $blockingError }}</li>
        @endforeach
      </ul>
    </div>
  </div>
@endif

<section class="panel" style="margin-bottom: 1rem;">
  <header class="section-head"><h2>Ringkasan &amp; rekonsiliasi</h2></header>
  <dl class="stack" style="margin: 0;">
    <div class="row-actions"><dt class="muted">Pemetaan</dt><dd style="margin:0;">{{ $draft->mappingVersion ? 'v' . $draft->mappingVersion->version_number : '—' }}</dd></div>
    <div class="row-actions"><dt class="muted">Basis snapshot</dt><dd style="margin:0;">{{ $draft->basisSnapshot ? $draft->basisSnapshot->period . ' · ' . $draft->basisSnapshot->versionLabel() : 'Tidak ada' }}</dd></div>
    @if(isset($recon['total_published']))
      <div class="row-actions"><dt class="muted">Total saldo diterbitkan</dt><dd class="numeric" style="margin:0;">{{ $recon['total_published'] }}</dd></div>
    @endif
    <div class="row-actions"><dt class="muted">Total rincian (setelah jurnal)</dt><dd class="numeric" style="margin:0;">{{ $recon['total_detail_after'] ?? '—' }}</dd></div>
    <div class="row-actions"><dt class="muted">Total induk (setelah jurnal)</dt><dd class="numeric" style="margin:0;">{{ $recon['total_parent_after'] ?? '—' }}</dd></div>
    <div class="row-actions"><dt class="muted">Selisih rincian − induk</dt><dd class="numeric" style="margin:0;">{{ $recon['difference_after'] ?? '—' }}</dd></div>
  </dl>
</section>

@if($hasDiff)
  <div class="notice warning" style="margin-bottom: 1rem;">
    <div>
      <strong>Terdapat selisih antara saldo induk dan jumlah rincian.</strong>
      <p>Tinjau tabel rekonsiliasi di bawah. Penerbitan memerlukan pengakuan selisih.</p>
    </div>
  </div>
@endif

@if(!empty($parents))
  <section class="panel ledger" style="margin-bottom: 1rem;">
    <header class="section-head"><h2>Rekonsiliasi induk ↔ rincian</h2></header>
    <div class="table-scroller" tabindex="0">
      <table class="ledger-table">
        <thead>
          <tr>
            <th scope="col">Task</th>
            <th scope="col">Nama</th>
            <th scope="col" class="numeric">Induk sebelum</th>
            <th scope="col" class="numeric">Σ rincian sebelum</th>
            <th scope="col" class="numeric">Selisih sebelum</th>
            <th scope="col" class="numeric">Induk sesudah</th>
            <th scope="col" class="numeric">Σ rincian sesudah</th>
            <th scope="col" class="numeric">Selisih sesudah</th>
            <th scope="col" class="numeric">Rincian</th>
          </tr>
        </thead>
        <tbody>
          @foreach($parents as $parent)
            <tr>
              <td>{{ $parent['task_number'] ?? '' }}</td>
              <td>{{ $parent['task_name'] ?? '' }}</td>
              <td class="numeric">{{ $parent['parent_before'] ?? '' }}</td>
              <td class="numeric">{{ $parent['detail_sum_before'] ?? '' }}</td>
              <td class="numeric">{{ $parent['difference_before'] ?? '' }}</td>
              <td class="numeric">{{ $parent['parent_after'] ?? '' }}</td>
              <td class="numeric">{{ $parent['detail_sum_after'] ?? '' }}</td>
              <td class="numeric">
                @if(bccomp((string) ($parent['difference_after'] ?? '0'), '0', 2) !== 0)
                  <span class="pill warning">{{ $parent['difference_after'] }}</span>
                @else
                  {{ $parent['difference_after'] ?? '' }}
                @endif
              </td>
              <td class="numeric">{{ $parent['detail_count'] ?? '' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
@endif

<section class="panel ledger" style="margin-bottom: 1rem;">
  <header class="section-head">
    <div>
      <h2>Pratinjau baris saldo</h2>
      <p class="muted">{{ count($previewRows) }} baris. Angka ditampilkan persis seperti tersimpan.</p>
    </div>
  </header>
  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Kode rekap</th>
          <th scope="col">Task EFS</th>
          <th scope="col">Nama akun</th>
          <th scope="col" class="numeric">Sebelum jurnal</th>
          <th scope="col" class="numeric">Setelah jurnal</th>
          <th scope="col">Sumber</th>
        </tr>
      </thead>
      <tbody>
        @forelse($previewRows as $row)
          <tr>
            <td>{{ $row['rekap_code'] ?? '' }}</td>
            <td>{{ $row['efs_task_number'] ?? '' }}</td>
            <td>{{ $row['account_name'] ?? '' }} @if(!empty($row['is_subtotal']))<span class="pill neutral">Subtotal</span>@endif</td>
            <td class="numeric">{{ $row['balance_before_journal'] ?? '—' }}</td>
            <td class="numeric">{{ $row['balance_after_journal'] ?? '—' }}</td>
            <td>{{ $sourceLabels[$row['source'] ?? ''] ?? ($row['source'] ?? '') }}</td>
          </tr>
        @empty
          <tr><td colspan="6" class="muted" style="text-align: center; padding: 2rem;">Tidak ada baris.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>

@if($draft->status !== 'published')
  <section class="panel">
    <header class="section-head"><h2>Terbitkan</h2></header>
    <form method="POST" action="{{ route('import.publish', $draft) }}" class="stack">
      @csrf
      @if($hasDiff)
        <label class="row-actions">
          <input type="checkbox" name="acknowledge_differences" value="1" @checked(old('acknowledge_differences')) @disabled(!$draft->canPublish())>
          <span>Saya mengetahui dan mengakui selisih antara saldo induk dan rincian.</span>
        </label>
      @endif
      <div class="row-actions">
        <button type="submit" class="button primary" @disabled(!$draft->canPublish())>Terbitkan saldo</button>
        @unless($draft->canPublish())
          <span class="muted">Perbaiki kesalahan pemblokir dan unggah ulang untuk menerbitkan.</span>
        @endunless
      </div>
    </form>
  </section>
  <details class="panel">
    <summary>Hapus draf</summary>
    <p>Draf {{ $draft->source_filename }} akan dihapus permanen. Versi terbit tidak berubah.</p>
    <form method="POST" action="{{ route('import.destroy', $draft) }}">
      @csrf
      @method('DELETE')
      <button class="button secondary" type="submit">Konfirmasi hapus draf</button>
    </form>
  </details>
@endif
@endsection

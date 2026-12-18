@extends('layouts.app')
@section('title', 'Impor EFS — Saldo SSE')
@section('crumb', 'Unggah sumber')

@section('content')
<section class="workflow" aria-label="Alur impor saldo">
  <header class="page-head">
    <div>
      <h1>Unggah sumber saldo</h1>
      <p class="muted">Siapkan draf tanpa mengubah saldo yang sudah diterbitkan.</p>
    </div>
    <div class="page-actions">
      <a class="button secondary" href="{{ route('import.rekap', ['category' => $category]) }}">Impor Rekap Awal (.xls/.xlsx)</a>
    </div>
  </header>

  <ol class="stepper" aria-label="Tahap impor">
    <li aria-current="step"><span class="step-index">1</span><span>Unggah</span></li>
    <li data-state="upcoming"><span class="step-index">2</span><span>Pemetaan</span></li>
    <li data-state="upcoming"><span class="step-index">3</span><span>Tinjau</span></li>
    <li data-state="upcoming"><span class="step-index">4</span><span>Terbitkan</span></li>
  </ol>

  <div class="split-layout">
    <form method="POST" action="{{ route('import.efs.store') }}" enctype="multipart/form-data" class="panel form-panel stack">
      @csrf
      <h2>Berkas EFS (.tsv)</h2>
      <div class="form-grid">
        <div>
          <label class="field-label" for="category">Kategori</label>
          <select class="input" id="category" name="category" required>
            @foreach(['BK', 'BT', 'BL'] as $cat)
              <option value="{{ $cat }}" @selected(old('category', $category) === $cat)>{{ $categoryLabel($cat) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="field-label" for="period">Periode (YYYY-MM)</label>
          <input class="input" id="period" type="text" name="period" value="{{ old('period', now()->format('Y-m')) }}" placeholder="2026-11" pattern="\d{4}-(0[1-9]|1[0-2])" required>
        </div>
        <div>
          <label class="field-label" for="effective_on">Tanggal efektif</label>
          <input class="input" id="effective_on" type="date" name="effective_on" value="{{ old('effective_on', now()->format('Y-m-d')) }}" required>
        </div>
      </div>
      <div>
        <label class="field-label" for="efs_file">Berkas EFS (.tsv / .txt)</label>
        <input class="input" id="efs_file" type="file" name="efs_file" accept=".tsv,.txt" required>
        <p class="muted" style="margin: .35rem 0 0; font-size: var(--fs-xs);">Mendukung UTF-16LE (BOM) dan UTF-8 (dengan/tanpa BOM). Maksimal 10 MB.</p>
      </div>
      <footer class="action-bar">
        <a class="button quiet" href="{{ route('dashboard', ['category' => $category]) }}">Kembali ke ringkasan</a>
        <button type="submit" class="button primary">
          Lanjut ke tinjauan <x-icon name="arrow-right" />
        </button>
      </footer>
    </form>

    <aside class="panel support-panel">
      <x-icon name="info" />
      <h2>Sumber dan cakupan</h2>
      <p>Satu ekspor EFS mencakup satu kategori. Baris induk dipakai sebagai pembanding dan tidak ikut dijumlahkan.</p>
      <dl class="compare-list">
        @foreach(['BK', 'BT', 'BL'] as $cat)
          @php($st = $states[$cat] ?? null)
          <div class="compare-row">
            <dt>{{ $categoryLabel($cat) }}</dt>
            <dd>
              @if($st?->activeMappingVersion)
                Pemetaan v{{ $st->activeMappingVersion->version_number }}
              @else
                <span class="pill neutral">Belum ada pemetaan</span>
              @endif
            </dd>
          </div>
        @endforeach
      </dl>
    </aside>
  </div>

  @if($drafts->isNotEmpty())
  <section class="panel ledger" style="margin-top: 1.5rem;">
    <header class="section-head">
      <div><h2>Draf EFS terbaru</h2><p class="muted">Klik "Tinjau" untuk membuka hasil validasi dan rekonsiliasi.</p></div>
    </header>
    <div class="table-scroller" tabindex="0">
      <table class="ledger-table">
        <thead>
          <tr>
            <th scope="col">ID</th>
            <th scope="col">Kategori</th>
            <th scope="col">Periode</th>
            <th scope="col">Berkas</th>
            <th scope="col">Status</th>
            <th scope="col">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @foreach($drafts as $d)
            <tr>
              <td class="account-code">#{{ $d->id }}</td>
              <td>{{ $categoryLabel($d->category) }}</td>
              <td>{{ $d->period }}</td>
              <td>{{ $d->source_filename }}</td>
              <td>
                @if($d->status === 'published')
                  <span class="pill success">Diterbitkan</span>
                @elseif($d->status === 'blocked')
                  <span class="pill error">Terblokir ({{ count($d->blocking_errors) }})</span>
                @else
                  <span class="pill neutral">Siap ditinjau</span>
                @endif
              </td>
              <td><a class="button quiet" href="{{ route('import.review', $d) }}">Tinjau</a></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
  @endif
</section>
@endsection

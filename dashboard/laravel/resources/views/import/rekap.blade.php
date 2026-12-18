@extends('layouts.app')
@section('title', 'Impor Rekap Awal — Saldo SSE')

@section('content')
<header class="page-head">
  <div>
    <h1>Impor rekap awal (.xls / .xlsx)</h1>
    <p class="muted">Unggah workbook rekap, pilih sheet secara eksplisit, lalu tentukan baris header dan kolom kode, nama, serta saldo.</p>
  </div>
  <div class="page-actions">
    <a class="button secondary" href="{{ route('import.efs', ['category' => $category]) }}">Kembali ke Impor EFS</a>
  </div>
</header>

<section class="panel form-panel" style="margin-bottom: 1.5rem;">
  <h2>1. Unggah berkas rekap</h2>
  <form method="POST" action="{{ route('import.rekap.upload') }}" enctype="multipart/form-data" class="form-grid" style="align-items: end;">
    @csrf
    <div>
      <label class="field-label" for="category">Kategori</label>
      <select class="input" id="category" name="category" required>
        @foreach(['BK', 'BT', 'BL'] as $cat)
          <option value="{{ $cat }}" @selected(($rekapUpload['category'] ?? $category) === $cat)>{{ $categoryLabel($cat) }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label class="field-label" for="rekap_file">Berkas Excel (.xls / .xlsx)</label>
      <input class="input" id="rekap_file" type="file" name="rekap_file" accept=".xls,.xlsx" required>
    </div>
    <div>
      <button type="submit" class="button primary">Muat daftar sheet</button>
    </div>
  </form>
</section>

@if($rekapUpload)
<section class="panel form-panel" style="margin-bottom: 1.5rem;">
  <h2>2. Pilih sheet & pratinjau baris fisik ({{ $rekapUpload['original_name'] }})</h2>
  <form method="POST" action="{{ route('import.rekap.sheet') }}" class="row-actions" style="margin-bottom: 1rem;">
    @csrf
    <label class="field compact">
      <span>Sheet</span>
      <select name="sheet" onchange="this.form.submit()">
        @foreach($rekapUpload['sheets'] as $sheetName)
          <option value="{{ $sheetName }}" @selected($rekapUpload['selected_sheet'] === $sheetName)>{{ $sheetName }}</option>
        @endforeach
      </select>
    </label>
  </form>

  <div class="table-scroller" tabindex="0" style="max-height: 360px; overflow: auto; margin-bottom: 1.5rem;">
    <table class="ledger-table keep-scroll">
      <thead>
        <tr>
          <th scope="col">Baris</th>
          @foreach($rekapUpload['preview']['columns'] ?? [] as $col)
            <th scope="col">{{ $col }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @foreach($rekapUpload['preview']['rows'] ?? [] as $row)
          <tr>
            <td><strong>{{ $row['row_number'] }}</strong></td>
            @foreach($rekapUpload['preview']['columns'] ?? [] as $col)
              <td>{{ $row['cells'][$col] ?? '' }}</td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <h2>3. Konfigurasi kolom rekap</h2>
  <form method="POST" action="{{ route('import.rekap.stage') }}" class="stack">
    @csrf
    <input type="hidden" name="sheet" value="{{ $rekapUpload['selected_sheet'] }}">
    <div class="form-grid">
      <div>
        <label class="field-label" for="header_row">Baris header (nomor baris fisik)</label>
        <input class="input" id="header_row" type="number" name="header_row" min="1" value="{{ old('header_row', 1) }}" required>
      </div>
      <div>
        <label class="field-label" for="code_col">Kolom kode (mis. A)</label>
        <input class="input" id="code_col" type="text" name="code_col" value="{{ old('code_col', 'A') }}" required>
      </div>
      <div>
        <label class="field-label" for="name_col">Kolom nama akun (mis. B)</label>
        <input class="input" id="name_col" type="text" name="name_col" value="{{ old('name_col', 'B') }}" required>
      </div>
      <div>
        <label class="field-label" for="balance_col">Kolom saldo (mis. C)</label>
        <input class="input" id="balance_col" type="text" name="balance_col" value="{{ old('balance_col', 'C') }}" required>
      </div>
      <div>
        <label class="field-label" for="subtotal_rows">Baris subtotal (opsional, pisah koma)</label>
        <input class="input" id="subtotal_rows" type="text" name="subtotal_rows" value="{{ old('subtotal_rows') }}" placeholder="10, 25">
      </div>
    </div>
    <footer class="action-bar">
      <button type="submit" class="button primary">Buat draf rekap & tinjau</button>
    </footer>
  </form>
</section>
@endif
@endsection

@extends('layouts.app')
@section('title', "Impor Rekap {$category} — Saldo SSE")

@section('content')
@php
  $upload = $rekapUpload;
  $columns = $upload['preview']['columns'] ?? [];
  $previewRows = $upload['preview']['rows'] ?? [];
  $hasPreview = $upload && !empty($upload['preview']) && ($upload['selected_sheet'] ?? null) !== null;
  $columnDefaults = ['code_col' => $columns[0] ?? null, 'name_col' => $columns[1] ?? null, 'balance_col' => $columns[2] ?? null];
@endphp
<header class="page-head">
  <div>
    <h1>Impor rekap awal</h1>
    <p class="muted">Unggah berkas rekap (.xls/.xlsx), pilih sheet, lalu tentukan kolom kode, nama, dan saldo.</p>
  </div>
  <div class="page-actions">
    <a class="button secondary" href="{{ route('import.efs', ['category' => $category]) }}">Impor EFS</a>
  </div>
</header>

<section class="panel" style="margin-bottom: 1rem;">
  <header class="section-head"><h2>1. Unggah berkas rekap</h2></header>
  <form method="POST" action="{{ route('import.rekap.upload') }}" enctype="multipart/form-data" class="stack">
    @csrf
    <div class="form-grid">
      <label class="field">
        <span>Kategori</span>
        <select name="category" required>
          @foreach(\App\Models\CategoryState::CATEGORIES as $cat)
            <option value="{{ $cat }}" @selected(old('category', $category) === $cat)>{{ $cat }}</option>
          @endforeach
        </select>
      </label>
      <label class="field">
        <span>Berkas rekap (.xls, .xlsx; maks. 10 MB)</span>
        <input type="file" name="rekap_file" accept=".xls,.xlsx" required @error('rekap_file') aria-invalid="true" @enderror>
        @error('rekap_file')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
    </div>
    <div class="row-actions">
      <button type="submit" class="button primary">Unggah</button>
    </div>
  </form>
</section>

@if($upload)
  <section class="panel" style="margin-bottom: 1rem;">
    <header class="section-head">
      <div>
        <h2>2. Pilih sheet</h2>
        <p class="muted">{{ $upload['original_name'] }} · kategori {{ $upload['category'] }}</p>
      </div>
    </header>
    <form method="POST" action="{{ route('import.rekap.sheet') }}" class="row-actions">
      @csrf
      <label class="field compact">
        <span>Sheet</span>
        <select name="sheet" required>
          @unless($hasPreview)<option value="" disabled selected>Pilih sheet…</option>@endunless
          @foreach($upload['sheets'] as $sheetName)
            <option value="{{ $sheetName }}" @selected($sheetName === $upload['selected_sheet'])>{{ $sheetName }}</option>
          @endforeach
        </select>
      </label>
      <label class="field compact">
        <span>Mulai dari baris</span>
        <input type="number" name="preview_row" min="1" value="{{ old('preview_row', $upload['preview']['first_row'] ?? 1) }}">
      </label>
      <label class="field compact">
        <span>Mulai dari kolom</span>
        <input type="text" name="preview_col" maxlength="3" pattern="[A-Za-z]{1,3}" value="{{ old('preview_col', $upload['preview']['first_column'] ?? 'A') }}">
      </label>
      <button type="submit" class="button secondary">Pratinjau sheet</button>
    </form>
  </section>

  @if($hasPreview)
  <section class="panel ledger" style="margin-bottom: 1rem;">
    <header class="section-head">
      <div>
        <h2>Pratinjau sheet "{{ $upload['selected_sheet'] }}"</h2>
        <p class="muted">Geser pratinjau dari pemilih baris dan kolom di atas. Angka baris mengikuti worksheet asli.</p>
      </div>
    </header>
    <div class="table-scroller" tabindex="0">
      <table class="ledger-table">
        <thead>
          <tr>
            <th scope="col">Baris</th>
            @foreach($columns as $col)
              <th scope="col">{{ $col }}</th>
            @endforeach
          </tr>
        </thead>
        <tbody>
          @forelse($previewRows as $prow)
            <tr>
              <th scope="row">{{ $prow['row_number'] }}</th>
              @foreach($columns as $col)
                <td>{{ $prow['cells'][$col] ?? '' }}</td>
              @endforeach
            </tr>
          @empty
            <tr><td colspan="{{ count($columns) + 1 }}" class="muted" style="text-align: center; padding: 2rem;">Sheet kosong.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel">
    <header class="section-head"><h2>3. Tentukan kolom &amp; buat draf</h2></header>
    <form method="POST" action="{{ route('import.rekap.stage') }}" class="stack">
      @csrf
      <input type="hidden" name="sheet" value="{{ $upload['selected_sheet'] }}">
      <div class="form-grid">
        <label class="field">
          <span>Baris judul (header)</span>
          <input type="number" name="header_row" min="1" value="{{ old('header_row', 1) }}" required @error('header_row') aria-invalid="true" @enderror>
          @error('header_row')<span class="error" role="alert">{{ $message }}</span>@enderror
        </label>
        @foreach(['code_col' => 'Kolom kode', 'name_col' => 'Kolom nama akun', 'balance_col' => 'Kolom saldo setelah jurnal'] as $field => $label)
          <label class="field">
            <span>{{ $label }}</span>
            <input type="text" name="{{ $field }}" maxlength="3" pattern="[A-Za-z]{1,3}" list="kolom-pratinjau" value="{{ old($field, $columnDefaults[$field]) }}" required @error($field) aria-invalid="true" @enderror>
            @error($field)<span class="error" role="alert">{{ $message }}</span>@enderror
          </label>
        @endforeach
        <datalist id="kolom-pratinjau">
          @foreach($columns as $col)<option value="{{ $col }}"></option>@endforeach
        </datalist>
        <label class="field wide">
          <span>Nomor baris subtotal (dipisah koma, opsional)</span>
          <input type="text" name="subtotal_rows" value="{{ old('subtotal_rows') }}" placeholder="12, 25, 40">
          <small class="hint">Baris subtotal tidak dihitung ke total saldo.</small>
          @error('subtotal_rows')<span class="error" role="alert">{{ $message }}</span>@enderror
        </label>
      </div>
      <div class="row-actions">
        <button type="submit" class="button primary">Buat draf rekap</button>
      </div>
    </form>
  </section>
  @else
  <div class="notice info">
    <div><strong>Pratinjau sheet diperlukan.</strong><p>Pilih sheet lalu tekan "Pratinjau sheet" sebelum menentukan kolom.</p></div>
  </div>
  @endif
@else
  <div class="notice info">
    <div><strong>Belum ada berkas diunggah.</strong><p>Unggah berkas rekap untuk melihat pratinjau sheet.</p></div>
  </div>
@endif
@endsection

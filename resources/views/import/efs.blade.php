@extends('layouts.app')
@section('title', "Impor EFS {$category} — Saldo SSE")

@section('content')
<header class="page-head">
  <div>
    <h1>Impor EFS</h1>
    <p class="muted">Unggah berkas EFS untuk membuat draf saldo. Draf harus ditinjau sebelum diterbitkan.</p>
  </div>
  <div class="page-actions">
    <a class="button secondary" href="{{ route('import.rekap', ['category' => $category]) }}">Impor rekap awal</a>
  </div>
</header>

<section class="panel" style="margin-bottom: 1rem;">
  <header class="section-head"><h2>Unggah berkas EFS</h2></header>
  <form method="POST" action="{{ route('import.efs.store') }}" enctype="multipart/form-data" class="stack">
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
        <span>Periode (YYYY-MM)</span>
        <input type="text" name="period" value="{{ old('period', now()->format('Y-m')) }}" placeholder="2026-12" pattern="\d{4}-(0[1-9]|1[0-2])" required @error('period') aria-invalid="true" @enderror>
        @error('period')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
      <label class="field">
        <span>Tanggal efektif</span>
        <input type="date" name="effective_on" value="{{ old('effective_on', now()->format('Y-m-d')) }}" required @error('effective_on') aria-invalid="true" @enderror>
        @error('effective_on')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
      <label class="field">
        <span>Berkas EFS (maks. 10 MB)</span>
        <input type="file" name="efs_file" required @error('efs_file') aria-invalid="true" @enderror>
        @error('efs_file')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
    </div>
    <div class="row-actions">
      <button type="submit" class="button primary">Unggah &amp; buat draf</button>
    </div>
  </form>
</section>

<section class="panel ledger" style="margin-bottom: 1rem;">
  <header class="section-head"><h2>Status kategori</h2></header>
  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Kategori</th>
          <th scope="col">Pemetaan aktif</th>
          <th scope="col">Saldo aktif</th>
        </tr>
      </thead>
      <tbody>
        @foreach(\App\Models\CategoryState::CATEGORIES as $cat)
          @php($state = $states->get($cat))
          <tr>
            <td><strong>{{ $cat }}</strong></td>
            <td>
              @if($state?->activeMappingVersion)
                <span class="pill success">v{{ $state->activeMappingVersion->version_number }}</span>
              @else
                <span class="pill warning">Belum aktif</span>
              @endif
            </td>
            <td>
              @if($state?->activeSnapshot)
                {{ $state->activeSnapshot->period }} · {{ $state->activeSnapshot->versionLabel() }}
              @else
                <span class="muted">Belum ada</span>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>

<section class="panel ledger">
  <header class="section-head">
    <div>
      <h2>Draf impor {{ $category }}</h2>
      <p class="muted">Draf rekap dan EFS yang belum diterbitkan.</p>
    </div>
  </header>
  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Jenis impor</th>
          <th scope="col">Periode</th>
          <th scope="col">Berkas</th>
          <th scope="col">Status</th>
          <th scope="col">Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($drafts as $draft)
          <tr>
            <td><strong>{{ $draft->kind === 'rekap' ? 'Rekap awal' : 'EFS' }}</strong></td>
            <td>{{ $draft->period === 'initial' ? 'Saldo awal' : $draft->period }}</td>
            <td>{{ $draft->source_filename }}</td>
            <td>
              @if($draft->status === 'blocked')
                <span class="pill error">Terblokir</span>
              @else
                <span class="pill success">Siap</span>
              @endif
            </td>
            <td><a class="button quiet" href="{{ route('import.review', $draft) }}">Tinjau</a></td>
          </tr>
        @empty
          <tr><td colspan="5" class="muted" style="text-align: center; padding: 2rem;">Belum ada draf untuk kategori ini.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $drafts->links() }}
</section>
@endsection

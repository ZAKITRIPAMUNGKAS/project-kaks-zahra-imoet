@extends('layouts.app')
@section('title', "Pemetaan {$category} — Saldo SSE")

@section('content')
<header class="page-head">
  <div>
    <h1>Pemetaan {{ $category }}</h1>
    <p class="muted">
      @if($activeVersion)
        Pemetaan aktif: v{{ $activeVersion->version_number }} ({{ count($activeVersion->pairs ?? []) }} pasangan).
      @else
        Belum ada pemetaan aktif. Usulkan lalu minta Admin mengaktifkan.
      @endif
    </p>
  </div>
  <div class="page-actions">
    <form method="GET" action="{{ route('mapping.index') }}" class="row-actions">
      <label class="field compact">
        <span>Kategori</span>
        <select name="category" onchange="this.form.submit()">
          @foreach(\App\Models\CategoryState::CATEGORIES as $cat)
            <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }}</option>
          @endforeach
        </select>
      </label>
    </form>
  </div>
</header>

<section class="panel" style="margin-bottom: 1rem;">
  <header class="section-head">
    <div>
      <h2>Usulkan pemetaan baru</h2>
      <p class="muted">Satu pasangan per baris: <code>Task Number EFS, Kode Rekap, Nama Akun</code> (pemisah koma, titik koma, atau tab; nama opsional).</p>
    </div>
  </header>
  <form method="POST" action="{{ route('mapping.store') }}" class="stack">
    @csrf
    <input type="hidden" name="category" value="{{ $category }}">
    <label class="field">
      <span>Pasangan pemetaan</span>
      <textarea class="input" name="pairs_text" rows="10" required placeholder="1.1.1, 101, Kas Kecil" @if($errors->has('pairs_text') || $errors->has('pairs')) aria-invalid="true" @endif>{{ old('pairs_text', $activeVersion ? collect($activeVersion->pairs)->map(fn ($p) => ($p['efs_task_number'] ?? '') . ', ' . ($p['rekap_code'] ?? '') . ', ' . ($p['account_name'] ?? ''))->implode("\n") : '') }}</textarea>
      @error('pairs_text')<span class="error" role="alert">{{ $message }}</span>@enderror
      @error('pairs')<span class="error" role="alert">{{ $message }}</span>@enderror
      <small class="hint">Terisi awal dari pemetaan aktif; ubah sesuai kebutuhan.</small>
    </label>
    <div class="row-actions">
      <button type="submit" class="button primary">Simpan usulan</button>
    </div>
  </form>
</section>

<section class="panel ledger">
  <header class="section-head"><h2>Riwayat versi pemetaan</h2></header>
  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Versi</th>
          <th scope="col">Status</th>
          <th scope="col" class="numeric">Pasangan</th>
          <th scope="col">Pengusul</th>
          <th scope="col">Penyetuju</th>
          <th scope="col">Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($versions as $version)
          <tr>
            <td><strong>v{{ $version->version_number }}</strong></td>
            <td>
              @if($version->status === 'active')
                <span class="pill success">Aktif</span>
              @elseif($version->status === 'proposed')
                <span class="pill warning">Diusulkan</span>
              @else
                <span class="pill neutral">{{ $version->status === 'archived' ? 'Arsip' : $version->status }}</span>
              @endif
            </td>
            <td class="numeric">{{ count($version->pairs ?? []) }}</td>
            <td>{{ $version->creator?->name ?? '—' }}</td>
            <td>{{ $version->approver?->name ?? '—' }}@if($version->approved_at) · {{ $version->approved_at->format('d M Y H:i') }}@endif</td>
            <td>
              @if($version->status === 'proposed' && auth()->user()->isAdmin())
                <form method="POST" action="{{ route('mapping.activate', $version) }}" class="nav-form">
                  @csrf
                  <button type="submit" class="button secondary">Aktifkan</button>
                </form>
              @endif
            </td>
          </tr>
          <tr>
            <td colspan="6">
              <details>
                <summary>Lihat pasangan v{{ $version->version_number }}</summary>
                <div class="table-scroller" tabindex="0">
                  <table class="ledger-table">
                    <thead><tr><th scope="col">Task EFS</th><th scope="col">Kode rekap</th><th scope="col">Nama akun</th></tr></thead>
                    <tbody>
                      @foreach($version->pairs ?? [] as $pair)
                        <tr>
                          <td>{{ $pair['efs_task_number'] ?? '' }}</td>
                          <td>{{ $pair['rekap_code'] ?? '' }}</td>
                          <td>{{ $pair['account_name'] ?? '' }}</td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                </div>
              </details>
            </td>
          </tr>
        @empty
          <tr><td colspan="6" class="muted" style="text-align: center; padding: 2rem;">Belum ada versi pemetaan untuk {{ $category }}.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
</section>
@endsection

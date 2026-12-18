@extends('layouts.app')
@section('title', "Pemetaan {$category} — Saldo SSE")
@section('crumb', 'Pemetaan')

@section('content')
<header class="page-head">
  <div>
    <h1>Periksa pemetaan · {{ $categoryLabel($category) }}</h1>
    <p class="muted">Pasangkan Task Number EFS dengan kode rekap, lalu aktifkan versi pemetaan yang akan digunakan.</p>
  </div>
  <div class="page-actions">
    @foreach(['BK', 'BT', 'BL'] as $cat)
      <a class="button {{ $category === $cat ? 'primary' : 'secondary' }}" href="{{ route('mapping.index', ['category' => $cat]) }}">{{ $categoryLabel($cat) }}</a>
    @endforeach
  </div>
</header>

<div class="split-layout">
  <section class="panel form-panel">
    <h2>Usulkan versi pemetaan baru · {{ $categoryLabel($category) }}</h2>
    <form method="POST" action="{{ route('mapping.store') }}" class="stack">
      @csrf
      <input type="hidden" name="category" value="{{ $category }}">
      <div>
        <label class="field-label" for="pairs_text">Daftar pasangan (<code>TaskNumber,KodeRekap,NamaAkun</code>)</label>
        <textarea class="input" id="pairs_text" name="pairs_text" rows="10" placeholder="01.001,BK-001,Operasional wilayah&#10;01.002,BK-002,Program layanan" required>{{ old('pairs_text') }}</textarea>
        <p class="muted" style="margin: .35rem 0 0; font-size: var(--fs-xs);">Pemisah: koma, titik koma, atau tab. Kunci ganda akan ditolak.</p>
      </div>
      <footer class="action-bar">
        <button type="submit" class="button primary">Simpan usulan pemetaan</button>
      </footer>
    </form>
  </section>

  <section class="panel ledger">
    <header class="section-head">
      <div><h2>Daftar versi pemetaan · {{ $categoryLabel($category) }}</h2><p class="muted">Hanya satu versi yang aktif per kategori.</p></div>
    </header>
    <div class="table-scroller" tabindex="0">
      <table class="ledger-table">
        <thead>
          <tr>
            <th scope="col">Versi</th>
            <th scope="col">Status</th>
            <th scope="col">Pasangan</th>
            <th scope="col">Dibuat oleh</th>
            <th scope="col">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse($versions as $v)
            <tr>
              <td class="account-code">v{{ $v->version_number }}</td>
              <td>
                @if($v->status === 'active')
                  <span class="pill success">Aktif</span>
                @elseif($v->status === 'proposed')
                  <span class="pill neutral">Usulan</span>
                @else
                  <span class="pill neutral">Arsip</span>
                @endif
              </td>
              <td>{{ count($v->pairs ?? []) }} pasangan</td>
              <td>{{ $v->creator->name }}</td>
              <td>
                @if(auth()->user()->isAdmin() && $v->status !== 'active')
                  <form method="POST" action="{{ route('mapping.activate', $v) }}" style="margin: 0;">
                    @csrf
                    <button type="submit" class="button primary">Aktifkan</button>
                  </form>
                @elseif($v->status === 'active')
                  <span class="muted">Disetujui {{ $v->approver?->name }}</span>
                @else
                  <span class="muted">Menunggu Admin</span>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="muted" style="text-align: center; padding: 1.5rem;">Belum ada pemetaan untuk {{ $categoryLabel($category) }}.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
</div>
@endsection

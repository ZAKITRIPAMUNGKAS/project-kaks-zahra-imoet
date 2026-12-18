@extends('layouts.app')
@section('title', "Grup Anggaran {$category} — Serap")
@section('crumb', 'Grup anggaran')

@section('content')
<header class="page-head serap-head" style="margin-bottom: 1.25rem;">
  <div>
    <h1>Grup anggaran · {{ $categoryLabel($category) }}</h1>
    <p>Gabungkan beberapa anggaran menjadi satu grup untuk melihat total saldo gabungan di Data saldo dan Ekspor Excel.</p>
  </div>
  <div class="page-actions serap-controls">
    @foreach(['BK', 'BT', 'BL'] as $cat)
      <a class="button {{ $category === $cat ? 'primary' : 'secondary' }}" href="{{ route('groups.index', ['category' => $cat]) }}">{{ $categoryLabel($cat) }}</a>
    @endforeach
  </div>
</header>

<div class="split-layout">
  <section class="panel form-panel">
    <h2>Buat grup anggaran · {{ $categoryLabel($category) }}</h2>
    <form method="POST" action="{{ route('groups.store') }}" class="stack">
      @csrf
      <input type="hidden" name="category" value="{{ $category }}">
      <div>
        <label class="field-label" for="group-name">Nama grup</label>
        <input class="input" id="group-name" type="text" name="name" value="{{ old('name') }}" placeholder="Mis. Operasional &amp; Layanan Wilayah" required>
      </div>
      <div>
        <span class="field-label">Pilih anggaran yang digabung</span>
        @if($activeRows->isEmpty())
          <p class="muted">Belum ada akun aktif pada kategori {{ $categoryLabel($category) }}.</p>
        @else
          <div style="max-height: 280px; overflow-y: auto; border: 1px solid var(--border); border-radius: var(--r-sm); padding: .5rem .75rem; display: grid; gap: .4rem;">
            @foreach($activeRows as $row)
              <label style="display: flex; align-items: center; gap: .5rem; font-size: var(--fs-sm); cursor: pointer;">
                <input type="checkbox" name="rekap_codes[]" value="{{ $row->rekap_code }}">
                <code>{{ $row->rekap_code }}</code>
                <span>{{ $row->account_name }}</span>
              </label>
            @endforeach
          </div>
        @endif
      </div>
      <footer class="action-bar">
        <button type="submit" class="button primary" @if($activeRows->isEmpty()) disabled @endif>Simpan grup</button>
      </footer>
    </form>
  </section>

  <section class="panel ledger">
    <header class="section-head">
      <div>
        <h2>Daftar grup · {{ $categoryLabel($category) }}</h2>
        <p class="muted">Total saldo gabungan dihitung otomatis dari snapshot aktif.</p>
      </div>
    </header>
    <div class="table-scroller" tabindex="0">
      <table class="ledger-table">
        <thead>
          <tr>
            <th scope="col">Nama beban</th>
            <th scope="col">Anggaran tergabung</th>
            <th scope="col" class="numeric">Total gabungan</th>
            <th scope="col">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse($groups as $item)
            @php($g = $item['model'])
            <tr>
              <td><strong>{{ $g->name }}</strong></td>
              <td>{{ implode(', ', $g->rekap_codes ?? []) }}</td>
              <td class="numeric amount">Rp {{ number_format((float) $item['combined_balance'], 2, ',', '.') }}</td>
              <td>
                <form method="POST" action="{{ route('groups.destroy', $g) }}" style="margin: 0;">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="button quiet">Hapus</button>
                </form>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="4" class="muted" style="text-align: center; padding: 1.5rem;">Belum ada grup anggaran untuk {{ $categoryLabel($category) }}.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>
</div>
@endsection

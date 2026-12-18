@extends('layouts.app')
@section('title', 'Riwayat Penerbitan — Saldo SSE')
@section('crumb', 'Riwayat penerbitan')

@section('content')
<header class="page-head">
  <div>
    <h1>Riwayat penerbitan</h1>
    <p class="muted">Telusuri versi aktif dan versi yang tersimpan.</p>
  </div>
</header>

<section class="panel ledger">
  <header class="section-head">
    <div>
      <h2>Versi saldo</h2>
      <p class="muted">Pilih versi untuk meninjau akun dan sumber saldonya.</p>
    </div>
    <form method="GET" action="{{ route('history') }}" class="row-actions">
      <label class="field compact">
        <span>Kategori</span>
        <select name="category" onchange="this.form.submit()">
          <option value="ALL" @selected($category === 'ALL')>Semua kategori</option>
          <option value="BK" @selected($category === 'BK')>{{ $categoryLabel('BK') }}</option>
          <option value="BT" @selected($category === 'BT')>{{ $categoryLabel('BT') }}</option>
          <option value="BL" @selected($category === 'BL')>{{ $categoryLabel('BL') }}</option>
        </select>
      </label>
    </form>
  </header>

  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Periode</th>
          <th scope="col">Kategori</th>
          <th scope="col">Versi</th>
          <th scope="col">Status</th>
          <th scope="col" class="numeric">Total Saldo</th>
          <th scope="col">Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($snapshots as $snap)
          <tr>
            <td>{{ $snap->period }}</td>
            <td><strong>{{ $categoryLabel($snap->category) }}</strong></td>
            <td class="account-code">{{ $snap->dateVersionLabel() }}</td>
            <td>
              @if($snap->is_active)
                <span class="pill success">Aktif</span>
              @else
                <span class="pill neutral">Arsip</span>
              @endif
            </td>
            <td class="numeric amount">Rp {{ number_format((float) $snap->total_balance, 0, ',', '.') }}</td>
            <td class="history-actions">
              <a class="button quiet" href="{{ route('dashboard', ['snapshot' => $snap->id]) }}">Buka</a>
              <a class="button secondary" href="{{ route('export', $snap) }}">
                <x-icon name="download" />Ekspor
              </a>
              @if(auth()->user()->isAdmin())
                @php
                  $deleteWarning = $snap->is_active
                    ? 'Versi '.$snap->versionLabel().' sedang aktif. Jika dihapus, versi sebelumnya pada periode '.$snap->period.' akan diaktifkan kembali (jika ada). Hapus secara permanen? Data yang dihapus tidak dapat dipulihkan.'
                    : 'Hapus arsip versi ini secara permanen? Data yang dihapus tidak dapat dipulihkan.';
                @endphp
                <form method="POST" action="{{ route('history.destroy', $snap) }}" onsubmit="return confirm(@js($deleteWarning))">
                  @csrf
                  @method('DELETE')
                  <button class="button history-delete" type="submit">Hapus</button>
                </form>
              @endif
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="6" class="muted" style="text-align: center; padding: 2rem;">Belum ada riwayat penerbitan.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <div style="padding: 1rem;">
    {{ $snapshots->links() }}
  </div>
</section>
@endsection

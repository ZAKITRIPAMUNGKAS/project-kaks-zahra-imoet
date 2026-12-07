@extends('layouts.app')
@section('title', 'Riwayat Penerbitan — Saldo SSE')

@section('content')
<header class="page-head">
  <div>
    <h1>Riwayat penerbitan</h1>
    <p class="muted">Telusuri seluruh versi saldo yang pernah diterbitkan beserta jejak auditnya.</p>
  </div>
</header>

<section class="panel ledger">
  <header class="section-head">
    <div>
      <h2>Versi saldo</h2>
      <p class="muted">Klik "Buka" untuk melihat isi snapshot atau "Ekspor" untuk mengunduh Excel.</p>
    </div>
    <form method="GET" action="{{ route('history') }}" class="row-actions">
      <label class="field compact">
        <span>Kategori</span>
        <select name="category" onchange="this.form.submit()">
          <option value="ALL" @selected($category === 'ALL')>Semua kategori</option>
          <option value="BK" @selected($category === 'BK')>BK</option>
          <option value="BT" @selected($category === 'BT')>BT</option>
          <option value="BL" @selected($category === 'BL')>BL</option>
        </select>
      </label>
    </form>
  </header>

  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Kategori</th>
          <th scope="col">Periode</th>
          <th scope="col">Versi</th>
          <th scope="col">Status</th>
          <th scope="col" class="numeric">Total Saldo</th>
          <th scope="col">Penerbit & Waktu</th>
          <th scope="col">Aksi</th>
        </tr>
      </thead>
      <tbody>
        @forelse($snapshots as $snap)
          <tr>
            <td><strong>{{ $snap->category }}</strong></td>
            <td>{{ $snap->period }}</td>
            <td>{{ $snap->versionLabel() }}</td>
            <td>
              @if($snap->is_active)
                <span class="pill success">Aktif</span>
              @else
                <span class="pill neutral">Arsip</span>
              @endif
            </td>
            <td class="numeric">{{ \App\Support\Rupiah::format($snap->total_balance) }}</td>
            <td>{{ $snap->publisher->name }} · {{ $snap->published_at->format('d M Y H:i') }}</td>
            <td class="row-actions">
              <a class="button quiet" href="{{ route('dashboard', ['snapshot' => $snap->id]) }}">Buka</a>
              <a class="button secondary" href="{{ route('export', $snap) }}">Ekspor</a>
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="7" class="muted" style="text-align: center; padding: 2rem;">Belum ada riwayat penerbitan.</td>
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

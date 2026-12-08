@extends('layouts.app')
@section('title', 'Log Aktivitas — Serap')
@section('crumb', 'Log aktivitas')

@section('content')
<header class="page-head serap-head" style="margin-bottom: 1.25rem;">
  <div>
    <h1>Log aktivitas</h1>
    <p>Catatan audit autentikasi, pemetaan, draf impor, dan penerbitan saldo.</p>
  </div>
  <div class="page-actions serap-controls">
    <form method="GET" action="{{ route('activity.index') }}" class="row-actions">
      <select class="input" name="action" onchange="this.form.submit()" style="width: auto;">
        <option value="">Semua aksi</option>
        @foreach($actions as $act)
          <option value="{{ $act }}" @selected($action === $act)>{{ $act }}</option>
        @endforeach
      </select>
      <label class="search">
        <x-icon name="search" />
        <span class="sr-only">Cari aktivitas</span>
        <input type="search" name="q" value="{{ $search }}" placeholder="Cari deskripsi...">
      </label>
    </form>
  </div>
</header>

<section class="panel ledger" aria-labelledby="activity-title">
  <header class="section-head">
    <div>
      <h2 id="activity-title">Riwayat aktivitas sistem</h2>
      <p class="muted">Menampilkan {{ $logs->count() }} dari {{ $logs->total() }} catatan.</p>
    </div>
  </header>

  <div class="table-scroller" tabindex="0">
    <table class="ledger-table">
      <thead>
        <tr>
          <th scope="col">Waktu</th>
          <th scope="col">Pengguna</th>
          <th scope="col">Aksi</th>
          <th scope="col">Deskripsi</th>
          <th scope="col">IP</th>
        </tr>
      </thead>
      <tbody>
        @forelse($logs as $log)
          <tr>
            <td>{{ $log->created_at?->format('d M Y H:i:s') }}</td>
            <td>{{ $log->user?->name ?? 'Sistem' }}</td>
            <td class="account-code">{{ $log->action }}</td>
            <td>{{ $log->description }}</td>
            <td class="muted">{{ $log->ip_address ?? '—' }}</td>
          </tr>
        @empty
          <tr>
            <td colspan="5" class="muted" style="text-align: center; padding: 2rem;">Belum ada catatan aktivitas.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <div style="padding: 1rem;">
    {{ $logs->links() }}
  </div>
</section>
@endsection

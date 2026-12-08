@extends('layouts.app')
@section('title', 'Kelola Akun — Saldo SSE')

@section('content')
<header class="page-head">
  <div>
    <h1>Kelola akun internal</h1>
    <p class="muted">Tidak ada pendaftaran publik. Admin membuat dan mengatur peran akun internal.</p>
  </div>
</header>

<div class="split-layout">
  <section class="panel form-panel">
    <h2>Tambah akun baru</h2>
    <form method="POST" action="{{ route('users.store') }}" class="stack">
      @csrf
      <div>
        <label class="field-label" for="name">Nama lengkap</label>
        <input class="input" id="name" type="text" name="name" value="{{ old('name') }}" required>
      </div>
      <div>
        <label class="field-label" for="npp">NPP</label>
        <input class="input" id="npp" type="text" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" name="npp" value="{{ old('npp') }}" required>
      </div>
      <div>
        <label class="field-label" for="password">Kata sandi (min. 8 karakter)</label>
        <input class="input" id="password" type="password" name="password" minlength="8" required>
      </div>
      <div>
        <label class="field-label" for="role">Peran</label>
        <select class="input" id="role" name="role" required>
          @foreach(\App\Models\User::ROLES as $role)
            <option value="{{ $role }}" @selected(old('role', \App\Models\User::ROLE_VISITOR) === $role)>{{ ucfirst($role) }}</option>
          @endforeach
        </select>
      </div>
      <button type="submit" class="button primary">Buat akun</button>
    </form>
  </section>

  <section class="panel ledger">
    <header class="section-head"><div><h2>Daftar akun</h2></div></header>
    <div class="table-scroller" tabindex="0">
      <table class="ledger-table">
        <thead>
          <tr>
            <th scope="col">Nama</th>
            <th scope="col">NPP</th>
            <th scope="col">Peran</th>
            <th scope="col">Status</th>
            <th scope="col">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @foreach($users as $u)
            <tr>
              <td>{{ $u->name }}</td>
              <td>{{ $u->npp }}</td>
              <td><span class="pill neutral">{{ strtoupper($u->role) }}</span></td>
              <td>
                @if($u->is_active)
                  <span class="pill success">Aktif</span>
                @else
                  <span class="pill error">Nonaktif</span>
                @endif
              </td>
              <td>
                @if($u->id !== auth()->id())
                  <form method="POST" action="{{ route('users.toggle', $u) }}" style="margin: 0;">
                    @csrf
                    <button type="submit" class="button quiet">{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                  </form>
                @else
                  <span class="muted">Akun Anda</span>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>
</div>
@endsection

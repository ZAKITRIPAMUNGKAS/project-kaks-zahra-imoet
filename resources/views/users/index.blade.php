@extends('layouts.app')
@section('title', 'Manajemen Akun — Saldo SSE')

@section('content')
<header class="page-head">
  <div>
    <h1>Manajemen akun</h1>
    <p class="muted">Buat akun pengguna baru dan aktifkan atau nonaktifkan akun yang ada.</p>
  </div>
</header>

<section class="panel" style="margin-bottom: 1rem;">
  <header class="section-head"><h2>Tambah akun</h2></header>
  <form method="POST" action="{{ route('users.store') }}" class="stack">
    @csrf
    <div class="form-grid">
      <label class="field">
        <span>Nama</span>
        <input type="text" name="name" value="{{ old('name') }}" maxlength="255" required autocomplete="off" @error('name') aria-invalid="true" @enderror>
        @error('name')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
      <label class="field">
        <span>NPP</span>
        <input type="text" inputmode="numeric" name="npp" value="{{ old('npp') }}" maxlength="20" required autocomplete="off" @error('npp') aria-invalid="true" @enderror>
        @error('npp')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
      <label class="field">
        <span>Kata sandi (min. 8 karakter)</span>
        <input type="password" name="password" minlength="8" required autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
        @error('password')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
      <label class="field">
        <span>Peran</span>
        <select name="role" required @error('role') aria-invalid="true" @enderror>
          @foreach([\App\Models\User::ROLE_READER => 'Reader', \App\Models\User::ROLE_OPERATOR => 'Operator', \App\Models\User::ROLE_ADMIN => 'Admin'] as $roleValue => $roleLabel)
            <option value="{{ $roleValue }}" @selected(old('role', \App\Models\User::ROLE_READER) === $roleValue)>{{ $roleLabel }}</option>
          @endforeach
        </select>
        @error('role')<span class="error" role="alert">{{ $message }}</span>@enderror
      </label>
    </div>
    <div class="row-actions">
      <button type="submit" class="button primary">Buat akun</button>
    </div>
  </form>
</section>

<section class="panel ledger">
  <header class="section-head"><h2>Daftar akun</h2></header>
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
        @foreach($users as $user)
          <tr>
            <td><strong>{{ $user->name }}</strong></td>
            <td>{{ $user->npp ?? 'Belum ditetapkan' }}</td>
            <td><span class="pill neutral">{{ strtoupper($user->role) }}</span></td>
            <td>
              @if($user->is_active)
                <span class="pill success">Aktif</span>
              @else
                <span class="pill error">Nonaktif</span>
              @endif
            </td>
            <td>
              @if($user->id === auth()->id())
                <span class="muted">Akun Anda</span>
              @else
                <form method="POST" action="{{ route('users.toggle', $user) }}" class="nav-form">
                  @csrf
                  <button type="submit" class="button secondary">{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                </form>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>
@endsection

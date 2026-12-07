@extends('layouts.auth')
@section('title', 'Masuk ke Serap')

@section('content')
<main class="login">
  <section class="login-brand" aria-label="Tentang Serap">
    <img class="login-cloud" src="/images/serap/awan.png" alt="" aria-hidden="true">
    <img class="login-contour" src="/images/serap/kontur.png" alt="" aria-hidden="true">
    <img class="login-candi" src="/images/serap/candi.png" alt="" aria-hidden="true">
    <div class="login-brand-body">
      <img class="login-logo" src="/images/serap/bni.svg" alt="BNI">
      <h2 class="login-product">Serap</h2>
      <p class="login-tagline">Pantau sisa anggaran BK, BT, dan BL dalam satu ruang kerja.</p>
      <ul class="login-points">
        <li>Data diperbarui dari ekspor EFS</li>
        <li>Setiap versi saldo terlacak</li>
        <li>Akses sesuai peran dan tercatat</li>
      </ul>
    </div>
  </section>

  <section class="login-panel">
    <div class="login-form-wrap">
      <h1 class="login-title">Masuk ke Serap</h1>
      <p class="login-sub">Gunakan akun pegawai BNI Anda.</p>

      @if ($errors->any())
        <div class="login-error" role="alert" id="login-errors">
          @foreach ($errors->all() as $message)
            <p>{{ $message }}</p>
          @endforeach
        </div>
      @endif

      <form method="POST" action="{{ route('login.post') }}" novalidate>
        @csrf
        <div class="field">
          <label for="npp">NPP</label>
          <div class="control">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>
            <input id="npp" type="text" inputmode="numeric" name="npp" value="{{ old('npp') }}" placeholder="Masukkan NPP" autocomplete="username" maxlength="20" required @if ($errors->has('npp')) aria-invalid="true" aria-describedby="login-errors" @endif>
          </div>
        </div>
        <div class="field">
          <label for="password">Kata sandi</label>
          <div class="control">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="1.5"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            <input id="password" type="password" name="password" placeholder="Masukkan kata sandi" autocomplete="current-password" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="login-errors" @endif>
          </div>
        </div>
        <label class="remember">
          <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
          <span>Ingat saya di perangkat ini</span>
        </label>
        <button type="submit" class="login-submit">Masuk</button>
      </form>
      <p class="login-note">Gunakan akun internal yang diberikan administrator.</p>
    </div>
    <p class="login-copy">© {{ date('Y') }} PT Bank Negara Indonesia (Persero) Tbk</p>
  </section>
</main>
@endsection

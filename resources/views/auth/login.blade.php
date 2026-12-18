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
      <h2 class="login-product"><img class="login-serap-logo" src="/images/serap/serap-logo-light.png" width="600" height="148" alt="Serap"></h2>
      <p class="login-tagline">Pantau sisa anggaran BK, BT, dan BL dalam satu ruang kerja.</p>
      <ul class="login-points">
        <li><x-icon name="check" />Data diperbarui dari ekspor EFS</li>
        <li><x-icon name="check" />Setiap versi saldo terlacak</li>
        <li><x-icon name="check" />Akses sesuai peran dan tercatat</li>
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
            <x-icon name="user-round" class="ico" />
            <input id="npp" type="text" inputmode="numeric" name="npp" value="{{ old('npp') }}" placeholder="Masukkan NPP" autocomplete="username" maxlength="20" required @if ($errors->has('npp')) aria-invalid="true" aria-describedby="login-errors" @endif>
          </div>
        </div>
        <div class="field">
          <label for="password">Kata sandi</label>
          <div class="control">
            <x-icon name="lock-keyhole" class="ico" />
            <input id="password" type="password" name="password" placeholder="Masukkan kata sandi" autocomplete="current-password" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="login-errors" @endif>
          </div>
        </div>
        <label class="remember">
          <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
          <span>Ingat saya di perangkat ini</span>
        </label>
        <button type="submit" class="login-submit" id="login-submit-btn">
          <span class="login-spinner" aria-hidden="true"></span>
          <span class="login-submit-label">Masuk</span>
        </button>
      </form>
      <p class="login-note">Gunakan akun internal yang diberikan administrator.</p>
    </div>
    <p class="login-copy">© {{ date('Y') }} PT Bank Negara Indonesia (Persero) Tbk</p>
  </section>
</main>
<div class="login-loader" id="login-loader" role="status" aria-live="polite" aria-hidden="true">
  <div class="login-loader-card">
    <span class="login-spinner" aria-hidden="true"></span>
    <span>Memverifikasi akun...</span>
  </div>
</div>
<script>
(() => {
  const form = document.querySelector('form[action*="login"]');
  const btn = document.getElementById('login-submit-btn');
  const label = btn?.querySelector('.login-submit-label');
  const loader = document.getElementById('login-loader');
  if (!form || !btn || !loader) return;
  form.addEventListener('submit', () => {
    btn.classList.add('is-loading');
    if (label) label.textContent = 'Memproses...';
    loader.classList.add('is-active');
    loader.setAttribute('aria-hidden', 'false');
  });
  window.addEventListener('pageshow', () => {
    btn.classList.remove('is-loading');
    if (label) label.textContent = 'Masuk';
    loader.classList.remove('is-active');
    loader.setAttribute('aria-hidden', 'true');
  });
})();
</script>
@endsection

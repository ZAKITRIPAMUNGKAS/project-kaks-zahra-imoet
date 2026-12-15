@extends('layouts.app')
@section('title', 'Ekspor Presentasi — Serap')
@section('crumb', 'Presentasi')

@section('content')
@php
  $dateText = static fn ($date) => $date?->locale('id')->translatedFormat('d F Y') ?? '—';
@endphp
<header class="page-head">
  <div>
    <h1>Ekspor presentasi</h1>
    <p class="muted">Buat berkas PowerPoint (.pptx) berisi hasil pemantauan saldo pada rentang tanggal yang dipilih.</p>
  </div>
</header>

<div class="split-layout">
  <form method="GET" action="{{ route('presentation.download') }}" class="panel form-panel stack presentation-form">
    <h2>Rentang data</h2>
    <div class="form-grid">
      <div>
        <label class="field-label" for="dari">Dari tanggal</label>
        <input class="input" id="dari" type="date" name="dari" value="{{ old('dari', $from) }}" required>
      </div>
      <div>
        <label class="field-label" for="sampai">Sampai tanggal</label>
        <input class="input" id="sampai" type="date" name="sampai" value="{{ old('sampai', $to) }}" required>
      </div>
    </div>
    <div class="presentation-presets" aria-label="Rentang cepat">
      @foreach($presets as $preset)
        <a class="button quiet" href="{{ route('presentation', ['dari' => $preset['from'], 'sampai' => $preset['to'], 'kategori' => $categories]) }}"
          @if($preset['from'] === $from && $preset['to'] === $to) aria-current="true" @endif>{{ $preset['label'] }}</a>
      @endforeach
    </div>
    <fieldset class="presentation-categories">
      <legend class="field-label">Kategori</legend>
      @foreach(\App\Models\CategoryState::CATEGORIES as $cat)
        <label>
          <input type="checkbox" name="kategori[]" value="{{ $cat }}" @checked(in_array($cat, $categories, true))>
          <span>{{ $cat }}</span>
        </label>
      @endforeach
    </fieldset>
    <footer class="action-bar">
      <a class="button quiet" href="{{ route('dashboard') }}">Kembali ke ringkasan</a>
      <button type="submit" class="button primary"><x-icon name="download" /> Unduh PPT</button>
    </footer>
  </form>

  <aside class="panel support-panel">
    <x-icon name="info" />
    <h2>Isi presentasi</h2>
    <ul class="presentation-outline">
      <li>Sampul dan ringkasan saldo tiap kategori</li>
      <li>Tren saldo dan daftar saldo per tanggal</li>
      <li>Saldo gabungan per grup anggaran (grafik batang)</li>
      <li>Catatan cara perhitungan</li>
    </ul>
    <p class="muted">Data tersedia dari {{ $dateText($firstDate) }} sampai {{ $dateText($lastDate) }}. Semua isi slide dapat diedit di PowerPoint.</p>
  </aside>
</div>
@endsection

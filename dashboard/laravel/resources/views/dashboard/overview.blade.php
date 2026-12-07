@php
  $money = \App\Support\Rupiah::format(...);
  $amounts = array_filter($categoryTotals, static fn ($amount) => $amount !== null);
  $total = array_reduce($amounts, static fn ($sum, $amount) => bcadd($sum, $amount, 2), '0.00');
  $shareable = bccomp($total, '0', 2) > 0 && !array_filter($amounts, static fn ($amount) => bccomp($amount, '0', 2) < 0);
  $shares = [];
  $colors = ['BK' => '#fb8411', 'BT' => '#0c8494', 'BL' => '#a5dfe2'];
  $stops = [];
  $cursor = 0;
  if ($shareable) {
    foreach ($amounts as $key => $amount) {
      $shares[$key] = (float) bcdiv($amount, $total, 6) * 100;
      $end = $key === array_key_last($amounts) ? 100 : $cursor + $shares[$key];
      $stops[] = "{$colors[$key]} {$cursor}% {$end}%";
      $cursor = $end;
    }
  }
  $points = [];
  if ($trend->count() > 1) {
    $base = $trend->first()->total_balance;
    $offsets = $trend->map(static fn ($entry) => (float) bcsub($entry->total_balance, $base, 2));
    $min = $offsets->min();
    $span = $offsets->max() - $min;
    foreach ($trend as $i => $entry) {
      $points[] = ['x' => round(16 + $i * 568 / ($trend->count() - 1), 2), 'y' => $span > 0 ? round(140 - ($offsets[$i] - $min) * 114 / $span, 2) : 83];
    }
    $line = implode(' ', array_map(static fn ($point) => $point['x'].','.$point['y'], $points));
  }
  $accountRows = $snapshot?->rows->where('is_subtotal', false);
  $delta = $trend->count() > 1 ? bcsub($trend->last()->total_balance, $trend->get($trend->count() - 2)->total_balance, 2) : null;
@endphp

<div class="serap-overview">
  <section class="serap-balances" aria-label="Saldo per kategori">
    @foreach($categoryTotals as $key => $amount)
      <a class="serap-balance panel" href="{{ route('dashboard', ['category' => $key, 'period' => $snapshot?->period]) }}" @if($category === $key) aria-current="true" @endif>
        <span class="serap-balance-label"><img src="{{ asset('images/serap/'.strtolower($key).'.webp') }}" width="36" height="36" alt=""> Saldo {{ $key }}</span>
        <strong class="serap-balance-value numeric">{{ $money($amount) }}</strong>
        <span class="muted">{{ $amount === null ? 'Belum ada saldo terbit' : ($snapshot->period === 'initial' ? 'Rekap awal' : 'Periode '.$snapshot->period) }}</span>
      </a>
    @endforeach
  </section>

  <div class="serap-charts">
    <section class="panel serap-chart">
      <h2>Tren saldo {{ $category }}</h2>
      <p>Perbandingan hingga enam periode terbit terakhir.</p>
      @if($points)
        <figure class="serap-trend">
          <svg viewBox="0 0 600 160" role="img" aria-label="Tren saldo {{ $category }}" preserveAspectRatio="none">
            <defs><linearGradient id="serap-area" x2="0" y2="1"><stop stop-color="#fb8411" stop-opacity=".42"/><stop offset="1" stop-color="#fb8411" stop-opacity=".05"/></linearGradient></defs>
            <path d="M16 26H584 M16 64H584 M16 102H584 M16 140H584" stroke="#e5ebef" fill="none"/>
            <polygon points="16,150 {{ $line }} 584,150" fill="url(#serap-area)"/>
            <polyline points="{{ $line }}" stroke="#fb8411" stroke-width="3" stroke-linejoin="round" fill="none"/>
            @foreach($points as $i => $point)
              <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4" fill="#fb8411" stroke="white" stroke-width="1.5"><title>{{ $trend[$i]->period }} · {{ $money($trend[$i]->total_balance) }}</title></circle>
            @endforeach
          </svg>
          <figcaption><ol aria-label="Nilai saldo per periode">
            @foreach($trend as $entry)
              <li title="{{ $money($entry->total_balance) }}"><span aria-hidden="true">{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $entry->period)->locale('id')->translatedFormat('M y') }}</span><span class="sr-only">{{ $entry->period }}: {{ $money($entry->total_balance) }}</span></li>
            @endforeach
          </ol></figcaption>
        </figure>
      @else
        <p class="serap-chart-empty">Tren tersedia setelah dua periode diterbitkan.</p>
      @endif
    </section>
    <section class="panel serap-chart">
      <h2>Komposisi saldo</h2>
      <p>Saldo per kategori pada periode yang dipilih.</p>
      <div class="serap-mix">
        <div class="serap-donut" @if($stops) style="background: conic-gradient({{ implode(', ', $stops) }})" @endif>
          <div><strong class="numeric">{{ $amounts ? $money($total) : '—' }}</strong><small>Total saldo</small></div>
        </div>
        <ul class="serap-mix-list">
          @foreach($categoryTotals as $key => $amount)
            <li><span aria-hidden="true" style="background:{{ $colors[$key] }}"></span><strong>{{ $key }}</strong><small>{{ isset($shares[$key]) ? number_format($shares[$key], 1, ',', '.') . '%' : '—' }}</small><b class="numeric">{{ $money($amount) }}</b></li>
          @endforeach
        </ul>
      </div>
    </section>
  </div>

  <div class="serap-summary">
    <section class="panel serap-chart">
      <h2>Rekonsiliasi saldo</h2>
      <dl class="compare-list">
        <div class="compare-row"><dt>Rincian terbit</dt><dd class="numeric">{{ $money($snapshot?->total_balance) }}</dd></div>
        <div class="compare-row"><dt>Saldo induk EFS</dt><dd class="numeric">{{ $money($snapshot?->parent_total) }}</dd></div>
        <div class="compare-row"><dt>Selisih</dt><dd class="numeric">{{ $money($snapshot?->difference_amount) }}</dd></div>
      </dl>
    </section>
    <section class="panel serap-chart">
      <h2>Jumlah akun</h2>
      <strong class="serap-stat numeric">{{ $accountRows?->count() ?? '—' }}</strong>
      <p>{{ $accountRows ? $accountRows->where('source', 'carried_forward')->count().' akun dibawa dari basis.' : 'Belum ada akun terbit.' }}</p>
      <a class="button secondary" href="#data-saldo">Lihat data saldo</a>
    </section>
    <section class="panel serap-insight">
      <h2>Insight</h2>
      <strong class="serap-stat numeric">{{ $money($delta) }}</strong>
      <p>{{ $delta === null ? 'Belum ada periode pembanding untuk kategori ini.' : 'Selisih saldo '.$category.' dari periode terbit sebelumnya.' }}</p>
    </section>
  </div>
</div>

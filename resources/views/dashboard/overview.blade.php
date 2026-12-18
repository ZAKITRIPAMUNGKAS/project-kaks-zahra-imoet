@php
  $money = static function (?string $amount): string {
    $formatted = \App\Support\Rupiah::format($amount);

    return str_ends_with($formatted, ',00') ? substr($formatted, 0, -3) : $formatted;
  };
  $compact = static function (string|float|null $amount) use ($money): string {
    if ($amount === null) { return '—'; }
    $value = (float) $amount;
    $abs = abs($value);
    $sign = $value < 0 ? '−' : '';
    if ($abs >= 1e12) { return $sign.number_format($abs / 1e12, 2, ',', '.').' T'; }
    if ($abs >= 1e9) { return $sign.number_format($abs / 1e9, 2, ',', '.').' M'; }
    if ($abs >= 1e6) { return $sign.number_format($abs / 1e6, 2, ',', '.').' jt'; }
    return is_string($amount) ? substr($money($amount), 3) : $sign.number_format($abs, 2, ',', '.');
  };
  // Signed percentage display: ['text' => '+0,8%', 'dir' => 'up'|'down'|'flat'] or null when unavailable.
  $percent = static function (?string $value): ?array {
    if ($value === null) { return null; }
    $rounded = round((float) $value, 1);
    if ($rounded == 0.0) { return ['text' => '0,0%', 'dir' => 'flat']; }
    $dir = $rounded > 0 ? 'up' : 'down';
    return ['text' => ($dir === 'up' ? '+' : '−').number_format(abs($rounded), 1, ',', '.').'%', 'dir' => $dir];
  };

  $amounts = array_filter($categoryTotals, static fn ($amount) => $amount !== null);
  $total = array_reduce($amounts, static fn ($sum, $amount) => bcadd($sum, $amount, 2), '0.00');
  $shareable = bccomp($total, '0', 2) > 0 && !array_filter($amounts, static fn ($amount) => bccomp($amount, '0', 2) < 0);
  $shares = [];
  $colors = ['BK' => '#ff8a12', 'BT' => '#138b99', 'BL' => '#b7e4e8'];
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

  $daily = $frequency === 'harian';
  $pointLabel = static function ($entry, string $format) use ($daily, $periodLabel): string {
    if (! $daily) { return $periodLabel($entry->period, $format); }
    $dateFormat = ['M Y' => 'd M Y', 'M' => 'd M', 'Y' => 'Y'][$format] ?? $format;
    return $entry->balanceDate()->locale('id')->translatedFormat($dateFormat);
  };

  // Trend: plot in a 0..100 box; dots, axis labels are HTML so they never stretch.
  $points = [];
  $yTicks = [];
  $curve = '';
  if ($trend->count() > 1) {
    $base = $trend->first()->total_balance;
    $values = $trend->map(static fn ($entry) => (float) bcsub($entry->total_balance, $base, 2));
    $lo = $values->min();
    $hi = $values->max();
    $balance = (float) $base;
    $range = max(($hi - $lo) / 3, abs($balance) * 1e-12, .01);
    $magnitude = 10 ** floor(log10($range));
    $ratio = $range / $magnitude;
    $step = $magnitude * ($ratio <= 1 ? 1 : ($ratio <= 2 ? 2 : ($ratio <= 5 ? 5 : 10)));
    $floor = floor(($balance + $lo) / $step) * $step;
    if ($floor + 3 * $step >= $balance + $hi) {
      $floor -= $step;
    }
    $lo = $floor - $balance;
    $hi = $lo + 4 * $step;
    $last = $trend->count() - 1;
    foreach ($trend as $i => $entry) {
      $points[] = ['x' => round($i * 100 / $last, 3), 'y' => round(($hi - $values[$i]) / ($hi - $lo) * 100, 3)];
    }
    $curve = 'M'.$points[0]['x'].' '.$points[0]['y'];
    $slope = static function (array $points, int $i) use ($last): float {
      $before = $i > 0 ? $points[$i]['y'] - $points[$i - 1]['y'] : null;
      $after = $i < $last ? $points[$i + 1]['y'] - $points[$i]['y'] : null;
      if ($before === null || $after === null) { return $before ?? $after; }
      return $before * $after > 0 ? 2 * $before * $after / ($before + $after) : 0;
    };
    $third = 100 / $last / 3;
    for ($i = 1; $i <= $last; $i++) {
      $a = $points[$i - 1];
      $b = $points[$i];
      $curve .= ' C'.round($a['x'] + $third, 3).' '.round($a['y'] + $slope($points, $i - 1) / 3, 3)
        .' '.round($b['x'] - $third, 3).' '.round($b['y'] - $slope($points, $i) / 3, 3).' '.$b['x'].' '.$b['y'];
    }
    $area = $curve.' L100 100 L0 100 Z';
    foreach (range(0, 4) as $k) {
      $yTicks[] = ['y' => $k * 25, 'label' => $compact($floor + (4 - $k) * $step)];
    }
    $previous = $trend->get($last - 1);
    $current = $trend->get($last);
    $delta = bcsub($current->total_balance, $previous->total_balance, 2);
    $deltaPct = bccomp($previous->total_balance, '0', 2) !== 0 ? $percent(bcdiv(bcmul($delta, '100', 2), ltrim($previous->total_balance, '-'), 4)) : null;
  } else {
    $delta = null;
    $deltaPct = null;
  }

  // Insight: derived only from the contract values and the trend.
  $categoryPct = $daily ? $deltaPct : $percent($categoryChanges[$category] ?? null);
  $comparedTo = $daily
    ? ($delta !== null ? 'tanggal terbit sebelumnya ('.$pointLabel($previous, 'M Y').')' : null)
    : ($categoryPct ? 'bulan sebelumnya' : 'periode terbit sebelumnya');
  $insightHeadline = $categoryPct['text'] ?? ($delta !== null ? $money($delta) : '—');
  $insightVerb = $delta === null ? null : [1 => 'meningkat', -1 => 'menurun', 0 => 'tidak berubah'][bccomp($delta, '0', 2)];
  $categoryUrl = static fn (string $key) => route('dashboard', (
    $category === $key && $snapshot ? ['snapshot' => $snapshot->id] : ['category' => $key, 'period' => $displayPeriod]
  ) + $filters);
@endphp

<div class="serap-overview">
  <section class="serap-balances" aria-label="Saldo per kategori">
    @foreach($categoryTotals as $key => $amount)
      @php
        $pill = $percent($categoryChanges[$key] ?? null);
        $coverage = $categoryCoverage->get($key);
      @endphp
      <a class="serap-balance panel" href="{{ $categoryUrl($key) }}" @if($category === $key) aria-current="true" @endif>
        <span class="serap-balance-label">
          <img class="serap-balance-icon" src="{{ asset('images/figcraft/ikon-'.strtolower($key).'.png') }}" width="34" height="34" alt="">
          Saldo {{ $categoryLabel($key) }}
        </span>
        <strong class="serap-balance-value numeric">{{ $money($amount) }}</strong>
        @if($amount === null)
          <span class="serap-balance-note">Belum ada saldo terbit</span>
        @else
          <span class="serap-compare">
            @if($pill)
              <span class="serap-delta serap-delta-{{ $pill['dir'] }}">{{ $pill['text'] }}</span>
              <span>vs. periode sebelumnya</span>
            @else
              @php
                $first = $coverage['first'];
                $asOf = $coverage['asOf'];
              @endphp
              @if($asOf === null)
                <span>{{ $periodLabel($coverage['period']) }}</span>
              @elseif($first->isSameDay($asOf))
                <span>Saldo per {{ $asOf->locale('id')->translatedFormat('j M Y') }}</span>
              @else
                @php
                  $startFormat = $first->isSameMonth($asOf) ? 'j' : ($first->isSameYear($asOf) ? 'j M' : 'j M Y');
                @endphp
                <span>Data {{ $first->locale('id')->translatedFormat($startFormat) }}–{{ $asOf->locale('id')->translatedFormat('j M Y') }}</span>
              @endif
            @endif
          </span>
        @endif
      </a>
    @endforeach
  </section>

  <div class="serap-charts">
    <section class="panel serap-chart serap-trend-card">
      @include('dashboard.chart-info', ['label' => 'tren saldo', 'description' => 'Grafik menggunakan saldo akhir setiap periode yang diterbitkan.'])
      <h2>Tren saldo {{ $categoryLabel($category) }}</h2>
      <p>{{ $daily ? 'Saldo pada hingga 8 tanggal terbit terakhir.' : 'Perbandingan saldo hingga 6 periode terbit terakhir.' }}</p>
      @if($points)
        <figure class="serap-trend">
          <div class="serap-trend-tip" aria-live="polite">
            <strong class="numeric">{{ $money($current->total_balance) }}</strong>
            @if($deltaPct)<span class="serap-tip-{{ $deltaPct['dir'] }}">{{ $deltaPct['text'] }} dari {{ $pointLabel($previous, 'M Y') }}</span>@else<span>{{ $pointLabel($current, 'M Y') }}</span>@endif
          </div>
          <div class="serap-trend-plot" role="group" aria-label="Tren saldo {{ $categoryLabel($category) }} per periode">
            @foreach($yTicks as $tick)
              <span class="serap-ytick" style="top: {{ $tick['y'] }}%">{{ $tick['label'] }}</span>
            @endforeach
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
              <defs><linearGradient id="serap-area" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#ffad58"/><stop offset="1" stop-color="#fff5ea"/></linearGradient></defs>
              @foreach($yTicks as $tick)<line x1="-1.5" x2="100.5" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" stroke="#edf1f3" vector-effect="non-scaling-stroke"/>@endforeach
              <path d="{{ $area }}" fill="url(#serap-area)"/>
              <path d="{{ $curve }}" stroke="#fb8411" stroke-width="2.5" stroke-linecap="round" fill="none" vector-effect="non-scaling-stroke"/>
            </svg>
            @foreach($points as $i => $point)
              <button type="button" class="serap-dot" style="left: {{ $point['x'] }}%; top: {{ $point['y'] }}%"
                data-period="{{ $pointLabel($trend[$i], 'M Y') }}" data-balance="{{ $money($trend[$i]->total_balance) }}"
                aria-label="{{ $pointLabel($trend[$i], 'M Y') }} · {{ $money($trend[$i]->total_balance) }}"></button>
              <span class="serap-xtick" style="left: {{ $point['x'] }}%" aria-hidden="true">{{ $pointLabel($trend[$i], 'M') }}<span class="serap-xtick-year"> {{ $pointLabel($trend[$i], 'Y') }}</span></span>
            @endforeach
          </div>
          <figcaption class="sr-only"><ol>
            @foreach($trend as $entry)<li>{{ $pointLabel($entry, 'M Y') }}: {{ $money($entry->total_balance) }}</li>@endforeach
          </ol></figcaption>
        </figure>
      @else
        <p class="serap-chart-empty">Tren tersedia setelah dua periode diterbitkan.</p>
      @endif
    </section>
    <section class="panel serap-chart serap-composition" aria-labelledby="serap-composition-title">
      @include('dashboard.chart-info', ['label' => 'komposisi saldo', 'description' => 'Porsi Beban Kantor (BK), Beban Teknologi dan Telekomunikasi (BT), dan Beban Lainnya (BL) dihitung dari total saldo pada periode terpilih.'])
      <h2 id="serap-composition-title">Komposisi saldo</h2>
      <p>Proporsi saldo per kategori.</p>
      <div class="serap-mix">
        <div class="serap-donut" @if($stops) style="background: conic-gradient({{ implode(', ', $stops) }})" @endif>
          <div><strong class="numeric" @if($amounts) title="{{ $money($total) }}" @endif>{{ $amounts ? 'Rp '.$compact($total) : '—' }}</strong><small>Total saldo</small></div>
        </div>
        <ul class="serap-mix-list">
          @foreach($categoryTotals as $key => $amount)
            <li><span aria-hidden="true" style="background:{{ $colors[$key] }}"></span><strong>{{ $categoryLabel($key) }}</strong><small>{{ isset($shares[$key]) ? number_format($shares[$key], 1, ',', '.') . '%' : '—' }}</small><b class="numeric">{{ $money($amount) }}</b></li>
          @endforeach
        </ul>
      </div>
    </section>
  </div>

  @if($snapshot)
  <div class="serap-summary">
    <section class="panel serap-recon" aria-labelledby="serap-recon-title">
      <header class="serap-recon-head">
        <h2 id="serap-recon-title">Rekonsiliasi saldo</h2>
        @if($snapshot->effective_on)
          <p>Efektif <time datetime="{{ $snapshot->effective_on->toDateString() }}">{{ $snapshot->effective_on->locale('id')->translatedFormat('d F Y') }}</time></p>
        @endif
      </header>
      <dl class="serap-recon-list">
        <div><dt>Rincian terbit</dt><dd class="numeric">{{ $money($snapshot->total_balance) }}</dd></div>
        <div><dt>Alokasi</dt><dd class="numeric">{{ $money($snapshot->parent_total) }}</dd></div>
        <div><dt>Terpakai</dt><dd class="numeric">{{ $money($snapshot->parent_total === null ? null : bcsub((string) $snapshot->parent_total, (string) $snapshot->total_balance, 2)) }}</dd></div>
      </dl>
    </section>

    @if($insightVerb)
      <section class="serap-insight" aria-labelledby="serap-insight-title">
        <span class="serap-insight-tag" id="serap-insight-title"><x-icon name="sparkles" />Insight</span>
        <strong class="serap-insight-value numeric">{{ $insightHeadline }}</strong>
        <p class="serap-insight-lead">Saldo {{ $categoryLabel($category) }} {{ $insightVerb }} dibandingkan {{ $comparedTo }}.</p>
        @if($categoryPct || $updatedCount > 0)
          <p class="serap-insight-detail">
            @if($categoryPct)Selisih {{ $money($delta) }} dari {{ $daily ? 'tanggal' : 'periode' }} terbit sebelumnya.@endif
            @if($updatedCount > 0) {{ $updatedCount }} akun berubah setelah jurnal.@endif
          </p>
        @endif
        <nav class="serap-insight-pages" aria-label="Kategori insight">
          @foreach(array_keys($categoryTotals) as $key)
            <a href="{{ $categoryUrl($key) }}" aria-label="Insight {{ $categoryLabel($key) }}" @if($category === $key) aria-current="true" @endif></a>
          @endforeach
        </nav>
      </section>
    @endif
  </div>
  @endif
</div>

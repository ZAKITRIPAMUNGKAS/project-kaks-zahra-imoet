(() => {
  'use strict';

  const $ = (id) => document.getElementById(id);
  const steps = ['impor', 'pemetaan', 'tinjau', 'terbitkan'];
  const labels = { ringkasan: 'Ringkasan', riwayat: 'Riwayat penerbitan', impor: 'Unggah sumber', pemetaan: 'Pemetaan', tinjau: 'Tinjau saldo', terbitkan: 'Terbitkan saldo' };
  const periods = { nov: 'November 2026', okt: 'Oktober 2026' };
  const accounts = [
    ['01.001', 'Operasional wilayah'], ['01.002', 'Program layanan'],
    ['01.003', 'Dukungan operasional'], ['01.004', 'Pengembangan kanal'],
  ];
  // Synthetic data; no persistence, file ingestion, or financial publishing.
  const nov = { BK: [412600000, 308400000, 184000000, 335000000], BT: [297000000, 209500000, 118000000, 144000000], BL: [98000000, 74000000, 52000000, 68000000] };
  const oct = { BK: [391000000, 301000000, 184000000, 328000000], BT: [284000000, 202000000, 116000000, 140000000], BL: [91000000, 72000000, 48000000, 64000000] };
  const previousBK = [400000000, 306000000, 184000000, 331000000];
  const versions = [
    { period: 'nov', category: 'BK', revision: 'v02', active: true },
    { period: 'nov', category: 'BK', revision: 'v01', active: false },
    { period: 'nov', category: 'BT', revision: 'v01', active: true },
    { period: 'nov', category: 'BL', revision: 'v01', active: true },
    ...['BK', 'BT', 'BL'].map(category => ({ period: 'okt', category, revision: 'v01', active: false })),
  ];
  const views = [...document.querySelectorAll('[data-view]')];
  const tiles = [...document.querySelectorAll('[data-category]')];
  const workflow = document.querySelector('[data-workflow]');
  const ack = $('acknowledge');
  const advance = $('confirm-step');
  const dialog = $('publish-dialog');
  const idr = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const rupiah = (value) => 'Rp ' + idr.format(value);
  let route = 'ringkasan';
  let selected = versions[0];
  let sample = 'empty';
  let reached = 0;

  const values = ({ period, category, revision }) => period === 'okt' ? oct[category] : category === 'BK' && revision === 'v01' ? previousBK : nov[category];
  const total = (v) => values(v).reduce((sum, amount) => sum + amount, 0);
  const rowsFor = (v) => {
    const amounts = values(v);
    return accounts.map(([code, name], i) => ({ code, name, amount: amounts[i], source: v === versions[0] && i === 2 ? 'Dibawa dari v01' : 'EFS setelah jurnal' }));
  };

  function cell(row, text, className) {
    const td = row.insertCell();
    td.textContent = text;
    if (className) td.className = className;
    return td;
  }

  function renderRows() {
    const query = $('search').value.trim().toLocaleLowerCase('id');
    const rows = rowsFor(selected).filter(({ code, name }) => !query || `${code} ${name}`.toLocaleLowerCase('id').includes(query));
    const body = $('accounts');
    body.replaceChildren();
    for (const { code, name, amount, source } of rows) {
      const row = body.insertRow();
      cell(row, code, 'account-code');
      const provenance = document.createElement('small');
      provenance.className = 'provenance-inline';
      provenance.textContent = source;
      cell(row, name).append(provenance);
      cell(row, rupiah(amount), 'numeric amount');
      cell(row, source, 'provenance');
    }
    $('balance-table').hidden = rows.length === 0;
    $('search-empty').hidden = rows.length !== 0;
    $('account-count').textContent = `${rows.length} dari ${accounts.length} akun ditampilkan`;
  }

  function renderDistribution(rows) {
    const step = Math.max(25000000, Math.ceil(Math.max(...rows.map(row => row.amount)) / 100000000) * 25000000);
    const scale = document.createDocumentFragment();
    for (let i = 4; i >= 0; i--) {
      const tick = document.createElement('span');
      tick.textContent = idr.format(i * step / 1000000);
      scale.append(tick);
    }
    $('chart-scale').replaceChildren(scale);

    const compact = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const plot = document.createDocumentFragment();
    for (const { code, name, amount } of [...rows].sort((a, b) => b.amount - a.amount)) {
      const item = document.createElement('li');
      item.className = 'chart-item';
      item.setAttribute('aria-label', `${code} ${name}: ${rupiah(amount)}`);
      item.title = `${name} · ${rupiah(amount)}`;
      const caption = document.createElement('span');
      caption.className = 'chart-caption numeric';
      caption.textContent = compact.format(amount / 1000000);
      const column = document.createElement('span');
      column.className = 'chart-column';
      column.setAttribute('aria-hidden', 'true');
      const fill = document.createElement('span');
      fill.className = 'chart-fill';
      fill.style.setProperty('--bar-ratio', `${100 * amount / (4 * step)}%`);
      column.append(fill);
      const label = document.createElement('span');
      label.className = 'chart-code';
      label.textContent = code;
      item.append(caption, column, label);
      plot.append(item);
    }
    $('balance-chart').replaceChildren(plot);
    $('chart-period').textContent = `${selected.category} · ${periods[selected.period]}`;
  }

  function renderOverview() {
    $('period').value = selected.period;
    $('overview-meta').textContent = `${periods[selected.period]} · Versi ${selected.active ? 'terbit' : 'tersimpan'} ${selected.revision}`;
    $('historical').hidden = selected.active;
    $('balance-label').textContent = `Saldo tersedia · ${selected.category}`;
    $('balance-value').textContent = rupiah(total(selected));
    $('balance-meta').textContent = `Saldo setelah jurnal · ${selected.revision}`;
    const categoryValues = tiles.map((tile) => {
      const category = tile.dataset.category;
      tile.setAttribute('aria-pressed', String(category === selected.category));
      return total(category === selected.category ? selected : versions.find(v => v.period === selected.period && v.category === category));
    });
    const largest = Math.max(...categoryValues);
    tiles.forEach((tile, i) => {
      tile.querySelector('strong').textContent = rupiah(categoryValues[i]);
      tile.querySelector('.category-fill').style.setProperty('--bar-ratio', `${100 * categoryValues[i] / largest}%`);
    });
    const rows = rowsFor(selected);
    const sourced = rows.filter(row => row.source === 'EFS setelah jurnal').length;
    const percentage = `${Math.round(100 * sourced / rows.length)}%`;
    $('source-ratio').textContent = percentage;
    $('source-caption').textContent = `${sourced} dari ${rows.length} akun bersumber dari EFS`;
    $('source-fill').style.setProperty('--bar-ratio', percentage);
    $('snapshot-accounts').textContent = idr.format(rows.length);
    $('snapshot-carried').textContent = idr.format(rows.length - sourced);
    $('story-version').textContent = selected.revision;
    $('story-period').textContent = `${selected.category} · ${periods[selected.period]} · ${selected.active ? 'Versi terbit' : 'Versi tersimpan'}`;
    renderDistribution(rows);
    renderRows();
  }

  function renderHistory() {
    const filter = $('history-category').value;
    const body = $('versions');
    body.replaceChildren();
    for (const version of versions) {
      if (filter !== 'all' && filter !== version.category) continue;
      const row = body.insertRow();
      cell(row, periods[version.period]);
      cell(row, version.category, 'account-code');
      cell(row, version.revision, 'numeric');
      const status = document.createElement('span');
      status.className = `pill ${version.active ? 'success' : 'neutral'}`;
      status.textContent = version.active ? 'Versi aktif' : 'Tersimpan';
      row.insertCell().append(status);
      const link = document.createElement('a');
      link.href = '#ringkasan';
      link.className = 'button quiet';
      link.textContent = `Lihat ${version.revision}`;
      link.setAttribute('aria-label', `Lihat ${version.category} ${version.revision}, ${periods[version.period]}`);
      link.addEventListener('click', (event) => {
        event.preventDefault();
        selected = version;
        $('search').value = '';
        go('ringkasan');
      });
      row.insertCell().append(link);
    }
  }

  function render(next, moveFocus) {
    const step = steps.indexOf(next);
    route = next;
    document.querySelector('.app').dataset.route = route;
    workflow.hidden = step === -1;
    for (const view of views) view.hidden = view.dataset.view !== route;
    for (const link of document.querySelectorAll('[data-nav]')) {
      if (link.dataset.nav === (step === -1 ? route : 'impor')) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    }
    document.querySelectorAll('[data-step]').forEach((li, i) => {
      li.classList.toggle('complete', i < step);
      if (i === step) li.setAttribute('aria-current', 'step');
      else li.removeAttribute('aria-current');
    });
    $('crumb').textContent = labels[route];
    if (route === 'ringkasan') renderOverview();
    if (route === 'riwayat') renderHistory();
    if (moveFocus) {
      const view = views.find(el => el.dataset.view === route);
      view.querySelector('h1').focus({ preventScroll: true });
      window.scrollTo(0, 0);
    }
  }

  function go(next, moveFocus = true) {
    let step = steps.indexOf(next);
    if (!Object.hasOwn(labels, next) || step > reached || (step === 3 && !ack.checked)) next = 'ringkasan';
    const hash = '#' + next;
    if (location.hash !== hash) history[moveFocus ? 'pushState' : 'replaceState'](null, '', hash);
    render(next, moveFocus);
  }

  function syncLocation(moveFocus) {
    const target = location.hash.slice(1);
    if (target !== 'main') go(target || 'ringkasan', moveFocus);
  }

  window.addEventListener('hashchange', () => syncLocation(true));
  document.querySelector('.skip-link').addEventListener('click', (event) => {
    event.preventDefault();
    $('main').focus();
  });
  $('period').addEventListener('change', () => {
    selected = versions.find(v => v.period === $('period').value && v.category === selected.category);
    $('export-error').hidden = true;
    renderOverview();
  });
  for (const tile of tiles) tile.addEventListener('click', () => {
    if (tile.dataset.category === selected.category) return;
    selected = versions.find(v => v.period === selected.period && v.category === tile.dataset.category);
    $('search').value = '';
    renderOverview();
  });
  $('search').addEventListener('input', renderRows);
  $('clear-search').addEventListener('click', () => { $('search').value = ''; renderRows(); $('search').focus(); });
  $('history-category').addEventListener('change', renderHistory);

  $('export').addEventListener('click', () => {
    if (!window.TSV2XLSX) { $('export-error').hidden = false; return; }
    $('export-error').hidden = true;
    const rows = [['Kode', 'Nama akun', 'Saldo (Rp)', 'Sumber saldo'], ...rowsFor(selected).map(r => [r.code, r.name, r.amount, r.source])];
    const data = rows.map(row => row.join('\t')).join('\n');
    const bytes = window.TSV2XLSX.convert(data, { header: true, sheetName: selected.category });
    const href = URL.createObjectURL(new Blob([bytes], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
    const link = document.createElement('a');
    link.href = href;
    link.download = `saldo-${selected.category}-${selected.period}-2026-${selected.revision}.xlsx`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(href), 1000);
  });

  function sampleState(next) {
    sample = next;
    const button = $('sample');
    const zone = $('sample-zone');
    zone.dataset.state = next;
    zone.setAttribute('aria-busy', String(next === 'loading'));
    button.disabled = next === 'loading';
    $('upload-form').querySelector('[type="submit"]').disabled = next === 'loading';
    $('sample-loading').hidden = next !== 'loading';
    if (next === 'ready') {
      $('sample-name').textContent = 'efs-bk-november.tsv';
      $('sample-meta').textContent = 'Contoh EFS · UTF-16LE · BK';
      button.textContent = 'Lepas berkas contoh';
    } else {
      $('sample-name').textContent = 'Gunakan berkas simulasi';
      $('sample-meta').textContent = next === 'loading' ? 'Menyiapkan data simulasi…' : 'Tidak menerima unggahan berkas asli.';
      button.textContent = 'Gunakan contoh EFS';
    }
  }

  function updateAcknowledgement() {
    advance.setAttribute('aria-disabled', String(!ack.checked));
    $('publish-hint').hidden = ack.checked;
    if (ack.checked) advance.removeAttribute('aria-describedby');
    else advance.setAttribute('aria-describedby', 'publish-hint');
    if (!ack.checked) reached = Math.min(reached, 2);
  }

  $('sample').addEventListener('click', () => {
    $('sample-error').hidden = true;
    if (sample === 'ready') {
      sampleState('empty');
      reached = 0;
      ack.checked = false;
      updateAcknowledgement();
    } else if (sample === 'empty') {
      sampleState('loading');
      setTimeout(() => sampleState('ready'), 180);
    }
  });
  $('upload-form').addEventListener('submit', event => {
    event.preventDefault();
    if (sample === 'loading') return;
    if (sample !== 'ready') {
      $('sample-error').hidden = false;
      $('sample').focus();
      return;
    }
    reached = Math.max(reached, 1);
    go('pemetaan');
  });
  for (const button of document.querySelectorAll('[data-go]')) button.addEventListener('click', () => {
    const next = button.dataset.go;
    if (button.getAttribute('aria-disabled') === 'true') return;
    if (route === 'pemetaan' && next === 'tinjau') reached = Math.max(reached, 2);
    if (route === 'tinjau' && next === 'terbitkan' && ack.checked) reached = 3;
    go(next);
  });
  ack.addEventListener('change', updateAcknowledgement);
  $('open-publish').addEventListener('click', () => {
    if (route !== 'terbitkan' || !ack.checked) return;
    dialog.returnValue = '';
    dialog.showModal();
  });
  dialog.addEventListener('close', () => {
    if (dialog.returnValue !== 'publish' || route !== 'terbitkan' || !ack.checked) return;
    $('publication-success').hidden = false;
    $('history-category').value = 'all';
    reached = 0;
    ack.checked = false;
    updateAcknowledgement();
    sampleState('empty');
    go('riwayat');
  });
  syncLocation(false);
})();

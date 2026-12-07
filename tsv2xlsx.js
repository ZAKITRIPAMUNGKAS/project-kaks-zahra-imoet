/*
 * tsv2xlsx.js — konversi TSV ke file Excel (.xlsx) tanpa dependency.
 * Bekerja di browser (window.TSV2XLSX) maupun Node.js (require / CLI).
 *
 * CLI:  node tsv2xlsx.js input.tsv [output.xlsx] [--no-header] [--sheet "Nama"]
 */
(function (root, factory) {
  var api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.TSV2XLSX = api;
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  // ---------- Parsing TSV ----------
  // Mendukung field ber-quote ("...") yang berisi tab, newline, atau "" (escape quote),
  // seperti hasil copy/export dari Excel / Google Sheets.
  function parseTSV(text) {
    text = String(text).replace(/^\uFEFF/, ''); // buang BOM
    var rows = [], row = [], field = '', i = 0, n = text.length, inQuotes = false;
    while (i < n) {
      var c = text[i];
      if (inQuotes) {
        if (c === '"') {
          if (text[i + 1] === '"') { field += '"'; i += 2; continue; }
          inQuotes = false; i++; continue;
        }
        field += c; i++; continue;
      }
      if (c === '"' && field === '') { inQuotes = true; i++; continue; }
      if (c === '\t') { row.push(field); field = ''; i++; continue; }
      if (c === '\r' || c === '\n') {
        row.push(field); rows.push(row); row = []; field = '';
        i += (c === '\r' && text[i + 1] === '\n') ? 2 : 1;
        continue;
      }
      field += c; i++;
    }
    if (field !== '' || row.length) { row.push(field); rows.push(row); }
    return rows;
  }

  // ---------- Deteksi tipe sel ----------
  // Angka dikonversi ke numeric, KECUALI yang berawalan nol (kode, no. HP) atau
  // lebih dari 15 digit (NIK, no. rekening) agar tidak rusak di Excel.
  function toCell(v) {
    var s = v.trim();
    if (/^-?(0|[1-9]\d*)(\.\d+)?$/.test(s) && s.replace(/[-.]/g, '').length <= 15) {
      return { t: 'n', v: s };
    }
    return { t: 's', v: v };
  }

  // ---------- Util XML ----------
  function esc(s) {
    return String(s)
      .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\uFFFE\uFFFF]/g, '')
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function colName(idx) {
    var s = '';
    for (idx++; idx > 0; idx = Math.floor((idx - 1) / 26)) s = String.fromCharCode(65 + (idx - 1) % 26) + s;
    return s;
  }
  function safeSheetName(name) {
    name = String(name || 'Sheet1').replace(/[\\\/\?\*\[\]:]/g, '_').slice(0, 31);
    return name || 'Sheet1';
  }

  function sheetXML(rows, header) {
    var maxCols = rows.reduce(function (m, r) { return Math.max(m, r.length); }, 0);
    var widths = [];
    var out = [];
    rows.forEach(function (r, ri) {
      var cells = [];
      r.forEach(function (v, ci) {
        widths[ci] = Math.max(widths[ci] || 0, Math.min(60, v.length));
        if (v === '') return;
        var ref = colName(ci) + (ri + 1);
        var isHeader = header && ri === 0;
        var cell = isHeader ? { t: 's', v: v } : toCell(v);
        var style = isHeader ? ' s="1"' : '';
        if (cell.t === 'n') cells.push('<c r="' + ref + '"' + style + '><v>' + cell.v + '</v></c>');
        else cells.push('<c r="' + ref + '"' + style + ' t="inlineStr"><is><t xml:space="preserve">' + esc(cell.v) + '</t></is></c>');
      });
      out.push('<row r="' + (ri + 1) + '">' + cells.join('') + '</row>');
    });
    var cols = '';
    if (maxCols) {
      cols = '<cols>';
      for (var c = 0; c < maxCols; c++) cols += '<col min="' + (c + 1) + '" max="' + (c + 1) + '" width="' + Math.max(8, (widths[c] || 0) + 2) + '" customWidth="1"/>';
      cols += '</cols>';
    }
    var freeze = header && rows.length > 1
      ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
      : '';
    var filter = header && rows.length && maxCols
      ? '<autoFilter ref="A1:' + colName(maxCols - 1) + rows.length + '"/>' : '';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
      '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
      freeze + cols + '<sheetData>' + out.join('') + '</sheetData>' + filter + '</worksheet>';
  }

  function buildFiles(rows, opts) {
    var sheetName = safeSheetName(opts.sheetName);
    var header = opts.header !== false;
    var defName = header && rows.length && rows[0].length
      ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' +
        esc(sheetName.replace(/'/g, "''")) + '\'!$A$1:$' +
        colName(rows.reduce(function (m, r) { return Math.max(m, r.length); }, 0) - 1) + '$' + rows.length +
        '</definedName></definedNames>'
      : '';
    return [
      ['[Content_Types].xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
        '<Default Extension="xml" ContentType="application/xml"/>' +
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
        '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' +
        '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        '</Types>'],
      ['_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
        '</Relationships>'],
      ['xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
        '<sheets><sheet name="' + esc(sheetName) + '" sheetId="1" r:id="rId1"/></sheets>' + defName + '</workbook>'],
      ['xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' +
        '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' +
        '</Relationships>'],
      ['xl/styles.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
        '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>' +
        '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>' +
        '<fill><patternFill patternType="solid"><fgColor rgb="FFDDEBF7"/><bgColor indexed="64"/></patternFill></fill></fills>' +
        '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' +
        '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
        '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
        '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>' +
        '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' +
        '</styleSheet>'],
      ['xl/worksheets/sheet1.xml', sheetXML(rows, header)]
    ];
  }

  // ---------- ZIP writer (metode STORE, tanpa kompresi) ----------
  var CRC_TABLE = (function () {
    var t = new Uint32Array(256);
    for (var n = 0; n < 256; n++) {
      var c = n;
      for (var k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
      t[n] = c >>> 0;
    }
    return t;
  })();
  function crc32(bytes) {
    var c = 0xFFFFFFFF;
    for (var i = 0; i < bytes.length; i++) c = CRC_TABLE[(c ^ bytes[i]) & 0xFF] ^ (c >>> 8);
    return (c ^ 0xFFFFFFFF) >>> 0;
  }
  function utf8(s) { return new TextEncoder().encode(s); }

  function zip(files) {
    var parts = [], central = [], offset = 0;
    var now = new Date();
    var dosTime = (now.getHours() << 11) | (now.getMinutes() << 5) | (now.getSeconds() >> 1);
    var dosDate = ((now.getFullYear() - 1980) << 9) | ((now.getMonth() + 1) << 5) | now.getDate();
    files.forEach(function (f) {
      var name = utf8(f[0]), data = utf8(f[1]), crc = crc32(data);
      var lh = new DataView(new ArrayBuffer(30));
      lh.setUint32(0, 0x04034b50, true); lh.setUint16(4, 20, true); lh.setUint16(6, 0x0800, true);
      lh.setUint16(8, 0, true); lh.setUint16(10, dosTime, true); lh.setUint16(12, dosDate, true);
      lh.setUint32(14, crc, true); lh.setUint32(18, data.length, true); lh.setUint32(22, data.length, true);
      lh.setUint16(26, name.length, true); lh.setUint16(28, 0, true);
      parts.push(new Uint8Array(lh.buffer), name, data);

      var ch = new DataView(new ArrayBuffer(46));
      ch.setUint32(0, 0x02014b50, true); ch.setUint16(4, 20, true); ch.setUint16(6, 20, true);
      ch.setUint16(8, 0x0800, true); ch.setUint16(10, 0, true); ch.setUint16(12, dosTime, true);
      ch.setUint16(14, dosDate, true); ch.setUint32(16, crc, true); ch.setUint32(20, data.length, true);
      ch.setUint32(24, data.length, true); ch.setUint16(28, name.length, true);
      ch.setUint32(42, offset, true);
      central.push(new Uint8Array(ch.buffer), name);
      offset += 30 + name.length + data.length;
    });
    var cdSize = central.reduce(function (s, p) { return s + p.length; }, 0);
    var end = new DataView(new ArrayBuffer(22));
    end.setUint32(0, 0x06054b50, true);
    end.setUint16(8, files.length, true); end.setUint16(10, files.length, true);
    end.setUint32(12, cdSize, true); end.setUint32(16, offset, true);
    var all = parts.concat(central, [new Uint8Array(end.buffer)]);
    var total = all.reduce(function (s, p) { return s + p.length; }, 0);
    var out = new Uint8Array(total), pos = 0;
    all.forEach(function (p) { out.set(p, pos); pos += p.length; });
    return out;
  }

  /**
   * Konversi teks TSV menjadi bytes .xlsx (Uint8Array).
   * @param {string} tsv
   * @param {{header?: boolean, sheetName?: string}} [opts]
   *   header (default true): baris pertama ditebalkan, dibekukan, dan diberi filter.
   */
  function convert(tsv, opts) {
    opts = opts || {};
    return zip(buildFiles(parseTSV(tsv), opts));
  }

  var api = { parseTSV: parseTSV, convert: convert };

  // ---------- CLI ----------
  if (typeof require === 'function' && typeof module === 'object' && require.main === module) {
    var fs = require('fs'), path = require('path');
    var args = process.argv.slice(2), opts = {}, pos = [];
    for (var i = 0; i < args.length; i++) {
      if (args[i] === '--no-header') opts.header = false;
      else if (args[i] === '--sheet') opts.sheetName = args[++i];
      else pos.push(args[i]);
    }
    if (!pos[0]) {
      console.error('Pemakaian: node tsv2xlsx.js input.tsv [output.xlsx] [--no-header] [--sheet "Nama"]');
      process.exit(1);
    }
    var input = pos[0];
    var output = pos[1] || input.replace(/\.(tsv|txt|tab)$/i, '') + '.xlsx';
    if (!opts.sheetName) opts.sheetName = path.basename(input).replace(/\.[^.]+$/, '');
    fs.writeFileSync(output, convert(fs.readFileSync(input, 'utf8'), opts));
    console.log('OK: ' + output);
  }

  return api;
});

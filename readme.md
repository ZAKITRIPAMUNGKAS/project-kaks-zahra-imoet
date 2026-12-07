# Project Kaks Zahra Imoet

![GIF animasi dari Giphy](https://media.giphy.com/media/v1.Y2lkPTc5MGI3NjExYXUzc2wwdWk3eG12YmZpdmhrY3phMzVsczJkcTJqeHdtb28wZHJ0byZlcD12MV9naWZzX3NlYXJjaCZjdD1n/zYZt7wlp768dsI2hOl/giphy.gif)

## TSV → Excel

Konversi TSV ke `.xlsx` tanpa dependency (tanpa npm install, tanpa CDN).

- **Web:** buka `index.html` di browser → upload/seret file `.tsv` atau tempel data → **Unduh .xlsx**. Data diproses lokal di browser.
- **CLI:** `node tsv2xlsx.js input.tsv [output.xlsx] [--no-header] [--sheet "Nama"]`
- **Library:** `TSV2XLSX.convert(teksTsv, { header: true, sheetName: 'Data' })` → `Uint8Array` (.xlsx)

Perilaku:
- Mendukung field ber-quote (berisi tab/baris baru/`""`), BOM, dan line ending CRLF/LF.
- Angka otomatis jadi numerik, **kecuali** berawalan nol (`007`, `0812…`) atau > 15 digit (NIK, no. rekening) — tetap teks agar tidak rusak.
- Mode header: baris pertama tebal + berwarna, dibekukan (freeze), dan diberi filter. Lebar kolom menyesuaikan isi.

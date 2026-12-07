"""Browser checks for the offline Saldo SSE prototype: python design/test_midnight.py."""
from contextlib import contextmanager
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from threading import Thread
import unittest

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parent.parent
PAGE = '/design/dashboard-sse-prototype.html'


class Handler(SimpleHTTPRequestHandler):
    def do_GET(self):
        if self.path.split('?', 1)[0] not in {PAGE, '/design/midnight.css', '/design/midnight.js', '/tsv2xlsx.js'}:
            self.send_error(404)
            return
        super().do_GET()

    def log_message(self, *_):
        pass


@contextmanager
def server():
    with ThreadingHTTPServer(('127.0.0.1', 0), partial(Handler, directory=ROOT)) as http:
        thread = Thread(target=http.serve_forever, daemon=True)
        thread.start()
        try:
            yield f'http://127.0.0.1:{http.server_port}'
        finally:
            http.shutdown()
            thread.join()


class MidnightTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.server = server()
        cls.url = cls.server.__enter__() + PAGE
        cls.addClassCleanup(cls.server.__exit__, None, None, None)
        cls.pw = sync_playwright().start()
        cls.addClassCleanup(cls.pw.stop)
        cls.browser = cls.pw.chromium.launch()
        cls.addClassCleanup(cls.browser.close)

    def setUp(self):
        self.page = self.browser.new_page(viewport={'width': 1440, 'height': 960}, reduced_motion='reduce')
        self.addCleanup(self.page.close)
        self.page.goto(self.url)

    def button(self, name):
        return self.page.get_by_role('button', name=name, exact=True)

    def heading(self, name):
        return self.page.get_by_role('heading', name=name, exact=True)

    def begin_review(self):
        self.page.get_by_role('link', name='Impor data', exact=True).click()
        self.button('Gunakan contoh EFS').click()
        self.button('Lanjut ke pemetaan').click()
        self.button('Lanjut ke tinjauan').click()
        expect(self.heading('Tinjau saldo BK')).to_be_visible()

    def test_publish_requires_acknowledgement_and_dialog_confirmation(self):
        self.page.goto(self.url + '#terbitkan')
        expect(self.heading('Ringkasan saldo')).to_be_visible()
        self.begin_review()
        step = self.button('Lanjut ke penerbitan')
        expect(step).to_be_disabled()
        step.focus()
        expect(step).to_be_focused()
        self.page.keyboard.press('Enter')
        expect(self.heading('Tinjau saldo BK')).to_be_visible()
        expect(self.page.get_by_text('Centang pengakuan untuk melanjutkan.')).to_be_visible()
        acknowledgement = self.page.get_by_role('checkbox')
        acknowledgement.focus()
        self.page.keyboard.press('Space')
        expect(step).to_be_enabled()
        self.page.keyboard.press('Space')
        expect(step).to_be_disabled()
        acknowledgement.check()
        step.click()
        self.button('Terbitkan v02').click()
        dialog = self.page.get_by_role('dialog')
        expect(dialog).to_be_visible()
        self.page.keyboard.press('Escape')
        expect(dialog).not_to_be_visible()
        expect(self.button('Terbitkan v02')).to_be_focused()
        self.button('Terbitkan v02').click()
        dialog.get_by_role('button', name='Konfirmasi simulasi').click()
        expect(self.heading('Riwayat penerbitan')).to_be_visible()
        expect(self.page.get_by_text('Saldo BK v02 diterbitkan dalam simulasi.', exact=True)).to_be_visible()

    def test_data_search_empty_and_export(self):
        search = self.page.get_by_role('searchbox', name='Cari kode atau nama akun')
        search.fill('01.003')
        expect(self.page.get_by_role('row').filter(has_text='Dukungan operasional')).to_be_visible()
        expect(self.page.get_by_role('row').filter(has_text='Program layanan')).to_have_count(0)
        search.fill('tidak ditemukan')
        expect(self.heading('Tidak ada akun yang cocok')).to_be_visible()
        self.button('Bersihkan pencarian').click()
        with self.page.expect_download() as event:
            self.button('Ekspor Excel').click()
        self.assertTrue(event.value.suggested_filename.endswith('.xlsx'))
        self.assertEqual(Path(event.value.path()).read_bytes()[:4], b'PK\x03\x04')

    def test_layout_at_desktop_tablet_and_mobile(self):
        self.begin_review()
        for width in (1440, 768, 390):
            with self.subTest(width=width):
                self.page.set_viewport_size({'width': width, 'height': 900})
                expect(self.heading('Tinjau saldo BK')).to_be_visible()
                self.assertLessEqual(self.page.evaluate('document.documentElement.scrollWidth'), width)
                self.assertTrue(self.button('Lanjut ke penerbitan').is_visible())
        self.page.get_by_role('link', name='Ringkasan', exact=True).click()
        expect(self.heading('Ringkasan saldo')).to_be_visible()
        self.assertLessEqual(self.page.evaluate('document.documentElement.scrollWidth'), 390)
        self.assertTrue(self.page.locator('#balance-table').evaluate('el => el.scrollWidth === el.clientWidth'))
        self.assertGreaterEqual(self.page.locator('.topbar').bounding_box()['y'], 0)
        for value in self.page.locator('#categories strong').all():
            self.assertGreaterEqual(value.evaluate("el => parseFloat(getComputedStyle(el).fontSize)"), 14)

    def test_balance_chart_follows_category_and_period(self):
        plot = self.page.get_by_role('list', name='Saldo per akun')
        expect(plot.get_by_role('listitem')).to_have_count(4, timeout=1500)
        expect(plot.get_by_role('listitem').first).to_have_attribute('aria-label', '01.001 Operasional wilayah: Rp 412.600.000')
        self.page.locator('[data-category="BT"]').click()
        expect(plot.get_by_role('listitem').first).to_have_attribute('aria-label', '01.001 Operasional wilayah: Rp 297.000.000')
        expect(self.page.locator('#balance-value')).to_have_text('Rp 768.500.000')
        self.page.get_by_role('combobox', name='Periode', exact=True).select_option('okt')
        expect(plot.get_by_role('listitem').first).to_have_attribute('aria-label', '01.001 Operasional wilayah: Rp 284.000.000')

    def test_upload_validation_recovery_and_historical_version(self):
        self.page.get_by_role('link', name='Impor data', exact=True).click()
        self.button('Lanjut ke pemetaan').click()
        expect(self.page.get_by_text('Berkas contoh belum dipilih.')).to_be_visible()
        self.button('Gunakan contoh EFS').click()
        expect(self.page.get_by_text('efs-bk-november.tsv')).to_be_visible()
        expect(self.page.get_by_text('Berkas contoh belum dipilih.')).not_to_be_visible()
        self.page.get_by_role('link', name='Riwayat', exact=True).click()
        self.page.get_by_role('link', name='Lihat BK v01, November 2026', exact=True).click()
        expect(self.page.get_by_text('Anda melihat versi lama.')).to_be_visible()
        expect(self.page.locator('#balance-value')).to_have_text('Rp 1.221.000.000')


if __name__ == '__main__':
    unittest.main(verbosity=2)

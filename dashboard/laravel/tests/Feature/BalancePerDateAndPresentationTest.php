<?php

namespace Tests\Feature;

use App\Models\BudgetGroup;
use App\Models\Snapshot;
use App\Models\User;
use App\Services\BalanceTimeline;
use App\Services\PublicationService;
use App\Services\SpreadsheetReader;
use App\Support\Presentation\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use ZipArchive;

class BalancePerDateAndPresentationTest extends TestCase
{
    use RefreshDatabase;

    private PublicationService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PublicationService::class);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => true, 'name' => 'Admin Serap']);

        $mapping = $this->service->proposeMapping($this->admin, 'BK', [
            ['efs_task_number' => '01.001', 'rekap_code' => '5060030001', 'account_name' => 'Beban Kertas'],
        ]);
        $this->service->activateMapping($this->admin, $mapping);
    }

    public function test_timeline_keeps_one_snapshot_per_date_using_the_latest_version(): void
    {
        $this->publish('2026-11', '2026-11-28', '100.00');
        $this->publish('2026-12', '2026-12-10', '200.00');
        $latest = $this->publish('2026-12', '2026-12-10', '250.00');
        $this->publish('2026-12', '2026-12-14', '300.00');

        $timeline = app(BalanceTimeline::class)->forCategory('BK', Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        $this->assertSame(['2026-12-10', '2026-12-14'], $timeline->map(fn (Snapshot $s) => $s->balanceDate()->toDateString())->all());
        $this->assertSame($latest->id, $timeline->first()->id);

        $changes = app(BalanceTimeline::class)->withChanges($timeline);
        $this->assertNull($changes[0]['change']);
        $this->assertSame('50.00', $changes[1]['change']);
    }

    public function test_dashboard_lists_balance_per_date_and_supports_daily_frequency(): void
    {
        $this->publish('2026-11', '2026-11-28', '100.00');
        $this->publish('2026-12', '2026-12-10', '200.00');
        $this->publish('2026-12', '2026-12-14', '300.00');

        $this->actingAs($this->admin)
            ->get(route('dashboard', ['category' => 'BK']))
            ->assertOk()
            ->assertSee('Saldo per tanggal')
            ->assertSee('10 Desember 2026')
            ->assertSee('14 Desember 2026')
            ->assertDontSee('28 November 2026');

        $this->actingAs($this->admin)
            ->get(route('dashboard', ['category' => 'BK', 'freq' => 'harian']))
            ->assertOk()
            ->assertSee('28 November 2026')
            ->assertSee('tanggal terbit sebelumnya')
            ->assertSee('<option value="harian" selected>', false);
    }

    public function test_account_detail_hides_the_allocation_component(): void
    {
        $snapshot = $this->publish('2026-12', '2026-12-10', '200.00');
        $row = $snapshot->rows()->where('is_subtotal', false)->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('balances.detail', ['snapshot' => $snapshot->id, 'row' => $row->id]))
            ->assertOk()
            ->assertSee('Komponen EFS')
            ->assertSee('Funds Available (Setelah Jurnal Manual)')
            ->assertDontSee('<dt>Alokasi</dt>', false);
    }

    public function test_presentation_download_contains_slides_for_the_selected_range(): void
    {
        $this->publish('2026-11', '2026-11-28', '100.00');
        $this->publish('2026-12', '2026-12-10', '200.00');
        $this->publish('2026-12', '2026-12-14', '1415212228.00');
        $visitor = User::factory()->create(['role' => User::ROLE_VISITOR, 'is_active' => true]);

        $this->actingAs($visitor)->get(route('presentation'))->assertOk()->assertSee('Unduh PPT');

        $response = $this->actingAs($visitor)->get(route('presentation.download', [
            'dari' => '2026-12-01', 'sampai' => '2026-12-31', 'kategori' => ['BK'],
        ]));

        $response->assertOk()->assertDownload('laporan-saldo-sse-2026-12-01-sd-2026-12-31.pptx');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));

        $slides = [];
        for ($i = 1; ($xml = $zip->getFromName("ppt/slides/slide{$i}.xml")) !== false; $i++) {
            $this->assertNotFalse(simplexml_load_string($xml), "slide{$i} harus XML valid");
            $slides[] = $xml;
        }
        // Cover, executive summary, trend, balance history, closing notes.
        // No group-composition slide here because this fixture defines no groups.
        $this->assertCount(5, $slides, 'sampul, ringkasan, tren saldo, riwayat saldo, catatan');
        $text = implode(' ', $slides);
        $this->assertStringContainsString('Laporan Saldo SSE', $text);
        $this->assertStringContainsString('Rp 1.415.212.228', $text);
        $this->assertStringContainsString('10 Des 2026', $text);
        $this->assertStringNotContainsString('28 Nov 2026', $text);
        $this->assertStringNotContainsString('perubahan terbesar', $text);
        $this->assertSame(count($slides), substr_count($zip->getFromName('ppt/presentation.xml'), '<p:sldId '));
        $this->assertSame(count($slides), substr_count($zip->getFromName('[Content_Types].xml'), 'presentationml.slide+xml'));
        $types = simplexml_load_string($zip->getFromName('[Content_Types].xml'));
        $defaults = [];
        foreach ($types->Default as $default) {
            $defaults[(string) $default['Extension']] = (string) $default['ContentType'];
        }
        $this->assertSame('image/jpeg', $defaults['jpg'] ?? null);
        $this->assertSame('image/png', $defaults['png'] ?? null);
        // Arial is a system font everywhere; embedding a different face under its name
        // made viewers that honour embedded fonts lay text out wider than measured.
        $this->assertStringNotContainsString('<p:embeddedFontLst>', $zip->getFromName('ppt/presentation.xml'));
        $this->assertFalse($zip->getFromName('ppt/fonts/PlusJakartaSans-Regular.fntdata'));
        // Trend lines are drawn from plain shapes: native chart parts made Apple
        // Quick Look paint the trend slide's cards onto later slides.
        $this->assertFalse($zip->getFromName('ppt/charts/chart1.xml'));
        $this->assertFalse($zip->getFromName('ppt/embeddings/Microsoft_Excel_Sheet1.xlsx'));
        $zip->close();
    }

    public function test_balance_card_shows_the_dates_covered_when_monthly_comparison_is_unavailable(): void
    {
        $first = $this->publish('2026-12', '2026-12-08', '100.00');
        $this->publish('2026-12', '2026-12-15', '200.00');

        $this->actingAs($this->admin)->get(route('dashboard', ['category' => 'BK']))
            ->assertOk()
            ->assertSee('Data 8–15 Des 2026')
            ->assertDontSee('Belum ada pembanding bulanan');

        $this->actingAs($this->admin)->get(route('dashboard', ['snapshot' => $first->id]))
            ->assertOk()
            ->assertSee('Saldo per 8 Des 2026')
            ->assertDontSee('Data 8–15 Des 2026');
    }

    public function test_presentation_download_rejects_empty_or_inverted_ranges(): void
    {
        $this->publish('2026-12', '2026-12-10', '200.00');

        $this->actingAs($this->admin)
            ->get(route('presentation.download', ['dari' => '2025-01-01', 'sampai' => '2025-01-31', 'kategori' => ['BK']]))
            ->assertRedirect()
            ->assertSessionHasErrors('dari');

        $this->actingAs($this->admin)
            ->get(route('presentation.download', ['dari' => '2026-12-31', 'sampai' => '2026-12-01', 'kategori' => ['BK']]))
            ->assertSessionHasErrors('sampai');
    }

    /**
     * Slide order and the honesty rules that the export must keep: a shared top
     * balance is never labelled "grup terbesar", and an empty group stays visible.
     */
    public function test_presentation_reports_a_tied_top_group_and_an_empty_group(): void
    {
        $this->publish('2026-12', '2026-12-14', '400.00');

        // Two groups resolve to the same row, so both carry the same balance.
        foreach ([['Grup Alfa', '5060030001'], ['Grup Beta', '5060030001'], ['Grup Kosong', '9999999999']] as [$name, $code]) {
            BudgetGroup::create([
                'category' => 'BK',
                'name' => $name,
                'rekap_codes' => [$code],
                'created_by' => $this->admin->id,
            ]);
        }

        $slides = $this->exportSlides(['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'kategori' => ['BK']]);

        $this->assertCount(6, $slides, 'sampul, ringkasan, tren, riwayat, komposisi grup, catatan');
        $this->assertStringContainsString('LAPORAN', $slides[0]);
        $this->assertStringContainsString('Periode laporan', $slides[0]);
        $this->assertStringContainsString('Ringkasan eksekutif', $slides[1]);
        $this->assertStringContainsString('Total saldo tersedia', $slides[1]);
        $this->assertStringContainsString('Rp 400', $slides[1]);
        // One balance date still gets the V8 chart panel, plotted on the period axis.
        $this->assertStringContainsString('Tren terbentuk setelah snapshot berikutnya', $slides[2]);
        $this->assertStringNotContainsString('drawingml/2006/chart', $slides[2]);
        $this->assertStringContainsString('<a:t>01 Des</a:t>', $slides[2], 'Date axis spans the selected period.');
        $this->assertStringContainsString('Riwayat saldo BK', $slides[3]);
        $this->assertStringContainsString('Komposisi grup BK', $slides[4]);
        $this->assertStringContainsString('Grup Alfa', $slides[4]);
        $this->assertStringContainsString('Grup Beta', $slides[4]);
        $this->assertStringContainsString('Grup Kosong', $slides[4]);
        $this->assertStringContainsString('Dua grup teratas masing-masing', $slides[4]);
        $this->assertStringContainsString('Selisih rekonsiliasi', $slides[4]);
        $this->assertStringContainsString('+Rp 400', $slides[4]);
        $this->assertStringNotContainsString('drawingml/2006/chart', $slides[4]);
        $this->assertStringContainsString('Dasar penyusunan laporan', $slides[5]);

        // iOS Quick Look caches shapes by id; repeating ids across slides made it paint
        // an earlier slide's shape over a later one.
        preg_match_all('/<p:cNvPr id="(\d+)"/', implode('', $slides), $ids);
        $shapeIds = array_values(array_filter($ids[1], static fn (string $id): bool => $id !== '1'));
        $this->assertSame(count($shapeIds), count(array_unique($shapeIds)), 'Shape ids are unique across the deck.');

        foreach ([$slides[4], $slides[5]] as $slide) {
            $xml = simplexml_load_string($slide);
            $xml->registerXPathNamespace('p', 'http://schemas.openxmlformats.org/presentationml/2006/main');
            $xml->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            $this->assertSame([], $xml->xpath('//p:txBody/a:bodyPr[not(@wrap="none")]'), 'The generator owns the line breaks in fixed slide layouts.');
        }
        $this->assertStringContainsString('<a:lnSpc><a:spcPts', $slides[5], 'Methodology uses a fixed baseline spacing across renderers.');
    }

    /**
     * A selected category with no published data must not get its own section,
     * and the summary has to say so instead of implying a zero balance.
     */
    public function test_presentation_skips_sections_of_a_category_without_data(): void
    {
        $this->publish('2026-12', '2026-12-14', '400.00');

        $slides = $this->exportSlides(['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'kategori' => ['BK', 'BT']]);

        // No budget groups here, so BK contributes trend + history only.
        $this->assertCount(5, $slides, 'sampul, ringkasan, tren, riwayat, catatan');
        $this->assertStringContainsString('BT belum memiliki saldo terbit pada rentang ini', $slides[1]);
        $this->assertStringNotContainsString('Tren saldo BT', implode(' ', $slides));
        $this->assertStringNotContainsString('Riwayat saldo BT', implode(' ', $slides));
    }

    public function test_v8_paginates_history_and_group_ranking_and_keeps_negative_values(): void
    {
        foreach (range(1, 12) as $day) {
            $this->publish('2026-12', sprintf('2026-12-%02d', $day), (string) (-$day * 1000000));
        }
        $name = 'Pengelolaan infrastruktur operasional kantor wilayah dan pengembangan jaringan layanan perbankan';
        foreach (range(1, 15) as $number) {
            BudgetGroup::create([
                'category' => 'BK', 'name' => $number === 15 ? $name : sprintf('Unit %02d', $number),
                'rekap_codes' => ['5060030001'], 'created_by' => $this->admin->id,
            ]);
        }

        $slides = $this->exportSlides(['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'kategori' => ['BK']]);
        $this->assertStringContainsString('−Rp 12.000.000', $slides[2]);
        $this->assertStringContainsString('Perubahan terbesar', $slides[2]);
        $this->assertStringContainsString('12 Des 2026', $slides[3]);
        $this->assertStringContainsString('02 Des 2026', $slides[4]);
        $this->assertStringContainsString('Bagian 2 dari 2', $slides[4]);
        $ranking = implode(' ', array_slice($slides, 5, -1));
        $this->assertStringContainsString('C62828', $ranking);
        $this->assertStringContainsString('pengembangan jaringan', $ranking);
        $this->assertStringContainsString('Unit 14', $ranking);
        $this->assertGreaterThan(1, substr_count($ranking, '<a:t>Komposisi grup BK</a:t>'));
    }

    public function test_v8_reports_missing_allocation_and_preserves_large_rupiah_digits(): void
    {
        $snapshot = $this->publish('2026-12', '2026-12-14', '1234567890123456.00');
        $snapshot->newQuery()->whereKey($snapshot->id)->update(['parent_total' => null]);

        $slides = $this->exportSlides(['dari' => '2026-12-01', 'sampai' => '2026-12-31', 'kategori' => ['BK']]);
        $this->assertStringContainsString('Alokasi BK belum tersedia pada snapshot terbaru', $slides[1]);
        $this->assertStringContainsString('Rp 1.234.567.890.123.456', $slides[1]);
        $this->assertSame('Rp 987.654.321.098.765.432', Money::rupiah('987654321098765432.49'));
        $this->assertSame('−Rp 987.654.321.098.765.433', Money::rupiah('-987654321098765432.50'));
        $this->assertSame('+Rp 987.654.321.098.765.433', Money::signed('987654321098765432.50'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string> slide XML, in deck order
     */
    private function exportSlides(array $query): array
    {
        $response = $this->actingAs($this->admin)->get(route('presentation.download', $query));
        $response->assertOk();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));

        $slides = [];
        for ($i = 1; ($xml = $zip->getFromName("ppt/slides/slide{$i}.xml")) !== false; $i++) {
            $this->assertNotFalse(simplexml_load_string($xml), "slide{$i} harus XML valid");
            $slides[] = $xml;
        }
        $zip->close();

        return $slides;
    }

    private function publish(string $period, string $effectiveOn, string $balance): Snapshot
    {
        $efs = implode("\t", SpreadsheetReader::EXPECTED_EFS_HEADERS)."\n"
            .implode("\t", ['01.001', '5060030001', $balance, '0', '0', '0', '0', '0', $balance, '0', $balance]);
        $draft = $this->service->stageEfs($this->admin, 'BK', $period, $effectiveOn, $efs, "efs-{$effectiveOn}-{$balance}.tsv");

        return $this->service->publish($this->admin, $draft, true);
    }
}

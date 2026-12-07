<?php

namespace Tests\Feature;

use App\Models\CategoryState;
use App\Models\ImportDraft;
use App\Models\Snapshot;
use App\Models\SnapshotRow;
use App\Models\User;
use App\Services\PublicationService;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PostgresPublicationRaceTest extends TestCase
{
    public function test_only_one_of_two_concurrent_publications_can_replace_the_same_basis(): void
    {
        $originalConnection = DB::getDefaultConnection();
        if (config("database.connections.$originalConnection.driver") !== 'pgsql' || getenv('SERAP_DISPOSABLE_PGSQL') !== '1') {
            $this->markTestSkipped('Requires an isolated PostgreSQL database with SERAP_DISPOSABLE_PGSQL=1.');
        }

        // RefreshDatabase wraps fixtures in a transaction that another process cannot see.
        $admin = DB::connection($originalConnection);
        $schema = 'serap_race_'.bin2hex(random_bytes(8));
        $connection = array_replace($admin->getConfig(), ['url' => null, 'search_path' => $schema]);
        unset($connection['name']);
        $sandbox = sys_get_temp_dir().DIRECTORY_SEPARATOR.$schema;
        $files = new Filesystem;
        $files->makeDirectory($sandbox);
        $worker = null;
        $schemaCreated = false;

        try {
            $admin->statement('CREATE SCHEMA '.$schema);
            $schemaCreated = true;
            config(['database.connections.publication_race' => $connection]);
            DB::setDefaultConnection('publication_race');
            $db = DB::connection();
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'publication_race', '--force' => true]), Artisan::output());

            $actor = User::factory()->create(['role' => User::ROLE_OPERATOR]);
            $publication = app(PublicationService::class);
            $state = $publication->ensureCategoryState('BK');
            $initial = $publication->publish($actor, $this->readyDraft($actor, 'initial', '10.00'));
            $winnerDraft = $this->readyDraft($actor, 'winner', '20.25', $initial);
            $competingDraft = $this->readyDraft($actor, 'competing', '30.50', $initial);
            $worker = $this->publicationWorker($actor, $competingDraft, $connection, $sandbox);

            $snapshot = $db->transaction(function () use ($db, $state, $worker, $publication, $actor, $winnerDraft): Snapshot {
                // Hold the category row until PostgreSQL confirms the other publisher is waiting on us.
                CategoryState::whereKey($state->id)->lockForUpdate()->firstOrFail();
                $worker->start();
                $deadline = hrtime(true) + 5_000_000_000;
                do {
                    if (preg_match('/^(\d+)\r?\n/', $worker->getOutput(), $pid)
                        && $db->scalar('SELECT pg_backend_pid() = ANY(pg_blocking_pids(?))', [(int) $pid[1]])) {
                        return $publication->publish($actor, $winnerDraft);
                    }
                    usleep(10_000);
                } while ($worker->isRunning() && hrtime(true) < $deadline);

                $this->fail('The competing publisher did not wait for the category lock. '.$worker->getErrorOutput());
            });

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            [, $outcome] = explode("\n", trim($worker->getOutput()), 2);
            $this->assertSame('basis', $outcome);
            $this->assertSame(2, $snapshot->version_number);
            $this->assertSame($initial->id, $snapshot->basis_snapshot_id);
            $this->assertSame($snapshot->id, Snapshot::where('is_active', true)->sole()->id);
            $this->assertSame($snapshot->id, $state->fresh()->active_snapshot_id);
            $this->assertFalse($initial->fresh()->is_active);
            $this->assertSame('20.25', $snapshot->rows()->sole()->balance_after_journal);
            $this->assertSame('published', $winnerDraft->fresh()->status);
            $unpublished = $competingDraft->fresh();
            $this->assertSame('ready', $unpublished->status);
            $this->assertNull($unpublished->published_at);
            $this->assertSame(2, Snapshot::count());
            $this->assertSame(2, SnapshotRow::count());
        } finally {
            $worker?->stop(0);
            DB::setDefaultConnection($originalConnection);
            DB::purge('publication_race');
            if ($schemaCreated) {
                $admin->statement('DROP SCHEMA '.$schema.' CASCADE');
            }
            $files->deleteDirectory($sandbox);
        }
    }

    private function readyDraft(User $actor, string $name, string $amount, ?Snapshot $basis = null): ImportDraft
    {
        return ImportDraft::create([
            'kind' => 'rekap',
            'category' => 'BK',
            'period' => 'initial',
            'source_filename' => $name.'.xls',
            'source_config' => ['sheet' => 'Saldo', 'header_row' => 1, 'code_col' => 'A', 'name_col' => 'B', 'balance_col' => 'C'],
            'file_hash' => hash('sha256', $name),
            'basis_snapshot_id' => $basis?->id,
            'status' => 'ready',
            'blocking_errors' => [],
            'reconciliation' => [],
            'preview_rows' => [[
                'rekap_code' => '001',
                'account_name' => 'Synthetic account',
                'balance_after_journal' => $amount,
                'source' => 'rekap',
            ]],
            'created_by' => $actor->id,
        ]);
    }

    private function publicationWorker(User $actor, ImportDraft $draft, array $connection, string $sandbox): Process
    {
        $code = <<<'PHP'
            [$actor, $draft, $connection, $sandbox] = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->addAbsoluteCachePathPrefix($sandbox)->useEnvironmentPath($sandbox)->useStoragePath($sandbox);
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            config(['database.connections.publication_race' => $connection, 'database.default' => 'publication_race']);
            Illuminate\Support\Facades\DB::statement("SET statement_timeout = '6s'");
            echo Illuminate\Support\Facades\DB::scalar('SELECT pg_backend_pid()'), "\n";
            fflush(STDOUT);
            try {
                app(App\Services\PublicationService::class)->publish(App\Models\User::findOrFail($actor), App\Models\ImportDraft::findOrFail($draft));
                echo 'published';
            } catch (Illuminate\Validation\ValidationException $e) {
                echo implode(',', array_keys($e->errors()));
            }
            PHP;

        $environment = ['APP_ENV' => 'testing', 'LOG_CHANNEL' => 'stderr'];
        foreach (['CONFIG', 'SERVICES', 'PACKAGES', 'ROUTES', 'EVENTS'] as $cache) {
            $environment['APP_'.$cache.'_CACHE'] = $sandbox.DIRECTORY_SEPARATOR.$cache.'.php';
        }

        return new Process(
            [PHP_BINARY, '-r', $code],
            base_path(),
            $environment,
            json_encode([$actor->id, $draft->id, $connection, $sandbox], JSON_THROW_ON_ERROR),
            10,
        );
    }
}

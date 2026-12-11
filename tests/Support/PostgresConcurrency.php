<?php

namespace Tests\Support;

use App\Actions\EvaluateMonitoringAlerts;
use App\Actions\UpdateAccount;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class PostgresConcurrency
{
    public static function inSchema(Closure $test): void
    {
        $schema = 'argus_test_'.bin2hex(random_bytes(8));
        self::useSchema($schema);
        DB::statement('CREATE SCHEMA '.$schema);

        try {
            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new RuntimeException(Artisan::output());
            }

            $test($schema);
        } finally {
            DB::statement('DROP SCHEMA '.$schema.' CASCADE');
            DB::purge('pgsql');
        }
    }

    /** @return list<string> */
    public static function run(string $schema, string $operation, array $ids, Closure $lock): array
    {
        $processes = [];

        try {
            DB::beginTransaction();
            try {
                $lock();
                foreach ($ids as $index => $id) {
                    $name = $schema.'_'.$index;
                    $processes[$name] = new Process([
                        PHP_BINARY,
                        '-r',
                        'require "vendor/autoload.php"; Tests\Support\PostgresConcurrency::worker(...array_slice($argv, 1));',
                        '--',
                        $operation,
                        $schema,
                        $name,
                        (string) $id,
                    ], base_path(), ['APP_ENV' => 'testing', 'ARGUS_TEST_POSTGRES_URL' => getenv('ARGUS_TEST_POSTGRES_URL')], timeout: 20);
                    $processes[$name]->start();
                }

                self::waitForLocks($processes);
            } finally {
                DB::rollBack();
            }

            return array_values(array_map(function (Process $process): string {
                $process->wait();
                if (! $process->isSuccessful()) {
                    throw new ProcessFailedException($process);
                }

                return trim($process->getOutput());
            }, $processes));
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }
        }
    }

    private static function waitForLocks(array $processes): void
    {
        $deadline = hrtime(true) + 10_000_000_000;
        do {
            DB::select('select pg_stat_clear_snapshot()');
            $blocked = DB::table('pg_catalog.pg_stat_activity')
                ->whereIn('application_name', array_keys($processes))
                ->where('wait_event_type', 'Lock')
                ->count();
            if ($blocked === count($processes)) {
                return;
            }

            foreach ($processes as $process) {
                if (! $process->isRunning()) {
                    throw new RuntimeException('Worker exited before taking the lock: '.$process->getErrorOutput().$process->getOutput());
                }
            }
            usleep(50_000);
        } while (hrtime(true) < $deadline);

        throw new RuntimeException('The workers did not both reach the PostgreSQL row lock.');
    }

    public static function worker(string $operation, string $schema, string $name, string $id): void
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        self::useSchema($schema);
        DB::select("select set_config('application_name', ?, false)", [$name]);

        if ($operation === 'monitoring') {
            config(['mail.default' => 'smtp']);
            (new EvaluateMonitoringAlerts)->run();
            echo "checked\n";

            return;
        }

        if ($operation !== 'demote') {
            throw new RuntimeException('Unknown concurrent operation.');
        }

        $administrator = User::query()->findOrFail($id);
        try {
            UpdateAccount::update($administrator, $administrator, [
                'name' => $administrator->name,
                'email' => $administrator->email,
                'role' => 'member',
            ]);
            echo "updated\n";
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['role'])) {
                throw $exception;
            }
            echo "last administrator protected\n";
        }
    }

    private static function useSchema(string $schema): void
    {
        if (preg_match('/\Aargus_test_[a-f0-9]{16}\z/', $schema) !== 1) {
            throw new RuntimeException('Invalid PostgreSQL test schema name.');
        }

        $connection = (new ConfigurationUrlParser)->parseConfiguration((string) getenv('ARGUS_TEST_POSTGRES_URL'));
        if (($connection['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('A PostgreSQL test URL is required.');
        }

        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql' => [...$connection, 'search_path' => $schema],
        ]);
        DB::purge('pgsql');
    }
}

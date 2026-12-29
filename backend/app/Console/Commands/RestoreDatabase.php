<?php

namespace App\Console\Commands;

use App\Services\Deployment\BackupService;
use Illuminate\Console\Command;
use Throwable;

class RestoreDatabase extends Command
{
    protected $signature = 'rms:restore {filename : Backup .sql filename on the configured disk} {--force : Confirm destructive restore}';

    protected $description = 'Restore the MySQL database from a stored SQL dump';

    public function handle(BackupService $backup): int
    {
        try {
            $result = $backup->restore((string) $this->argument('filename'), (bool) $this->option('force'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf('Database [%s] restored from [%s].', $result['database'], $result['path']));

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Deployment\BackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'rms:backup {--filename= : Custom .sql filename}';

    protected $description = 'Create a MySQL database dump on the configured backup disk';

    public function handle(BackupService $backup): int
    {
        try {
            $result = $backup->backup($this->option('filename'));
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Backup written to [%s] on disk [%s] (%d bytes, %d old backup(s) pruned).',
            $result['path'],
            $result['disk'],
            $result['bytes'],
            $result['pruned'],
        ));

        return self::SUCCESS;
    }
}

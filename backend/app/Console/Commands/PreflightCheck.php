<?php

namespace App\Console\Commands;

use App\Services\Deployment\PreflightService;
use Illuminate\Console\Command;

class PreflightCheck extends Command
{
    protected $signature = 'rms:preflight {--json : Output machine-readable JSON}';

    protected $description = 'Verify deployment prerequisites, API protection, and operational readiness';

    public function handle(PreflightService $preflight): int
    {
        $report = $preflight->run();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(['Check', 'Status', 'Detail'], collect($report['checks'])
                ->map(fn ($check) => [$check['name'], $check['status'], $check['detail']])
                ->all());
            $this->line('Overall status: ' . strtoupper($report['status']));
        }

        return $report['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
    }
}

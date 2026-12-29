<?php

namespace App\Services\Deployment;

use App\Services\Audit\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BackupService
{
    public function __construct(private readonly ActivityLogService $audit) {}

    public function backup(?string $filename = null): array
    {
        $this->assertMySqlConnection();
        $binary = $this->binary('mysql_dump_binary', 'mysqldump');

        $database = (string) config('database.connections.mysql.database');
        $filename = $this->normalizeFilename($filename ?: sprintf('%s-%s.sql', $this->slug($database), now()->format('Ymd-His')));
        $path = $this->path($filename);
        $disk = Storage::disk((string) config('backup.disk'));
        $disk->makeDirectory((string) config('backup.directory'));

        $result = Process::command([
            $binary,
            '--host=' . (string) config('database.connections.mysql.host'),
            '--port=' . (string) config('database.connections.mysql.port'),
            '--user=' . (string) config('database.connections.mysql.username'),
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--default-character-set=utf8mb4',
            '--databases',
            $database,
        ])->env($this->environment())->timeout(600)->run();

        if (! $result->successful()) {
            $detail = trim($result->errorOutput());
            throw new RuntimeException('Database dump failed' . ($detail !== '' ? ': ' . $detail : '.'));
        }

        $disk->put($path, $result->output());
        $size = (int) $disk->size($path);
        $deleted = $this->pruneOldBackups($disk);

        $this->audit->log(null, 'backup.create', 'backup', null, null, [
            'path' => $path,
            'database' => $database,
            'bytes' => $size,
            'pruned' => $deleted,
        ]);

        return ['path' => $path, 'disk' => config('backup.disk'), 'bytes' => $size, 'pruned' => $deleted];
    }

    public function restore(string $filename, bool $force): array
    {
        $this->assertMySqlConnection();
        if (! $force) {
            throw new RuntimeException('Restore is destructive. Pass --force to confirm.');
        }

        $binary = $this->binary('mysql_binary', 'mysql');
        $filename = $this->normalizeFilename($filename);
        $disk = Storage::disk((string) config('backup.disk'));
        $path = $this->path($filename);
        if (! $disk->exists($path)) {
            throw new RuntimeException("Backup file [{$filename}] was not found.");
        }

        $database = (string) config('database.connections.mysql.database');
        $result = Process::command([
            $binary,
            '--host=' . (string) config('database.connections.mysql.host'),
            '--port=' . (string) config('database.connections.mysql.port'),
            '--user=' . (string) config('database.connections.mysql.username'),
            '--default-character-set=utf8mb4',
            $database,
        ])->env($this->environment())->input($disk->get($path))->timeout(600)->run();

        if (! $result->successful()) {
            $detail = trim($result->errorOutput());
            throw new RuntimeException('Database restore failed' . ($detail !== '' ? ': ' . $detail : '.'));
        }

        $this->audit->log(null, 'backup.restore', 'backup', null, null, [
            'path' => $path,
            'database' => $database,
        ]);

        return ['path' => $path, 'database' => $database];
    }

    public function list(): array
    {
        $disk = Storage::disk((string) config('backup.disk'));
        $directory = (string) config('backup.directory');

        return collect($disk->files($directory))
            ->filter(fn ($file) => str_ends_with($file, '.sql'))
            ->map(fn ($file) => [
                'filename' => basename($file),
                'bytes' => $disk->size($file),
                'last_modified' => $disk->lastModified($file),
            ])
            ->sortByDesc('last_modified')
            ->values()
            ->all();
    }

    public function hasBinary(string $kind): bool
    {
        try {
            $this->binary($kind === 'mysql_binary' ? 'mysql_binary' : 'mysql_dump_binary', $kind === 'mysql_binary' ? 'mysql' : 'mysqldump');
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    private function assertMySqlConnection(): void
    {
        if (DB::connection('mysql')->getDriverName() !== 'mysql') {
            throw new RuntimeException('Backup and restore require the mysql database connection.');
        }
    }

    private function binary(string $configKey, string $defaultName): string
    {
        $configured = config('backup.' . $configKey);
        $candidates = array_filter([
            is_string($configured) && $configured !== '' ? $configured : null,
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\' . $defaultName . '.exe',
            '/usr/bin/' . $defaultName,
            '/usr/local/bin/' . $defaultName,
            $defaultName,
        ]);

        foreach ($candidates as $candidate) {
            if (str_contains($candidate, '/') || str_contains($candidate, '\\')) {
                if (is_file($candidate)) {
                    return $candidate;
                }
                continue;
            }
            return $candidate;
        }

        throw new RuntimeException("Could not locate the [{$defaultName}] client binary. Configure backup.{$configKey}.");
    }

    private function environment(): array
    {
        return ['MYSQL_PWD' => (string) config('database.connections.mysql.password')];
    }

    private function path(string $filename): string
    {
        return rtrim((string) config('backup.directory'), '/\\') . '/' . $filename;
    }

    private function normalizeFilename(string $filename): string
    {
        $base = basename(str_replace('\\', '/', $filename));
        if (! preg_match('/^[A-Za-z0-9._-]+\.sql$/', $base)) {
            throw new RuntimeException('Backup filename must be a .sql filename without path segments.');
        }
        return $base;
    }

    private function slug(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?: 'database';
    }

    private function pruneOldBackups($disk): int
    {
        $cutoff = now()->subDays(max(1, (int) config('backup.retention_days')))->getTimestamp();
        $deleted = 0;
        foreach ($disk->files((string) config('backup.directory')) as $file) {
            if (str_ends_with($file, '.sql') && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }
        return $deleted;
    }
}

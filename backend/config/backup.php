<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Backup storage
    |--------------------------------------------------------------------------
    |
    | SQL dumps are written to the configured Laravel filesystem disk and
    | directory. Defaults keep dumps outside the public web root.
    |
    */
    'disk' => env('BACKUP_DISK', 'local'),
    'directory' => env('BACKUP_DIRECTORY', 'backups'),
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | MySQL client binaries
    |--------------------------------------------------------------------------
    |
    | Set explicit paths when mysqldump/mysql are not on PATH. Passwords are
    | supplied via the MYSQL_PWD environment variable, never as CLI arguments.
    |
    */
    'mysql_dump_binary' => env('MYSQLDUMP_BINARY'),
    'mysql_binary' => env('MYSQL_BINARY'),
];

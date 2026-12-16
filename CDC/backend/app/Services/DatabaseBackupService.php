<?php

namespace App\Services;

use App\Support\Ist;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Upgrade 4.12 (owner's review): a full mysqldump taken right before a placement's data is deleted. Anything short
 * of a complete dump throws, and the caller deletes nothing.
 */
class DatabaseBackupService
{
    /** @return string the backup file's path */
    public function dump(string $label): string
    {
        $connection = config('database.connections.'.config('database.default'));
        if (($connection['driver'] ?? null) !== 'mysql') {
            throw new RuntimeException('The database backup needs the MySQL database.');
        }

        $dir = (string) config('cdc.archive.backup_dir');
        File::ensureDirectoryExists($dir, 0700);
        $path = $dir.'/'.$connection['database'].'_'.Str::slug($label).'_'.now(Ist::TZ)->format('Ymd-His').'.sql';

        $result = Process::env(['MYSQL_PWD' => (string) ($connection['password'] ?? '')])->timeout(1800)->run([
            (string) config('cdc.archive.mysqldump'), '--single-transaction', '--routines', '--triggers',
            ...(filled($connection['unix_socket'] ?? null)
                ? ['--socket='.$connection['unix_socket']]
                : ['--host='.$connection['host'], '--port='.$connection['port']]),
            '--user='.$connection['username'],
            '--result-file='.$path, $connection['database'],
        ]);

        $tail = is_file($path) ? (string) file_get_contents($path, false, null, max(0, filesize($path) - 200)) : '';
        if (! $result->successful() || ! str_contains($tail, 'Dump completed')) {
            File::delete($path);
            throw new RuntimeException('The database backup failed: '.(trim($result->errorOutput()) ?: 'the dump is incomplete').'.');
        }

        return $path;
    }
}

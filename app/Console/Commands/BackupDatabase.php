<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup';

    protected $description = 'Save a compressed copy of the database in storage/app/backups';

    public function handle(): int
    {
        $directory = config('automation.backup_path');
        $base = $directory . '/db-' . now()->format('Y-m-d-His');
        $sql = $base . '.sql';

        try {
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new \RuntimeException('Could not create the backup folder.');
            }

            $this->dump($sql);
            $this->compress($sql, $base . '.sql.gz');
        } catch (\Throwable $e) {
            @unlink($base . '.sql.gz');
            Log::error('Database backup failed.', ['error' => $e->getMessage()]);
            $this->error('Backup failed: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            @unlink($sql);
        }

        // Old copies go only after a new one has been made successfully.
        $backups = glob($directory . '/db-*.sql.gz') ?: [];
        rsort($backups);
        foreach (array_slice($backups, max(1, (int) config('automation.backup_keep'))) as $old) {
            @unlink($old);
        }

        $this->info('Saved ' . basename($base) . '.sql.gz (' . number_format(filesize($base . '.sql.gz') / 1024) . ' KB).');

        return self::SUCCESS;
    }

    private function dump(string $target): void
    {
        $db = config('database.connections.' . config('database.default'));

        $command = [
            config('automation.mysqldump'),
            '--single-transaction', '--quick', '--no-tablespaces', '--default-character-set=utf8mb4',
            '--user=' . $db['username'],
            '--result-file=' . $target,
        ];
        array_push($command, ...(!empty($db['unix_socket'])
            ? ['--socket=' . $db['unix_socket']]
            : ['--host=' . $db['host'], '--port=' . $db['port']]));
        $command[] = $db['database'];

        touch($target);
        chmod($target, 0600);

        // Passed by environment so the password never shows in the server's process list.
        $process = new Process($command, null, ['MYSQL_PWD' => (string) $db['password']], null, 600);
        $process->mustRun();

        $handle = fopen($target, 'rb');
        fseek($handle, -min(200, filesize($target)), SEEK_END);
        $tail = stream_get_contents($handle);
        fclose($handle);

        if (!str_contains($tail, 'Dump completed')) {
            throw new \RuntimeException('The dump is incomplete.');
        }
    }

    private function compress(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb6');
        if (!$in || !$out) {
            throw new \RuntimeException('Could not compress the backup.');
        }
        chmod($target, 0600);

        while (!feof($in)) {
            $chunk = fread($in, 1 << 20);
            if ($chunk !== '' && gzwrite($out, $chunk) !== strlen($chunk)) {
                throw new \RuntimeException('Could not write the backup. Is the disk full?');
            }
        }

        fclose($in);
        gzclose($out);
    }
}

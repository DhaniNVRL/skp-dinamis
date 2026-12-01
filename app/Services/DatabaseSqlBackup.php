<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class DatabaseSqlBackup
{
    private string $failureReason = 'dump_failed';
    private array $diagnostics = [];

    public function failureReason(): string
    {
        return $this->failureReason;
    }

    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    /** Create a private temporary SQL dump. The caller must send it in this request. */
    public function create(): string
    {
        $this->failureReason = 'dump_failed';
        $this->diagnostics = [];
        $connection = DB::connection();
        $config = $connection->getConfig();
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->failureReason = 'unsupported_driver';
            throw new \RuntimeException('SQL backup supports MySQL and MariaDB only.');
        }
        $database = (string) ($config['database'] ?? '');
        if ($database === '') throw new \RuntimeException('Database name is missing.');
        $binary = $this->findBinary();
        if (!$binary) {
            $this->failureReason = 'binary_missing';
            throw new \RuntimeException('MySQL dump utility is unavailable.');
        }
        $this->diagnostics['utility'] = basename(str_replace('\\', '/', $binary));

        $directory = storage_path('app/private/database-sql-backups');
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            $this->failureReason = 'storage_unavailable';
            throw new \RuntimeException('Private backup directory is unavailable.');
        }
        $path = tempnam($directory, 'sql-backup-');
        if ($path === false) {
            $this->failureReason = 'storage_unavailable';
            throw new \RuntimeException('Could not create temporary file.');
        }
        @chmod($path, 0600);
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) @unlink($path);
        });

        try {
            $args = [$binary, '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--triggers', '--routines', '--events', '--default-character-set='.($config['charset'] ?? 'utf8mb4')];
            if (!empty($config['unix_socket'])) {
                $args[] = '--socket='.$config['unix_socket'];
            } else {
                $args[] = '--host='.($config['host'] ?? '127.0.0.1');
                if (!empty($config['port'])) $args[] = '--port='.$config['port'];
            }
            if (isset($config['username'])) $args[] = '--user='.$config['username'];
            if (defined('PDO::MYSQL_ATTR_SSL_CA') && !empty($config['options'][\PDO::MYSQL_ATTR_SSL_CA])) {
                $args[] = '--ssl-ca='.$config['options'][\PDO::MYSQL_ATTR_SSL_CA];
            }
            $args[] = '--result-file='.$path;
            $args[] = '--';
            $args[] = $database;
            if (!$this->runDump($args, (string) ($config['password'] ?? ''))) {
                throw new \RuntimeException('MySQL dump did not complete.');
            }
            clearstatcache(true, $path);
            if (!is_file($path) || filesize($path) === 0) {
                $this->failureReason = 'output_empty';
                throw new \RuntimeException('MySQL dump did not produce a file.');
            }
            return $path;
        } catch (\Throwable $exception) {
            if (is_file($path)) @unlink($path);
            throw $exception;
        }
    }

    protected function runDump(array $command, string $password): bool
    {
        $process = new Process($command, base_path(), $this->dumpEnvironment($password));
        $process->setTimeout(300);
        $stderr = '';
        $status = $process->run(static function (string $type, string $buffer) use (&$stderr): void {
            if ($type === Process::ERR && strlen($stderr) < 8192) $stderr .= substr($buffer, 0, 8192 - strlen($stderr));
        });
        $this->diagnostics['exit_code'] = $status;
        if (preg_match('/(?:got error|error|errno)\s*:?\s*(\d{3,5})\b/i', $stderr, $matches)) {
            $this->diagnostics['mysql_error_code'] = (int) $matches[1];
        }
        if ($status !== 0) {
            $message = strtolower($stderr);
            $this->failureReason = match (true) {
                str_contains($message, 'plugin') && (str_contains($message, 'could not be loaded') || str_contains($message, 'cannot load')) => 'authentication_plugin',
                str_contains($message, 'access denied') || str_contains($message, 'permission denied') || str_contains($message, 'you need') => 'database_permission',
                str_contains($message, "can't connect") || str_contains($message, 'cannot connect') || str_contains($message, 'connection refused') => 'database_connection',
                str_contains($message, 'unknown option') || str_contains($message, 'unknown variable') => 'client_incompatible',
                str_contains($message, 'no space left') || str_contains($message, 'disk full') => 'storage_unavailable',
                default => 'dump_failed',
            };
        }
        return $status === 0;
    }

    protected function dumpEnvironment(string $password): array
    {
        $environment = ['MYSQL_PWD' => $password];
        // PHP's Windows web SAPI may omit OS variables from the child environment.
        // MySQL needs SystemRoot/WINDIR for the Windows TCP/IP providers.
        if (PHP_OS_FAMILY === 'Windows') {
            foreach (['SystemRoot', 'WINDIR', 'PATH', 'TEMP', 'TMP'] as $name) {
                $value = getenv($name);
                if ($value !== false) $environment[$name] = $value;
            }
        }
        return $environment;
    }

    protected function findBinary(): ?string
    {
        $configured = config('database.dump_binary');
        if (is_string($configured) && $configured !== '') {
            return is_file($configured) ? $configured : (new ExecutableFinder())->find($configured);
        }
        $finder = new ExecutableFinder();
        if (PHP_OS_FAMILY === 'Windows') {
            $mysql = glob('C:/wamp64/bin/mysql/mysql*/bin/mysqldump.exe') ?: [];
            $mariadb = glob('C:/wamp64/bin/mariadb/mariadb*/bin/mariadb-dump.exe') ?: [];
            natsort($mysql);
            natsort($mariadb);
            $groups = DB::connection()->getDriverName() === 'mariadb' ? [$mariadb, $mysql] : [$mysql, $mariadb];
            foreach ($groups as $candidates) foreach ($candidates as $candidate) if (is_file($candidate)) return $candidate;
        }
        return $finder->find('mysqldump') ?? $finder->find('mariadb-dump');
    }
}

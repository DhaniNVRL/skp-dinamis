<?php

namespace Tests\Feature;

use App\Services\DatabaseSqlBackup;
use App\Http\Controllers\DatabaseOverviewController;
use App\Services\AppsSetAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Tests\TestCase;

class DatabaseSqlBackupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'backup_test', 'database.connections.backup_test' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'fixture_db', 'username' => 'fixture_user', 'password' => 'fixture-secret', 'charset' => 'utf8mb4', 'prefix' => ''], 'session.driver' => 'array']);
        DB::purge('backup_test');
    }

    public function test_backup_is_private_and_password_is_not_in_command_arguments(): void
    {
        $backup = new FakeSqlBackup();
        $path = $backup->create();
        try {
            $this->assertFileExists($path);
            $this->assertStringContainsString('database-sql-backups', $path);
            $this->assertStringContainsString('CREATE TABLE', file_get_contents($path));
            $this->assertStringNotContainsString('fixture-secret', implode(' ', $backup->command));
            $this->assertSame('fixture-secret', $backup->password);
            $this->assertContains('--single-transaction', $backup->command);
            $this->assertContains('--routines', $backup->command);
            $this->assertContains('--events', $backup->command);
            $this->assertContains('fixture_db', $backup->command);
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function test_failed_backup_removes_partial_file(): void
    {
        $backup = new FakeSqlBackup();
        $backup->shouldFail = true;
        try { $backup->create(); $this->fail('Failed dump must throw.'); }
        catch (\RuntimeException $exception) { $this->assertSame('MySQL dump did not complete.', $exception->getMessage()); }
        $this->assertNotNull($backup->file);
        $this->assertFileDoesNotExist($backup->file);
    }

    public function test_export_is_post_admin_only_and_rate_limited(): void
    {
        $route = Route::getRoutes()->getByName('admin.database.export');
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('role:Admin', $route->gatherMiddleware());
        $this->assertContains('apps-set.unlocked', $route->gatherMiddleware());
        $this->assertContains('throttle:2,1', $route->gatherMiddleware());
    }

    public function test_export_returns_a_download_response_for_a_successful_dump(): void
    {
        $backup = new FakeSqlBackup();
        $request = Request::create('/database/export', 'POST', ['backup_password' => hex2bin('536275243352433031323321')]);
        $response = app(DatabaseOverviewController::class)->export($request, $backup, new AppsSetAccess());
        try {
            $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);
            $this->assertSame('application/sql; charset=UTF-8', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            ob_start();
            $response->sendContent();
            $download = ob_get_clean();
            $this->assertStringContainsString('CREATE TABLE fixture', $download);
            $this->assertFileDoesNotExist($backup->file);
        } finally {
            if ($backup->file && is_file($backup->file)) unlink($backup->file);
        }
    }

    public function test_wrong_or_missing_backup_password_never_starts_export(): void
    {
        foreach ([[], ['backup_password' => 'incorrect'], ['backup_password' => ['invalid']]] as $input) {
            $backup = new FakeSqlBackup();
            $response = app(DatabaseOverviewController::class)->export(Request::create('/database/export', 'POST', $input), $backup, new AppsSetAccess());
            $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
            $this->assertNull($backup->file);
            $this->assertSame([], $backup->command);
        }
    }

    public function test_authentication_plugin_failure_is_classified_without_exposing_output(): void
    {
        $backup = new InspectableSqlBackup();
        $command = [PHP_BINARY, '-r', 'fwrite(STDERR, "Plugin caching_sha2_password could not be loaded"); exit(1);'];
        $this->assertFalse($backup->execute($command, 'fixture-secret'));
        $this->assertSame('authentication_plugin', $backup->failureReason());
    }

    public function test_dump_environment_includes_windows_system_variables(): void
    {
        $environment = (new InspectableSqlBackup())->environment('fixture-secret');
        $this->assertSame('fixture-secret', $environment['MYSQL_PWD']);
        if (PHP_OS_FAMILY === 'Windows' && getenv('SystemRoot') !== false) {
            $this->assertSame(getenv('SystemRoot'), $environment['SystemRoot']);
        }
    }
}

class FakeSqlBackup extends DatabaseSqlBackup
{
    public array $command = [];
    public string $password = '';
    public ?string $file = null;
    public bool $shouldFail = false;

    protected function findBinary(): ?string { return PHP_BINARY; }

    protected function runDump(array $command, string $password): bool
    {
        $this->command = $command;
        $this->password = $password;
        foreach ($command as $arg) if (str_starts_with($arg, '--result-file=')) $this->file = substr($arg, strlen('--result-file='));
        file_put_contents($this->file, "CREATE TABLE fixture (id INT);\n");
        return !$this->shouldFail;
    }
}

class InspectableSqlBackup extends DatabaseSqlBackup
{
    public function execute(array $command, string $password): bool { return $this->runDump($command, $password); }
    public function environment(string $password): array { return $this->dumpEnvironment($password); }
}

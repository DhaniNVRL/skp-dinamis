<?php

namespace Tests\Feature;

use App\Services\ApplicationLogReader;
use Tests\TestCase;

class ApplicationLogReaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'app-log-test-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (['laravel.log', 'laravel-2026-11-30.log', 'laravel-secret.log', 'unrelated.txt'] as $name) {
            $path = $this->directory.DIRECTORY_SEPARATOR.$name;
            if (is_file($path)) unlink($path);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_only_allowed_laravel_logs_are_listed_and_secrets_are_redacted(): void
    {
        file_put_contents($this->directory.'/laravel.log', '[error] {"password":"hidden-password","token":"unrelated-token","backup_password":"hidden-backup"} Bearer secret-bearer');
        file_put_contents($this->directory.'/laravel-2026-11-30.log', 'daily');
        file_put_contents($this->directory.'/laravel-secret.log', 'not an allowed file');
        file_put_contents($this->directory.'/unrelated.txt', 'other');
        $reader = new ApplicationLogReader($this->directory);
        $files = $reader->files();
        $this->assertArrayHasKey('laravel.log', $files);
        $this->assertArrayHasKey('laravel-2026-11-30.log', $files);
        $this->assertArrayNotHasKey('laravel-secret.log', $files);
        $content = $reader->tail('laravel.log')['content'];
        $this->assertStringNotContainsString('hidden-password', $content);
        $this->assertStringNotContainsString('hidden-backup', $content);
        $this->assertStringNotContainsString('unrelated-token', $content);
        $this->assertStringNotContainsString('secret-bearer', $content);
        $this->assertStringContainsString('[DISAMARKAN]', $content);
        $this->expectException(\RuntimeException::class);
        $reader->tail('../unrelated.txt');
    }

    public function test_large_logs_only_return_the_final_bounded_segment(): void
    {
        file_put_contents($this->directory.'/laravel.log', str_repeat('x', 270000)."\nLAST LINE\n");
        $log = (new ApplicationLogReader($this->directory))->tail('laravel.log');
        $this->assertTrue($log['truncated']);
        $this->assertSame("LAST LINE\n", $log['content']);
        $this->assertLessThanOrEqual(262144, strlen($log['content']));
    }
}

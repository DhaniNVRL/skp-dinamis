<?php

namespace App\Services;

class ApplicationLogReader
{
    private const MAX_BYTES = 262144;
    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? storage_path('logs');
    }

    public function files(): array
    {
        $root = realpath($this->directory);
        if ($root === false) return [];
        $files = [];
        foreach (glob($root.DIRECTORY_SEPARATOR.'laravel*.log') ?: [] as $candidate) {
            $name = basename($candidate);
            if (!preg_match('/\Alaravel(?:-\d{4}-\d{2}-\d{2})?\.log\z/', $name) || is_link($candidate)) continue;
            $path = realpath($candidate);
            if ($path === false || !is_file($path) || !$this->sameDirectory(dirname($path), $root)) continue;
            $files[$name] = ['name' => $name, 'modified' => filemtime($path) ?: 0, 'size' => filesize($path) ?: 0];
        }
        uasort($files, fn ($a, $b) => ($b['modified'] <=> $a['modified']) ?: strcmp($b['name'], $a['name']));
        return $files;
    }

    public function tail(string $name): array
    {
        if (!array_key_exists($name, $this->files())) throw new \RuntimeException('Log tidak tersedia.');
        $path = $this->directory.DIRECTORY_SEPARATOR.$name;
        $root = realpath($this->directory);
        $realPath = realpath($path);
        if (is_link($path) || $root === false || $realPath === false || !$this->sameDirectory(dirname($realPath), $root)) throw new \RuntimeException('Log tidak tersedia.');
        $stream = @fopen($realPath, 'rb');
        if ($stream === false) throw new \RuntimeException('Log tidak dapat dibaca.');
        try {
            $size = (int) (fstat($stream)['size'] ?? 0);
            $offset = max(0, $size - self::MAX_BYTES);
            if (fseek($stream, $offset) !== 0) throw new \RuntimeException('Log tidak dapat dibaca.');
            $content = stream_get_contents($stream, self::MAX_BYTES);
            if ($content === false) throw new \RuntimeException('Log tidak dapat dibaca.');
        } finally {
            fclose($stream);
        }
        if ($offset > 0 && ($lineEnd = strpos($content, "\n")) !== false) $content = substr($content, $lineEnd + 1);
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
        $sensitive = <<<'REGEX'
~(["']?(?:backup_password|apps_set_password|current_password|password_confirmation|password|passwd|[a-z0-9_]*token|api[_-]?key|client_secret|authorization|cookie)["']?\s*(?:=>|:|=)\s*)("[^"]*"|'[^']*'|[^,\s}\]]+)~i
REGEX;
        $content = preg_replace($sensitive, '$1[DISAMARKAN]', $content) ?? '';
        $content = preg_replace('~\bBearer\s+[A-Za-z0-9._+/=-]+~i', 'Bearer [DISAMARKAN]', $content) ?? '';
        return ['content' => $content, 'truncated' => $offset > 0];
    }

    private function sameDirectory(string $first, string $second): bool
    {
        return PHP_OS_FAMILY === 'Windows' ? strcasecmp($first, $second) === 0 : $first === $second;
    }
}

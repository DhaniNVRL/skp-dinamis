<?php

namespace App\Services;

use Illuminate\Http\Request;

class AppsSetAccess
{
    private const PASSWORD_HASH = '$2y$10$WZmAk6bwUOAX/.aGhataVuVe1GR4Qwu5HmHHND.BbGqXgYAW3t7GK';
    private const SESSION_KEY = 'apps_set_access';

    public function verify(mixed $password): bool
    {
        return is_string($password) && strlen($password) <= 255 && password_verify($password, self::PASSWORD_HASH);
    }

    public function unlocked(Request $request): bool
    {
        if (!$request->hasSession() || !$request->user() || !$request->user()->id) return false;
        $access = $request->session()->get(self::SESSION_KEY);
        return is_array($access) && (int) ($access['user_id'] ?? 0) === (int) $request->user()?->id
            && (int) ($access['expires_at'] ?? 0) > now()->timestamp;
    }

    public function unlock(Request $request): void
    {
        $request->session()->put(self::SESSION_KEY, ['user_id' => (int) $request->user()->id, 'expires_at' => now()->addMinutes(15)->timestamp]);
    }

    public function lock(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, 'apps_set_return_to']);
    }

    public function isSafeLocalPath(mixed $path): bool
    {
        if (!is_string($path) || strlen($path) > 4096) return false;
        $decoded = rawurldecode($path);
        return str_starts_with($decoded, '/') && !str_starts_with($decoded, '//')
            && !preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded);
    }
}

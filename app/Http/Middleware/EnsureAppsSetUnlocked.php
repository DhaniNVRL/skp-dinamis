<?php

namespace App\Http\Middleware;

use App\Services\AppsSetAccess;
use Closure;
use Illuminate\Http\Request;

class EnsureAppsSetUnlocked
{
    public function __construct(private AppsSetAccess $access) {}

    public function handle(Request $request, Closure $next)
    {
        if (!$this->access->unlocked($request)) {
            if ($request->expectsJson()) return response()->json(['message' => 'Masukkan password Apps Set terlebih dahulu.'], 401)->header('Cache-Control', 'private, no-store');
            if ($request->isMethod('GET')) {
                $path = $request->getRequestUri();
                if ($this->access->isSafeLocalPath($path)) $request->session()->put('apps_set_return_to', $path);
            }
            return redirect()->route('admin.apps-set.unlock')->with('apps_set_notice', 'Masukkan password untuk membuka Apps Set.')->header('Cache-Control', 'private, no-store');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}

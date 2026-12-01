<?php

namespace App\Http\Controllers;

use App\Services\AppsSetAccess;
use Illuminate\Http\Request;

class AppsSetController extends Controller
{
    public function show()
    {
        return response()->view('admin.apps-set.unlock')->header('Cache-Control', 'private, no-store');
    }

    public function unlock(Request $request, AppsSetAccess $access)
    {
        $menuTarget = match ($request->input('apps_set_target')) {
            'database' => route('admin.database.index', [], false),
            'log' => route('admin.apps-set.log', [], false),
            default => null,
        };
        if ($menuTarget !== null) $request->session()->put('apps_set_return_to', $menuTarget);
        if (!$access->verify($request->input('apps_set_password'))) {
            return redirect()->route('admin.apps-set.unlock')->with('apps_set_error', 'Password Apps Set salah atau belum diisi.')->header('Cache-Control', 'private, no-store');
        }
        $access->unlock($request);
        $target = $request->session()->pull('apps_set_return_to');
        if (!$access->isSafeLocalPath($target)) {
            return redirect()->route('admin.database.index')->header('Cache-Control', 'private, no-store');
        }
        return redirect()->to($target)->header('Cache-Control', 'private, no-store');
    }

    public function lock(Request $request, AppsSetAccess $access)
    {
        $access->lock($request);
        return redirect()->route('admin.apps-set.unlock')->with('apps_set_notice', 'Apps Set sudah dikunci.')->header('Cache-Control', 'private, no-store');
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\ApplicationLogReader;
use Illuminate\Http\Request;

class ApplicationLogController extends Controller
{
    public function index(Request $request, ApplicationLogReader $reader)
    {
        $files = $reader->files();
        $requested = $request->query('file');
        if ($requested !== null && (!is_string($requested) || !array_key_exists($requested, $files))) abort(404);
        $selected = $requested ?? array_key_first($files);
        $log = null;
        $logError = null;
        if ($selected !== null) {
            try { $log = $reader->tail($selected); }
            catch (\Throwable $exception) { $logError = 'Log tidak dapat dibaca. Periksa izin file pada server.'; }
        }
        return response()->view('admin.apps-set.log', compact('files', 'selected', 'log', 'logError'))
            ->header('Cache-Control', 'private, no-store');
    }
}

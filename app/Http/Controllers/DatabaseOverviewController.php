<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use App\Services\DatabaseSqlBackup;
use App\Services\AppsSetAccess;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseOverviewController extends Controller
{
    public function export(Request $request, DatabaseSqlBackup $backup, AppsSetAccess $access): StreamedResponse|RedirectResponse
    {
        $password = $request->input('backup_password');
        if (!$access->verify($password)) {
            return back()->with('error', 'Password backup salah atau belum diisi.');
        }
        try {
            $file = $backup->create();
        } catch (\Throwable $exception) {
            $reason = $backup->failureReason();
            logger()->warning('SQL backup failed', ['exception_type' => get_class($exception), 'reason' => $reason, 'diagnostics' => $backup->diagnostics()]);
            $message = match ($reason) {
                'binary_missing' => 'Utilitas mysqldump tidak ditemukan. Atur lokasi yang benar melalui DB_DUMP_BINARY di server.',
                'authentication_plugin' => 'Klien backup tidak memiliki plugin autentikasi database yang sesuai. Gunakan mysqldump yang cocok melalui DB_DUMP_BINARY.',
                'database_permission' => 'Akun database tidak memiliki izin yang diperlukan untuk membuat backup SQL.',
                'database_connection' => 'Utilitas backup tidak dapat terhubung ke database. Periksa koneksi database server.',
                'client_incompatible' => 'Versi utilitas backup tidak mendukung opsi yang diperlukan. Gunakan versi mysqldump yang sesuai.',
                'storage_unavailable' => 'Penyimpanan sementara backup tidak tersedia atau ruang penyimpanan tidak mencukupi.',
                'output_empty' => 'Utilitas backup tidak menghasilkan file SQL. Periksa izin penyimpanan sementara dan konfigurasi klien database.',
                'unsupported_driver' => 'Backup SQL saat ini hanya mendukung MySQL dan MariaDB.',
                default => 'Periksa ketersediaan mysqldump, izin database, ruang penyimpanan, dan konfigurasi server.',
            };
            return back()->with('error', 'Backup SQL gagal. '.$message);
        }

        return response()->streamDownload(static function () use ($file): void {
            $stream = fopen($file, 'rb');
            if ($stream === false) throw new \RuntimeException('Could not open the temporary backup.');
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
                if (is_file($file)) @unlink($file);
            }
        }, 'backup-aplikasi-'.now()->format('Y-m-d_H-i-s').'.sql', [
            'Content-Type' => 'application/sql; charset=UTF-8',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
    public function index(): View
    {
        $tables = collect(Schema::getTableListing(null, false))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(function (string $name): array {
                try {
                    $count = DB::table($name)->count();
                } catch (\Throwable $exception) {
                    report($exception);
                    $count = null;
                }
                return ['name' => $name, 'count' => $count];
            });

        return view('admin.database.index', compact('tables'));
    }

    public function show(string $table): Response
    {
        abort_unless(in_array($table, Schema::getTableListing(null, false), true), 404);

        $tab = request()->query('tab', 'browse');
        abort_unless(is_string($tab) && in_array($tab, ['browse', 'structure'], true), 404);

        $normalizedTable = strtolower($table);
        $columns = collect(Schema::getColumns($table))->map(function (array $column) use ($normalizedTable): array {
            $name = $column['name'];
            $type = strtolower((string) ($column['type_name'] ?? ''));
            $sensitive = preg_match('/password|passwd|passphrase|secret|token|api[_-]?key|private[_-]?key|two[_-]?factor|recovery[_-]?code|credential|(^|_)otp($|_)|(^|_)salt($|_)/i', $name) === 1
                || ($normalizedTable === 'sessions' && in_array(strtolower($name), ['id', 'payload'], true))
                || (in_array($normalizedTable, ['jobs', 'failed_jobs', 'job_batches'], true) && in_array(strtolower($name), ['payload', 'exception', 'options'], true))
                || (in_array($normalizedTable, ['cache', 'cache_locks'], true) && in_array(strtolower($name), ['key', 'value', 'owner'], true));
            $binary = preg_match('/binary|blob|bytea|geometry/i', $type) === 1;
            $fullType = (string) ($column['type'] ?? $column['type_name'] ?? '');
            preg_match_all('/\b(unsigned|zerofill)\b/i', $fullType, $matches);
            $attributes = array_map('strtoupper', $matches[0]);
            if ($column['auto_increment'] ?? false) $attributes[] = 'AUTO_INCREMENT';
            return [
                'name' => $name,
                'masked' => $sensitive || $binary,
                'type' => trim(preg_replace('/\s*\b(?:unsigned|zerofill)\b/i', '', $fullType)),
                'nullable' => (bool) ($column['nullable'] ?? false),
                'attributes' => array_unique($attributes),
            ];
        })->all();

        $rows = null;
        $indexes = [];
        if ($tab === 'structure') {
            $indexes = Schema::getIndexes($table);
            $total = DB::table($table)->count();
        } else {
            $visibleColumns = collect($columns)->reject(fn (array $column) => $column['masked'])->pluck('name')->all();
            $query = DB::table($table);
            $visibleColumns ? $query->select($visibleColumns) : $query->selectRaw('1 AS __masked_row');
            if (in_array('id', $visibleColumns, true)) $query->orderBy('id');
            $rows = $query->paginate(25)->withQueryString();
            $total = $rows->total();
        }

        return response()->view('admin.database.show', compact('table', 'columns', 'rows', 'indexes', 'total', 'tab'))
            ->header('Cache-Control', 'private, no-store');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\OperationalDocument;
use App\Models\Unit;
use App\Models\Signatory;
use App\Services\OperationalSurveyorDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OperationalDocumentController extends Controller
{
    public function preview(Activity $activity, Unit $unit)
    {
        abort_unless($unit->group()->where('activity_id', $activity->id)->exists(), 404);
        $document = OperationalDocument::with('signatory')->where('activity_id', $activity->id)->where('unit_id', $unit->id)->firstOrFail();
        $fields = ['letter_number', 'surveyors', 'locations', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'];
        abort_unless($document->status === 'complete' && filled($activity->company_name) && filled($activity->description)
            && in_array($document->signature_type, ['cap', 'non-cap'], true) && $document->signatory
            && collect($fields)->every(fn ($field) => filled($document->{$field})), 422, 'Lengkapi data kegiatan dan dokumen sebelum melihat BA.');

        return response()->view('admin.operasional.ba-preview', compact('activity', 'unit'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function pdf(Activity $activity, Unit $unit, string $mode)
    {
        abort_unless(in_array($mode, ['view', 'download'], true), 404);
        abort_unless($unit->group()->where('activity_id', $activity->id)->exists(), 404);
        $document = OperationalDocument::with('signatory')->where('activity_id', $activity->id)->where('unit_id', $unit->id)->firstOrFail();
        $fields = ['letter_number', 'surveyors', 'locations', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'];
        abort_unless($document->status === 'complete' && filled($activity->company_name) && filled($activity->description) && in_array($document->signature_type, ['cap', 'non-cap'], true)
            && collect($fields)->every(fn ($field) => filled($document->{$field})) && $document->signatory, 422, 'Lengkapi data kegiatan dan dokumen sebelum melihat BA.');
        $signaturePath = $document->signature_type === 'cap' ? $document->signatory->stamped_signature_path : $document->signatory->signature_path;
        abort_unless(Storage::disk('local')->exists($signaturePath), 422, 'Gambar tanda tangan tidak tersedia.');
        $signatureBytes = Storage::disk('local')->get($signaturePath);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($signatureBytes);
        abort_unless(in_array($mime, ['image/png', 'image/jpeg'], true), 422, 'Format gambar tanda tangan tidak didukung.');
        $signatureData = 'data:'.$mime.';base64,'.base64_encode($signatureBytes);
        $surveyors = collect(preg_split('/\R/u', $document->surveyors))->map(fn ($item) => trim($item))->filter()->values();
        $locations = collect(preg_split('/\R/u', $document->locations))->map(fn ($item) => trim($item))->filter()->values();
        $startDate = $document->start_date->copy()->locale('id')->translatedFormat('l, d F Y');
        $endDate = $document->end_date->copy()->locale('id')->translatedFormat('l, j F Y');
        $fontPaths = $this->baFonts();
        $letterheadPath = public_path('images/ba-letterhead.jpg');
        abort_unless(is_file($letterheadPath), 503, 'Format lembar BA belum tersedia di server.');
        $letterheadData = 'data:image/jpeg;base64,'.base64_encode(file_get_contents($letterheadPath));
        $pdf = Pdf::setOption(['isRemoteEnabled' => false])
            ->loadView('admin.operasional.ba-pdf', compact('activity', 'unit', 'document', 'signatureData', 'surveyors', 'locations', 'startDate', 'endDate', 'fontPaths', 'letterheadData'))
            ->setPaper('a4');
        $filename = 'BA PELAKSANAAN '.Str::of($activity->name.' '.$unit->name)->replaceMatches('/[\\\\\/:*?"<>|\x00-\x1F]/u', '-')->limit(160, '').'.pdf';
        $response = $mode === 'download' ? $pdf->download($filename) : $pdf->stream($filename);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    private function baFonts(): array
    {
        $directory = storage_path('fonts');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $urls = [
            'light' => 'https://fonts.gstatic.com/s/montserrat/v31/JTUHjIg1_i6t8kCHKm4532VJOt5-QNFgpCs16Ew-.ttf',
            'semibold' => 'https://fonts.gstatic.com/s/montserrat/v31/JTUHjIg1_i6t8kCHKm4532VJOt5-QNFgpCu170w-.ttf',
        ];
        $paths = [];
        foreach ($urls as $weight => $url) {
            $path = $directory.'/ba-montserrat-'.$weight.'.ttf';
            if (! is_file($path) || filesize($path) < 1000) {
                $context = stream_context_create(['http' => ['timeout' => 10]]);
                $font = @file_get_contents($url, false, $context);
                if ($font === false || strlen($font) < 1000 || substr($font, 0, 4) !== "\x00\x01\x00\x00") {
                    abort(503, 'Font Montserrat belum tersedia. Periksa koneksi server ke Google Fonts dan coba lagi.');
                }
                if (file_put_contents($path, $font, LOCK_EX) === false) {
                    abort(500, 'Font Montserrat tidak dapat disimpan di server.');
                }
            }
            $paths[$weight] = str_replace('\\', '/', $path);
        }
        return $paths;
    }

    public function bulk(Activity $activity, OperationalSurveyorDirectory $directory)
    {
        $units = Unit::query()->whereHas('group', fn ($query) => $query->where('activity_id', $activity->id))
            ->with('group:id,name')->orderBy('name')->get();
        $documents = OperationalDocument::where('activity_id', $activity->id)->get()->keyBy('unit_id');
        $units = $units->reject(fn (Unit $unit) => $documents->get($unit->id)?->status === 'complete')->values();

        $signatories = Signatory::orderBy('name')->get();
        $surveyorOptions = $directory->options();
        $view = request()->query('layout') === 'lama'
            ? 'admin.operasional.bulk'
            : 'admin.operasional.bulk-design';
        return view($view, compact('activity', 'units', 'documents', 'signatories', 'surveyorOptions'));
    }

    public function store(Request $request, Activity $activity, OperationalSurveyorDirectory $directory)
    {
        $data = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.unit_id' => ['required', 'integer', 'distinct', Rule::exists('units', 'id')->whereIn('group_id', $activity->groups()->select('id'))],
            'records.*.letter_number' => ['nullable', 'string', 'max:255'],
            'records.*.surveyors' => ['nullable', 'array', 'max:100'],
            'records.*.surveyors.*' => ['nullable', 'string', 'max:255'],
            'records.*.locations' => ['nullable', 'array', 'max:100'],
            'records.*.locations.*' => ['nullable', 'string', 'max:255'],
            'records.*.start_date' => ['nullable', 'date'],
            'records.*.end_date' => ['nullable', 'date'],
            'records.*.status' => ['required', Rule::in(['draft', 'complete'])],
            'records.*.revision' => ['nullable', 'boolean'],
            'records.*.signatory_id' => ['nullable', 'integer', Rule::exists('signatories', 'id')],
            'records.*.signature_type' => ['nullable', Rule::in(['cap', 'non-cap'])],
            'records.*.signatory_position' => ['nullable', 'string', 'max:255'],
        ]);

        if ($request->input('bulk_design_submission') === '1') {
            $letterNumbers = [];
            foreach ($data['records'] as $index => $record) {
                $number = mb_strtolower(trim($record['letter_number'] ?? ''));
                if ($number !== '' && isset($letterNumbers[$number])) {
                    throw ValidationException::withMessages(["records.$index.letter_number" => 'Nomor surat E-Office sudah digunakan di baris lain.']);
                }
                if ($number !== '') {
                    $letterNumbers[$number] = true;
                }
            }
        }

        $validSurveyors = $directory->options()
            ->flatMap(fn (array $option) => [$option['value'], $option['username']])
            ->unique()->values()->all();
        $surveyorIds = $directory->uniqueIdsByName();
        $existingSurveyors = OperationalDocument::query()->where('activity_id', $activity->id)
            ->whereIn('unit_id', collect($data['records'])->pluck('unit_id'))
            ->get(['unit_id', 'surveyors'])->keyBy('unit_id');

        foreach ($data['records'] as $i => &$record) {
            $assignedIds = [];
            $enteredNames = [];
            $previousNames = preg_split('/\R/u', $existingSurveyors->get($record['unit_id'])?->surveyors ?? '') ?: [];
            $previousNames = array_map('trim', $previousNames);
            foreach ($record['surveyors'] ?? [] as $name) {
                $name = trim((string) $name);
                if ($name !== '' && ! in_array($name, $validSurveyors, true) && ! in_array($name, $previousNames, true)) {
                    throw ValidationException::withMessages(["records.$i.surveyors" => 'Nama Surveyor Tidak Ditemukan']);
                }
                if ($name !== '') {
                    $nameKey = mb_strtolower($name);
                    if (isset($enteredNames[$nameKey])) {
                        throw ValidationException::withMessages(["records.$i.surveyors" => 'Surveyor yang sama tidak boleh dipilih lebih dari satu kali pada unit ini.']);
                    }
                    $enteredNames[$nameKey] = true;
                    $id = $surveyorIds[mb_strtolower($name)] ?? null;
                    if ($id && isset($assignedIds[$id])) {
                        throw ValidationException::withMessages(["records.$i.surveyors" => 'Surveyor yang sama tidak boleh dipilih lebih dari satu kali pada unit ini.']);
                    }
                    if ($id) $assignedIds[$id] = true;
                    elseif (!in_array($name, $previousNames, true)) {
                        throw ValidationException::withMessages(["records.$i.surveyors" => 'Nama surveyor tidak dapat dipastikan karena sama dengan akun lain. Gunakan username yang unik.']);
                    }
                }
            }
            foreach (['surveyors', 'locations'] as $field) {
                $record[$field] = collect($record[$field] ?? [])->map(fn ($value) => trim((string) $value))->filter(fn ($value) => $value !== '')->implode("\n");
                if (mb_strlen($record[$field]) > 10000) {
                    throw ValidationException::withMessages(["records.$i.$field" => 'Jumlah karakter melebihi batas.']);
                }
            }
            foreach (['start_date', 'end_date'] as $field) {
                if (! empty($record[$field])) $record[$field] = \Carbon\Carbon::parse($record[$field])->format('Y-m-d');
            }
            if (! empty($record['start_date']) && ! empty($record['end_date']) && $record['end_date'] < $record['start_date']) {
                throw ValidationException::withMessages(["records.$i.end_date" => 'Tanggal akhir tidak boleh sebelum tanggal mulai.']);
            }
            if ($record['status'] === 'complete') {
                foreach (['letter_number', 'surveyors', 'locations', 'start_date', 'end_date', 'signatory_id', 'signature_type', 'signatory_position'] as $field) {
                    if (blank($record[$field] ?? null)) {
                        throw ValidationException::withMessages(["records.$i.$field" => 'Semua data wajib diisi untuk menandai lengkap.']);
                    }
                }
            }
            $record['_assigned_surveyor_ids'] = array_keys($assignedIds);
        }
        unset($record);

        DB::transaction(function () use ($data, $activity, $surveyorIds): void {
            // Serialize changes for the same surveyor when the users table supports row locks.
            $ids = collect($data['records'])->flatMap(fn ($record) => $record['_assigned_surveyor_ids'])->unique()->sort()->values();
            if ($ids->isNotEmpty()) \App\Models\User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);

            $scheduled = [];
            foreach ($data['records'] as $index => $record) {
                if (empty($record['start_date']) || empty($record['end_date'])) continue;
                $names = collect(preg_split('/\R/u', $record['surveyors'] ?? ''))->map(fn ($name) => mb_strtolower(trim($name)))->filter()->values()->all();
                $assigned = $record['_assigned_surveyor_ids'];
                foreach ($scheduled as $previous) {
                    if ($record['start_date'] <= $previous['end'] && $record['end_date'] >= $previous['start']
                        && (array_intersect($assigned, $previous['ids']) || array_intersect($names, $previous['names']))) {
                        throw ValidationException::withMessages(["records.$index.surveyors" => 'Jadwal surveyor bentrok dengan baris lain. Pilih surveyor atau tanggal yang berbeda.']);
                    }
                }
                $scheduled[] = ['start' => $record['start_date'], 'end' => $record['end_date'], 'ids' => $assigned, 'names' => $names];

                $conflicts = OperationalDocument::query()
                    ->whereNotNull('start_date')->whereNotNull('end_date')
                    ->where('start_date', '<', \Carbon\Carbon::parse($record['end_date'])->addDay()->format('Y-m-d'))
                    ->where('end_date', '>=', $record['start_date'])
                    ->where(function ($query) use ($activity, $data) {
                        $query->where('activity_id', '!=', $activity->id)
                            ->orWhereNotIn('unit_id', collect($data['records'])->pluck('unit_id')->all());
                    })->with(['assignedSurveyors:id', 'activity:id,name', 'unit:id,name'])->get();
                foreach ($conflicts as $conflict) {
                    $conflictNames = collect(preg_split('/\R/u', $conflict->surveyors ?? ''))->map(fn ($name) => mb_strtolower(trim($name)))->filter()->values();
                    $conflictIds = $conflict->assignedSurveyors->pluck('id')->merge($conflictNames->map(fn ($name) => $surveyorIds[$name] ?? null)->filter())->all();
                    if (array_intersect($assigned, $conflictIds) || array_intersect($names, $conflictNames->all())) {
                        $unitName = $conflict->unit?->name ?? '-';
                        $activityName = $conflict->activity?->name ?? '-';
                        $period = $conflict->start_date->format('d-m-Y').' s.d. '.$conflict->end_date->format('d-m-Y');
                        throw ValidationException::withMessages(["records.$index.surveyors" => "Jadwal surveyor bentrok dengan $activityName, unit $unitName ($period). Pilih surveyor atau tanggal lain."]);
                    }
                }
            }
            foreach ($data['records'] as $record) {
                $assignedIds = $record['_assigned_surveyor_ids'];
                unset($record['_assigned_surveyor_ids']);
                $existing = OperationalDocument::where('activity_id', $activity->id)->where('unit_id', $record['unit_id'])->lockForUpdate()->first();
                if ($existing?->status === 'complete' && empty($record['revision'])) {
                    throw ValidationException::withMessages(['records' => 'Data unit yang sudah lengkap tidak dapat diubah.']);
                }
                if ($record['status'] === 'draft' && in_array($existing?->status, ['complete', 'draft_revision'], true)) {
                    $record['status'] = 'draft_revision';
                }
                unset($record['revision']);
                $document = OperationalDocument::updateOrCreate(['activity_id' => $activity->id, 'unit_id' => $record['unit_id']], $record);
                $document->assignedSurveyors()->sync($assignedIds);
            }
        });

        $redirect = redirect()->route('admin.operasional.dashboard', $activity)
            ->with('success', 'Kebutuhan dokumen berhasil disimpan.');
        if ($request->input('bulk_submission') === '1') {
            $redirect->with('operational_bulk_saved', collect($data['records'])->pluck('unit_id')->all());
        }
        if ($request->input('bulk_design_submission') === '1') {
            $redirect->with('operational_bulk_design_saved', true);
        }

        return $redirect;
    }
}

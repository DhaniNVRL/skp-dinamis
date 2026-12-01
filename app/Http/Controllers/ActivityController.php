<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Activity;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;


class ActivityController extends Controller
{
    public function updateSurveyStatus(Request $request, Activity $activity)
    {
        $data = $request->validate(['survey_open' => ['required', 'boolean']]);
        $activity->survey_open = (bool) $data['survey_open'];
        $activity->save();
        return redirect()->route('admin.activity')->with('success', $activity->survey_open
            ? 'Survei untuk activity ini telah dibuka bagi responden.'
            : 'Survei untuk activity ini telah ditutup bagi responden.');
    }
    public function operationalIndex()
    {
        $activities = Activity::query()
            ->latest('created_at')
            ->latest('id')
            ->get();
        $documentDates = \App\Models\OperationalDocument::query()
            ->selectRaw('activity_id, MIN(start_date) as start_date, MAX(end_date) as end_date')
            ->groupBy('activity_id')->get()->keyBy('activity_id');

        return view('admin.operasional.index', compact('activities', 'documentDates'));
    }

    public function operationalDashboard(Activity $activity, \App\Services\OperationalSurveyorDirectory $directory)
    {
        $groups = $activity->groups()->orderBy('name')->get();
        $units = \App\Models\Unit::query()
            ->whereIn('group_id', $groups->pluck('id'))
            ->with('group:id,name')
            ->orderBy('name')
            ->get();

        $documents = \App\Models\OperationalDocument::with('signatory')->where('activity_id', $activity->id)->get()->keyBy('unit_id');
        $signatories = \App\Models\Signatory::orderBy('name')->get();
        $surveyorOptions = $directory->options();
        return view('admin.operasional.dashboard', compact('activity', 'groups', 'units', 'documents', 'signatories', 'surveyorOptions'));
    }

    public function index()
    {
        $activities = Activity::query()
            ->latest('created_at')
            ->latest('id')
            ->get();

        return view('admin.activities.index', compact('activities'));
    }

    public function masterdata(){
        $activities = Activity::all();
        return view('admin.masterdata.activity', compact('activities'));
    }

    public function store(Request $request){

        $request->validate([
            'name' => 'required|array|min:1',
            'name.*' => 'required|string|max:255',
            'description' => 'required|array|min:1',
            'description.*' => 'required|string',
            'company_name' => 'nullable|array',
            'company_name.*' => 'nullable|string|max:255',
        ]);

        $nameList = $request->input('name');
        $descriptionList = $request->input('description');
        $companyNames = $request->input('company_name', []);

        try {
            DB::transaction(function () use ($nameList, $descriptionList, $companyNames): void {
            for ($i = 0; $i < count($nameList); $i++) {
                Activity::create([
                    'name' => $nameList[$i],
                    'description' => $descriptionList[$i],
                    'company_name' => $companyNames[$i] ?? null,
                ]);
            }
            });
            return redirect()->back()->with('success', 'Data berhasil disimpan!');
         } catch (Throwable $error) {
            report($error);
            return redirect()->back()->with('error', 'Data activity gagal disimpan.');
        }

    }

    public function export(){
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Header
        $sheet->setCellValue('A1', 'name');
        $sheet->setCellValue('B1', 'description');
        $sheet->setCellValue('C1', 'company_name');

        // Kosongkan baris kedua untuk input user nanti
        $sheet->setCellValue('A2', '');
        $sheet->setCellValue('B2', '');

        // Download file
        $writer = new Xlsx($spreadsheet);
        $filename = 'template_import_activities.xlsx';

        // Buat file untuk download langsung
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename);
    }

    public function import(Request $request){
        $request -> validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
        ]);

        try {
            $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
            $rows = $spreadsheet->getActiveSheet()->toArray();
            $data = [];

            foreach ($rows as $index => $row) {
                if ($index === 0 || trim((string) ($row[0] ?? '')) === '') {
                    continue;
                }

                $item = [
                    'name' => trim((string) $row[0]),
                    'description' => trim((string) ($row[1] ?? '')),
                    'company_name' => trim((string) ($row[2] ?? '')) ?: null,
                ];
                $validator = Validator::make($item, [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['required', 'string'],
                    'company_name' => ['nullable', 'string', 'max:255'],
                ]);

                if ($validator->fails()) {
                    throw ValidationException::withMessages([
                        'file' => 'Activity pada baris '.($index + 1).' tidak valid.',
                    ]);
                }

                $data[] = $item;
            }

            if ($data === []) {
                throw ValidationException::withMessages(['file' => 'Tidak ada activity untuk diimport.']);
            }

            DB::transaction(fn () => collect($data)->each(fn ($item) => Activity::create($item)));
            $spreadsheet->disconnectWorksheets();

            return back()->with('success', count($data).' activity berhasil diimport.');
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable $error) {
            report($error);

            return back()->with('error', 'Import activity gagal. Periksa kembali format file.');
        }
    }

    public function destroy($id)
    {
        $activity = Activity::findOrFail($id);

        app(\App\Services\SurveyHierarchyDeletion::class)->activities([(int) $activity->id]);
        return redirect()
            ->route('admin.activity')
            ->with('success', 'Data berhasil dihapus.');
    }

    public function edit($id)
    {
        return response()->json(
            Activity::query()->findOrFail($id)
        );
    }

    public function bulkDelete(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:activities,id'],
        ]);

        app(\App\Services\SurveyHierarchyDeletion::class)->activities($validated['ids']);

        return back()->with('successdelete', 'Data terpilih berhasil dihapus.');
    }

    public function update(Request $request, $id)
    {
        $activity = Activity::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'required|string',
            'company_name' => 'nullable|string|max:255',
        ]);

        $activity->update($validated);

        return redirect()
            ->route('admin.activity')
            ->with('success', 'Data berhasil diperbarui.');
    }

}

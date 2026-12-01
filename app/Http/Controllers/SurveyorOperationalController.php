<?php

namespace App\Http\Controllers;

use App\Models\OperationalDocument;
use App\Models\Unit;
use Illuminate\Http\Request;

class SurveyorOperationalController extends Controller
{
    private function surveyorId(): int
    {
        $user = auth()->user();
        abort_unless($user?->hasRole('surveyor'), 403);
        return (int) $user->id;
    }

    public function index(Request $request)
    {
        $surveyorId = $this->surveyorId();
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $documents = OperationalDocument::query()
            ->where('status', 'complete')
            ->whereHas('assignedSurveyors', fn ($query) => $query->where('users.id', $surveyorId))
            ->whereHas('unit.group', fn ($query) => $query->whereColumn('groups.activity_id', 'operational_documents.activity_id'))
            ->with(['activity:id,name,description,company_name', 'unit.group:id,name,activity_id', 'signatory'])
            ->when($filters['search'] ?? null, function ($query, $search) {
                $query->where(function ($nested) use ($search) {
                    $nested->where('letter_number', 'like', '%'.$search.'%')
                        ->orWhereHas('unit', fn ($unit) => $unit->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('activity', fn ($activity) => $activity->where('name', 'like', '%'.$search.'%'))
                        ->orWhereHas('unit.group', fn ($group) => $group->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest('updated_at')->latest('id')->paginate(15)->withQueryString();

        return view('surveyor.operasional.index', compact('documents', 'filters'));
    }

    public function pdf(Unit $unit, string $mode, OperationalDocumentController $documents)
    {
        $surveyorId = $this->surveyorId();
        $document = OperationalDocument::query()->with('activity')
            ->where('unit_id', $unit->id)->where('status', 'complete')
            ->whereHas('assignedSurveyors', fn ($query) => $query->where('users.id', $surveyorId))
            ->whereHas('unit.group', fn ($query) => $query->whereColumn('groups.activity_id', 'operational_documents.activity_id'))
            ->firstOrFail();
        abort_unless($document->activity, 404);
        return $documents->pdf($document->activity, $unit, $mode);
    }
}

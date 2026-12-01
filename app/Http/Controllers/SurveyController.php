<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Competitor;
use App\Models\Form;
use App\Models\RespondentCompetitor;
use App\Models\SubUnit;
use App\Models\SubUnitQuestion;
use App\Models\SurveySession;
use App\Models\SurveyDraft;
use App\Models\UserProfile;
use App\Services\BlockedFeedbackPhraseService;
use App\Services\UnitCompetitorVisibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SurveyController extends Controller
{
    private const PER_SUBUNIT_TYPES = [2, 3, 8, 9, 10, 15, 16, 17, 19];

    private const COMPETITOR_TYPES = [11, 13];

    private const DESCRIPTION_TYPE = 12;

    public function index(): RedirectResponse
    {
        $profile = $this->completeProfile();
        $session = SurveySession::where('user_id', Auth::id())->first();

        if ($session?->status === 'completed') {
            return redirect()->route('user.dashboard')
                ->with('error', 'Survei sudah selesai dan akun terkunci. Admin harus melakukan Reset Account sebelum pengisian dapat dimulai kembali.');
        }

        $form = $session?->current_form_id
            ? Form::where('group_id', $profile->group_id)->find($session->current_form_id)
            : null;

        $form ??= Form::where('group_id', $profile->group_id)
            ->orderBy('no_urut')
            ->orderBy('id')
            ->first();

        abort_unless($form, 404, 'Form survei untuk group Anda belum tersedia.');

        SurveySession::updateOrCreate(
            ['user_id' => Auth::id()],
            [
                'activity_id' => $profile->activity_id,
                'group_id' => $profile->group_id,
                'unit_id' => $profile->unit_id,
                'current_form_id' => $form->id,
                'status' => 'in_progress',
                'started_at' => $session?->started_at ?? now(),
                'finished_at' => null,
            ]
        );

        return redirect()->route('survey.show', $form);
    }

    public function show(Form $form): View|RedirectResponse
    {
        $profile = $this->completeProfile();

        abort_unless((int) $form->group_id === (int) $profile->group_id, 403);
        $mergeService = app(\App\Services\FormMergeService::class);
        $rootForm = $mergeService->root($form);
        if (! $form->is($rootForm)) {
            return redirect()->route('survey.show', $rootForm);
        }
        $form = $rootForm;

        $session = SurveySession::where('user_id', Auth::id())->first();
        if ($session?->status === 'completed') {
            return redirect()->route('user.dashboard')
                ->with('error', 'Survei yang telah selesai tidak dapat dibuka kembali sebelum Admin melakukan Reset Account.');
        }

        if (Auth::user()?->hasRole('user') && ($incomplete = $this->firstIncompleteForm($profile, $form))) {
            return redirect()->route('survey.show', $incomplete)
                ->with('error', 'Lengkapi form sebelumnya sebelum melanjutkan survei.');
        }

        $branching = app(\App\Services\SurveyBranchingService::class);
        $mergedForms = $mergeService->members($form)
            ->reject(fn (Form $member) => $branching->shouldSkipForm($member, (int) Auth::id()))
            ->values();

        if ($mergedForms->isEmpty()) {
            $nextVisibleForm = $branching->nextVisibleForm($form, (int) Auth::id());

            return $nextVisibleForm
                ? redirect()->route('survey.show', $nextVisibleForm)
                : redirect()->route('survey.finish.page');
        }

        $forms = Form::where('group_id', $profile->group_id)
            ->orderBy('no_urut')
            ->orderBy('id')
            ->get();

        $visibleForms = $mergeService->pages($forms)
            ->filter(function (Form $page) use ($mergeService, $branching): bool {
                return $mergeService->members($page)
                    ->contains(fn (Form $member) => ! $branching->shouldSkipForm($member, (int) Auth::id()));
            })
            ->values();
        $visibleCurrentIndex = $visibleForms->search(fn (Form $item) => $item->is($form));
        abort_if($visibleCurrentIndex === false, 404);

        $surveyForms = $mergedForms->map(
            fn (Form $member) => $this->surveyFormContext($member, $profile, $branching)
        );
        $primaryContext = $surveyForms->first();
        $form = $primaryContext['form'];

        $surveyDraft = Schema::hasTable('survey_drafts')
            ? SurveyDraft::query()
                ->where('user_id', Auth::id())
                ->where('form_id', $form->id)
                ->first()
            : null;

        SurveySession::updateOrCreate(
            ['user_id' => Auth::id()],
            [
                'activity_id' => $profile->activity_id,
                'group_id' => $profile->group_id,
                'unit_id' => $profile->unit_id,
                'current_form_id' => $form->id,
                'status' => 'in_progress',
                'started_at' => $session?->started_at ?? now(),
                'finished_at' => null,
            ]
        );

        return view('user.survey.index', [
            'form' => $form,
            'surveyForms' => $surveyForms,
            'questions' => $primaryContext['questions'],
            'subunits' => $primaryContext['subunits'],
            'activeMapSubUnit' => $primaryContext['activeMapSubUnit'],
            'competitors' => $primaryContext['competitors'],
            'respondentCompetitors' => $primaryContext['respondentCompetitors'],
            'answerMap' => $primaryContext['answerMap'],
            'surveyDraftPayload' => $surveyDraft?->payload ?? [],
            'blockedFeedbackPhrases' => app(BlockedFeedbackPhraseService::class)->active(),
            'conditionalBranches' => $primaryContext['conditionalBranches'],
            'previousForm' => $visibleCurrentIndex > 0 ? $visibleForms[$visibleCurrentIndex - 1] : null,
            'nextForm' => $visibleCurrentIndex < $visibleForms->count() - 1 ? $visibleForms[$visibleCurrentIndex + 1] : null,
            'firstQuestionForm' => $visibleForms->first(
                fn (Form $item) => $mergeService->members($item)
                    ->contains(fn (Form $member) => (int) $member->formtype_id !== self::DESCRIPTION_TYPE)
            ),
            'pageHasQuestions' => $mergedForms
                ->contains(fn (Form $member) => (int) $member->formtype_id !== self::DESCRIPTION_TYPE),
            'isLastForm' => $visibleCurrentIndex === $visibleForms->count() - 1,
            'canUseUnlockedAutofill' => Auth::user()?->hasRole('user')
                && $session?->reopened_at !== null,
            // Nomor tampilan mengikuti no_urut asli. Form yang dilewati tidak
            // membuat form setelahnya dinomori ulang (mis. 6 langsung 8).
            'currentPosition' => $visibleCurrentIndex + 1,
            'totalForms' => $visibleForms->count(),
        ]);
    }

    private function surveyFormContext(Form $form, UserProfile $profile, $branching): array
    {
        $form->load([
            'description', 'formtype', 'questions', 'questions.questiontype',
            'questions.options' => fn ($query) => $query->orderByRaw('CAST(no AS UNSIGNED) ASC')->orderBy('id'),
        ]);
        $subunits = SubUnit::query()->where('unit_id', $profile->unit_id)->orderBy('name')->get();
        $activeRows = SubUnitQuestion::query()
            ->where('form_id', $form->id)
            ->whereIn('subunit_id', $subunits->pluck('id'))
            ->get();
        $activeMapSubUnit = $activeRows
            ->groupBy(fn ($row) => $row->form_id.'-'.$row->question_id)
            ->map(fn ($rows) => $rows->pluck('subunit_id')->map(fn ($id) => (int) $id)->unique()->values()->all())
            ->all();
        if ((int) $form->formtype_id !== self::DESCRIPTION_TYPE) {
            $form->setRelation('questions', $form->questions->whereIn('id', $activeRows->pluck('question_id')->unique())->values());
        }
        $answerMap = [];
        Answer::query()->where('user_id', Auth::id())->where('form_id', $form->id)->get()
            ->each(function (Answer $answer) use (&$answerMap): void {
                $targetId = $answer->respondent_competitor_id ?? $answer->competitor_id ?? 0;
                $answerMap[$answer->question_id][$answer->subunit_id ?? 0][$targetId]
                    = is_array($answer->answer) ? $answer->answer : ['value' => $answer->answer];
            });

        return [
            'form' => $form,
            'questions' => $form->questions,
            'subunits' => $subunits,
            'activeMapSubUnit' => $activeMapSubUnit,
            'competitors' => app(UnitCompetitorVisibilityService::class)->filterForUnit(
                Competitor::query()->where('group_id', $profile->group_id)->orderBy('name')->get(),
                $profile->unit_id ? (int) $profile->unit_id : null
            ),
            'respondentCompetitors' => Schema::hasTable('respondent_competitors')
                ? RespondentCompetitor::query()->where('user_id', Auth::id())->where('form_id', $form->id)->orderBy('position')->get()
                : collect(),
            'answerMap' => $answerMap,
            'conditionalBranches' => $branching->definitions($form),
        ];
    }

    public function finishPage(): View|RedirectResponse
    {
        $profile = $this->completeProfile();
        $session = SurveySession::where('user_id', Auth::id())->first();

        if ($session?->status === 'completed') {
            return redirect()->route('user.dashboard');
        }

        if (! $session) {
            return redirect()->route('survey.index')
                ->with('error', 'Mulai survei sebelum menyelesaikannya.');
        }

        if (Auth::user()?->hasRole('user') && ($incomplete = $this->firstIncompleteForm($profile))) {
            return redirect()->route('survey.show', $incomplete)
                ->with('error', 'Masih ada pertanyaan yang belum lengkap. Silakan lengkapi form ini sebelum submit.');
        }

        $lastForm = Form::where('group_id', $profile->group_id)
            ->orderByDesc('no_urut')
            ->orderByDesc('id')
            ->first();

        return view('user.survey.finish', compact('lastForm'));
    }

    public function finish(
            Request $request
        ): RedirectResponse {
            $session = SurveySession::query()
                ->where(
                    'user_id',
                    Auth::id()
                )
                ->first();

            if (!$session) {
                return redirect()
                    ->route('user.dashboard')
                    ->with(
                        'error',
                        'Session survei tidak ditemukan.'
                    );
            }

            // Jika sudah selesai, jangan diproses
            // kembali.
            if ($session->status === 'completed') {
                if ($this->isSurveyor()) {
                    return redirect()
                        ->route('user.dashboard')
                        ->with('error', 'Simulasi sudah selesai dan terkunci. Hubungi Admin untuk melakukan Reset Account.');
                }

                Auth::logout();

                $request
                    ->session()
                    ->invalidate();

                $request
                    ->session()
                    ->regenerateToken();

                return redirect()
                    ->route('login')
                    ->with(
                        'finish',
                        'Terima kasih, nilai sudah terinput.'
                    );
            }

            if (Auth::user()?->hasRole('user')) {
                $profile = $this->completeProfile();
                abort_unless((int) $session->activity_id === (int) $profile->activity_id
                    && (int) $session->group_id === (int) $profile->group_id
                    && (int) $session->unit_id === (int) $profile->unit_id, 409, 'Profil survei berubah. Mulai ulang survei sebelum submit.');
                if ($incomplete = $this->firstIncompleteForm($profile)) {
                    return redirect()->route('survey.show', $incomplete)
                        ->with('error', 'Masih ada pertanyaan yang belum lengkap. Silakan lengkapi form ini sebelum submit.');
                }
            }

            // Selesaikan survei.
            $session->update([
                'status' => 'completed',
                'finished_at' => now(),
                'current_form_id' => null,
            ]);

            if (Schema::hasTable('survey_drafts')) {
                SurveyDraft::query()
                    ->where('user_id', Auth::id())
                    ->delete();
            }

            if ($this->isSurveyor()) {
                return redirect()
                    ->route('user.dashboard')
                    ->with('success', 'Simulasi selesai dan dikunci. Jawaban serta profil tetap tersimpan sampai Admin melakukan Reset Account.');
            }

            // Logout responden.
            Auth::logout();

            // Hapus session login lama.
            $request
                ->session()
                ->invalidate();

            $request
                ->session()
                ->regenerateToken();

            // Redirect ke login dengan alert.
            return redirect()
                ->route('login')
                ->with(
                    'status',
                    'Terima kasih, nilai sudah terinput.'
                );
        }

    private function completeProfile(): UserProfile
    {
        $profile = UserProfile::where('user_id', Auth::id())->first();

        if (!$profile || !$profile->activity_id || !$profile->group_id || !$profile->unit_id) {
            abort(403, 'Lengkapi profil responden sebelum memulai survei.');
        }

        return $profile;
    }

    private function isSurveyor(): bool
    {
        return Auth::user()?->isSimulationAccount() ?? false;
    }

    public function firstIncompleteForm(UserProfile $profile, ?Form $stopBefore = null): ?Form
    {
        $forms = Form::query()->where('group_id', $profile->group_id)
            ->with(['questions', 'questions.questiontype', 'questions.options'])
            ->orderBy('no_urut')->orderBy('id')->get();
        $subunitIds = SubUnit::query()->where('unit_id', $profile->unit_id)->pluck('id');
        $activeRows = SubUnitQuestion::query()->whereIn('form_id', $forms->pluck('id'))
            ->whereIn('subunit_id', $subunitIds)->get()->groupBy('form_id');
        $answers = Answer::query()->where('user_id', Auth::id())->whereIn('form_id', $forms->pluck('id'))
            ->get()->groupBy('form_id');
        $competitorIds = app(UnitCompetitorVisibilityService::class)->filterForUnit(
            Competitor::query()->where('group_id', $profile->group_id)->get(),
            $profile->unit_id ? (int) $profile->unit_id : null
        )->pluck('id')->map(fn ($id) => (int) $id);
        $branching = app(\App\Services\SurveyBranchingService::class);
        $merge = app(\App\Services\FormMergeService::class);
        $validator = app(AnswerController::class);

        foreach ($merge->pages($forms) as $page) {
            if ($stopBefore && $page->is($stopBefore)) break;
            $members = $forms->filter(fn (Form $candidate) => $candidate->is($page)
                || (int) $candidate->merge_parent_id === (int) $page->id);
            foreach ($members as $form) {
                if ((int) $form->formtype_id === self::DESCRIPTION_TYPE
                    || $branching->shouldSkipForm($form, (int) Auth::id())) continue;

                $rows = $activeRows->get($form->id, collect());
                $questions = $form->questions->whereIn('id', $rows->pluck('question_id')->unique())
                    ->reject(fn ($question) => $this->isTitleQuestion($form, $question))->values();
                if ($questions->isEmpty()) continue;
                $saved = $answers->get($form->id, collect());
                $payloads = [];
                foreach ($saved as $answer) {
                    $payload = is_array($answer->answer) ? $answer->answer : ['value' => $answer->answer];
                    if (in_array((int) $form->formtype_id, [6, 7], true)) {
                        $payload = ['value' => collect($payload)->map(fn ($rank) => [
                            'option_id' => data_get($rank, 'option_id', data_get($rank, 'value')),
                            'child' => data_get($rank, 'child'),
                        ])->all()];
                    }
                    if (in_array((int) $form->formtype_id, self::PER_SUBUNIT_TYPES, true)) {
                        $payloads[$answer->question_id][$answer->subunit_id] = $payload;
                    } elseif (in_array((int) $form->formtype_id, self::COMPETITOR_TYPES, true) && $answer->competitor_id) {
                        $payloads[$answer->question_id][$answer->competitor_id] = $payload;
                    } else {
                        $payloads[$answer->question_id] = $payload;
                    }
                }

                $hiddenIds = $branching->hiddenQuestionIds($form, $payloads);
                $questions = $questions->reject(fn ($question) => $hiddenIds->contains((int) $question->id))->values();
                if ($questions->isEmpty()) continue;

                if ((int) $form->formtype_id === 14) {
                    $competitors = RespondentCompetitor::query()->where('user_id', Auth::id())->where('form_id', $form->id)->get();
                    if ($competitors->isEmpty()) return $page;
                    foreach ($competitors as $competitor) {
                        if (blank($competitor->name)) return $page;
                        foreach ($questions as $question) {
                            $answer = $saved->first(fn (Answer $item) => (int) $item->question_id === (int) $question->id
                                && (int) $item->respondent_competitor_id === (int) $competitor->id);
                            $value = is_array($answer?->answer) ? data_get($answer->answer, 'value') : $answer?->answer;
                            if (! in_array((string) $value, ['0', '1', '2', '3', '4', '5', '6', '7'], true)) return $page;
                        }
                    }
                    continue;
                }

                $questions->each(fn ($question) => $question->setRelation('form', $form));
                if ($validator->validateAnswers($form, $questions, $rows, $competitorIds, $payloads) !== []) return $page;
            }
        }

        return null;
    }

    private function isTitleQuestion(Form $form, $question): bool
    {
        return $question->questiontype?->isTitleOnly()
            || (
                (int) $form->formtype_id !== 1
                && (int) $question->questiontype_id === 1
            );
    }

}


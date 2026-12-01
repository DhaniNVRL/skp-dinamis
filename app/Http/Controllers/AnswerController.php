<?php

namespace App\Http\Controllers;

use App\Models\Answer;
use App\Models\Competitor;
use App\Models\Form;
use App\Models\Question;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AnswerController extends Controller
{
    private const PER_SUBUNIT_TYPES = [
        2,
        3,
        8,
        9,
        10,
        15,
        16,
        17,
        19,
    ];

    private const FEEDBACK_TYPES = [
        8,
        9,
        10,
    ];

    private const COMPETITOR_TYPES = [
        11,
        13,
    ];

    private const CUSTOMER_TYPES = [
        2,
        3,
        15,
        16,
        17,
        19,
    ];

    private const MEANINGFUL_ANSWER_ROLE_IDS = [
        2,
        4,
    ];

    private const MEANINGLESS_ANSWERS = [
        'tidak ada',
        'tidak ada saran',
        'tidak ada keluhan',
        'tidak ada keunggulan',
        'tidak ada masukan',
        'tidak ada komentar',
        'tidak ada jawaban',

        'ga ada',
        'gak ada',
        'nggak ada',
        'ngga ada',
        'enggak ada',
        'g ada',
        'gada',

        'belum ada',
        'nihil',
        'kosong',

        'tidak tahu',
        'ga tahu',
        'gak tahu',
        'nggak tahu',
        'ngga tahu',
        'enggak tahu',
        'g tahu',
        'kurang tahu',
        'entah',

        'terserah',
        'skip',
        'lewati',
        'pass',

        'none',
        'nothing',
        'nil',

        'n a',
        'na',

        'no comment',
        'no comments',
        'no suggestion',
        'no suggestions',
        'no complaint',
        'no complaints',
        'no idea',
        'nothing to say',
    ];

    public function store(
        Request $request,
        Form $form
    ): RedirectResponse {
        return $this->saveAnswers(
            $request,
            $form
        );
    }

    public function update(
        Request $request,
        Form $form
    ): RedirectResponse {
        return $this->saveAnswers(
            $request,
            $form
        );
    }

    private function saveAnswers(
        Request $request,
        Form $form
    ): RedirectResponse {
        $mergeService = app(\App\Services\FormMergeService::class);
        if (Auth::user()?->hasRole('user')) {
            $profile = UserProfile::query()->where('user_id', Auth::id())->firstOrFail();
            abort_unless((int) $form->group_id === (int) $profile->group_id, 403);
            $incomplete = app(SurveyController::class)->firstIncompleteForm($profile, $mergeService->root($form));
            if ($incomplete) {
                return redirect()->route('survey.show', $incomplete)
                    ->with('error', 'Lengkapi form sebelumnya sebelum melanjutkan survei.');
            }
        }
        $forms = $mergeService->members($form);

        DB::transaction(function () use ($request, $forms): void {
            foreach ($forms as $member) {
                $this->saveSingleFormAnswers($request, $member, false);
            }
        });

        return $this->goToNextForm($forms->last());
    }

    private function saveSingleFormAnswers(
        Request $request,
        Form $form,
        bool $navigate = true
    ): ?RedirectResponse {
        $profile = UserProfile::query()
            ->where(
                'user_id',
                Auth::id()
            )
            ->firstOrFail();

        abort_unless(
            (int) $form->group_id
                ===
            (int) $profile->group_id,
            403,
            'Form tidak tersedia untuk responden ini.'
        );

        $session = SurveySession::query()
            ->where(
                'user_id',
                Auth::id()
            )
            ->first();

        abort_unless(
            $session,
            409,
            'Sesi survei belum dimulai.'
        );

        abort_unless(
            (int) $session->group_id
                ===
            (int) $profile->group_id
            &&
            (int) $session->unit_id
                ===
            (int) $profile->unit_id,
            409,
            'Profil responden berubah. Mulai ulang sesi survei sebelum menyimpan jawaban.'
        );

        abort_if(
            $session?->status === 'completed',
            403,
            'Survei sudah selesai dan akun harus direset oleh Admin sebelum jawaban dapat diubah.'
        );

        $branching = app(\App\Services\SurveyBranchingService::class);

        if ($branching->shouldSkipForm($form, (int) Auth::id())) {
            return $navigate ? $this->goToNextForm($form) : null;
        }

        if (
            (int) $form->formtype_id
            === 12
        ) {
            return $navigate ? $this->goToNextForm($form) : null;
        }

        $form->load([
            'questions',

            'questions.options' =>
                function ($query) {
                    $query
                        ->orderByRaw(
                            'CAST(no AS UNSIGNED) ASC'
                        )
                        ->orderBy('id');
                },

            'questions.questiontype',
        ]);

        $subunitIds = SubUnit::query()
            ->where(
                'unit_id',
                $profile->unit_id
            )
            ->pluck('id')
            ->map(
                fn ($id) =>
                    (int) $id
            );

        $activeRows =
            SubUnitQuestion::query()
                ->where(
                    'form_id',
                    $form->id
                )
                ->whereIn(
                    'subunit_id',
                    $subunitIds
                )
                ->get();

        $activeQuestionIds =
            $activeRows
                ->pluck('question_id')
                ->map(
                    fn ($id) =>
                        (int) $id
                )
                ->unique()
                ->values();

        $questions =
            $form->questions
                ->whereIn(
                    'id',
                    $activeQuestionIds
                )
                ->values();

        $competitorIds =
            collect();

        if (
            in_array(
                (int) $form->formtype_id,
                self::COMPETITOR_TYPES,
                true
            )
        ) {
            $competitorIds =
                app(
                    UnitCompetitorVisibilityService::class
                )
                    ->filterForUnit(
                        Competitor::query()
                            ->where(
                                'group_id',
                                $profile->group_id
                            )
                            ->get(),

                        $profile->unit_id
                            ? (int) $profile->unit_id
                            : null
                    )
                    ->pluck('id')
                    ->map(
                        fn ($id) =>
                            (int) $id
                    );
        }

        $answers =
            (array) $request->input(
                'answers',
                []
            );

        $hiddenConditionalQuestionIds =
            $branching->hiddenQuestionIds(
                $form,
                $answers
            );

        $questions =
            $questions
                ->reject(
                    fn ($question) =>
                        $hiddenConditionalQuestionIds
                            ->contains(
                                (int) $question->id
                            )
                )
                ->values();

        if (
            (int) $form->formtype_id
            === 14
        ) {
            return $this
                ->saveRespondentCompetitorAnswers(
                    $request,
                    $form,
                    $profile,
                    $questions,
                    $answers,
                    $navigate
                );
        }

        $errors =
            $this->validateAnswers(
                $form,
                $questions,
                $activeRows,
                $competitorIds,
                $answers
            );

        if (
            !empty($errors)
        ) {
            throw ValidationException
                ::withMessages(
                    $errors
                );
        }

        DB::transaction(
            function () use (
                $form,
                $questions,
                $activeRows,
                $competitorIds,
                $answers,
                $hiddenConditionalQuestionIds
            ): void {
                if (
                    $hiddenConditionalQuestionIds
                        ->isNotEmpty()
                ) {
                    Answer::query()
                        ->where(
                            'user_id',
                            Auth::id()
                        )
                        ->where(
                            'form_id',
                            $form->id
                        )
                        ->whereIn(
                            'question_id',
                            $hiddenConditionalQuestionIds
                        )
                        ->delete();
                }

                foreach (
                    $questions as $question
                ) {
                    if (
                        $this->isTitleQuestion(
                            $form,
                            $question
                        )
                    ) {
                        continue;
                    }

                    $questionPayload =
                        Arr::get(
                            $answers,
                            (string) $question->id,
                            []
                        );

                    if (
                        in_array(
                            (int) $form->formtype_id,
                            self::PER_SUBUNIT_TYPES,
                            true
                        )
                    ) {
                        $targetIds =
                            $activeRows
                                ->where(
                                    'question_id',
                                    $question->id
                                )
                                ->pluck(
                                    'subunit_id'
                                )
                                ->map(
                                    fn ($id) =>
                                        (int) $id
                                )
                                ->unique();

                        foreach (
                            $targetIds
                            as $subunitId
                        ) {
                            $value =
                                Arr::get(
                                    $questionPayload,
                                    (string) $subunitId,
                                    []
                                );

                            $this->saveAnswer(
                                $form,
                                $question->id,
                                (array) $value,
                                $subunitId,
                                null
                            );
                        }

                        continue;
                    }

                    if (
                        in_array(
                            (int) $form->formtype_id,
                            self::COMPETITOR_TYPES,
                            true
                        )
                    ) {
                        if ((int) $question->questiontype_id === 3) {
                            $this->saveAnswer(
                                $form,
                                $question->id,
                                (array) $questionPayload,
                                null,
                                null
                            );

                            continue;
                        }

                        foreach (
                            $competitorIds
                            as $competitorId
                        ) {
                            $value =
                                Arr::get(
                                    $questionPayload,
                                    (string) $competitorId,
                                    []
                                );

                            $this->saveAnswer(
                                $form,
                                $question->id,
                                (array) $value,
                                null,
                                $competitorId
                            );
                        }

                        continue;
                    }

                    if (
                        in_array(
                            (int) $form->formtype_id,
                            [6, 7],
                            true
                        )
                    ) {
                        $questionPayload =
                            $this->rankingPayloadForStorage(
                                (array) $questionPayload
                            );
                    }

                    $this->saveAnswer(
                        $form,
                        $question->id,
                        (array) $questionPayload,
                        null,
                        null
                    );
                }
            }
        );

        return $navigate ? $this->goToNextForm($form) : null;
    }

    private function rankingPayloadForStorage(array $payload): array
    {
        return collect(
            (array) Arr::get(
                $payload,
                'value',
                []
            )
        )
            ->mapWithKeys(function ($ranking, $rank): array {
                $ranking = (array) $ranking;

                return [
                    (string) $rank => [
                        'value' => Arr::get(
                            $ranking,
                            'option_id',
                            Arr::get($ranking, 'value')
                        ),
                        'child' => Arr::get($ranking, 'child'),
                    ],
                ];
            })
            ->all();
    }


    // FEEDBACK FIELDS
    private function feedbackFieldsForForm(
        Form $form
    ): array {
        return match (
            (int) $form->formtype_id
        ) {
            8 => [
                'strength' =>
                    'Keunggulan',

                'complaint' =>
                    'Keluhan',

                'suggestion' =>
                    'Saran',
            ],

            9 => [
                'complaint' =>
                    'Keluhan',

                'suggestion' =>
                    'Saran',
            ],

            10 => [
                'suggestion' =>
                    'Saran',
            ],

            default => [],
        };
    }


    // VALIDATE FEEDBACK
    private function validateFeedbackAnswer(
        Form $form,
        Question $question,
        int $subunitId,
        array $payload,
        array &$errors
    ): void {
        $requiredFields =
            $this->feedbackFieldsForForm(
                $form
            );

        foreach (
            $requiredFields
            as $field => $label
        ) {
            $value =
                Arr::get(
                    $payload,
                    $field
                );

            $errorKey =
                "answers.{$question->id}.{$subunitId}.{$field}";

            if (!filled($value)) {
                $errors[
                    $errorKey
                ] =
                    "{$label} untuk pertanyaan {$question->name} wajib diisi.";

                continue;
            }

            if (
                (int) $form->formtype_id === 9
                && in_array($field, ['complaint', 'suggestion'], true)
            ) {
                $blockedPhrase = app(BlockedFeedbackPhraseService::class)
                    ->findMatch($value);

                if ($blockedPhrase !== null) {
                    $errors[$errorKey] =
                        'Jawaban mengandung kata atau kalimat yang tidak diperbolehkan: "'
                        .$blockedPhrase.'".';

                    continue;
                }
            }

            if (
                $this->shouldValidateMeaningfulAnswers()
                &&
                $this->isMeaninglessAnswer(
                    $value
                )
            ) {
                $errors[
                    $errorKey
                ] =
                    'Berikan pendapat agar masukan Anda dapat dianalisa.';
            }
        }
    }


    // DUPLICATE FEEDBACK
    // Contoh:
    // Question D1
    // Sub Unit A:
    // Keluhan = "Sudah baik"
    // Sub Unit B:
    // Keluhan = "Sudah baik"
    // Maka keduanya dianggap duplicate.
    private function validateDuplicateFeedbackAnswers(
        Form $form,
        Question $question,
        Collection $targetIds,
        array $questionPayload,
        array &$errors
    ): void {
        if (
            !$this
                ->shouldValidateMeaningfulAnswers()
        ) {
            return;
        }

        $feedbackFields =
            $this->feedbackFieldsForForm(
                $form
            );

        foreach (
            $feedbackFields
            as $field => $label
        ) {
            $groupedValues = [];

            foreach (
                $targetIds
                as $subunitId
            ) {
                $value =
                    Arr::get(
                        $questionPayload,
                        "{$subunitId}.{$field}"
                    );

                if (!filled($value)) {
                    continue;
                }

                if (
                    $this->isMeaninglessAnswer(
                        $value
                    )
                ) {
                    continue;
                }

                $normalized =
                    $this->normalizeAnswer(
                        $value
                    );

                if ($normalized === '') {
                    continue;
                }

                if (
                    !array_key_exists(
                        $normalized,
                        $groupedValues
                    )
                ) {
                    $groupedValues[
                        $normalized
                    ] = [];
                }

                $groupedValues[
                    $normalized
                ][] =
                    (int) $subunitId;
            }

            foreach (
                $groupedValues
                as $subunitIds
            ) {
                if (
                    count($subunitIds)
                    <= 1
                ) {
                    continue;
                }

                foreach (
                    $subunitIds
                    as $subunitId
                ) {
                    $errorKey =
                        "answers.{$question->id}.{$subunitId}.{$field}";

                    $errors[
                        $errorKey
                    ] =
                        'Berikan pendapat yang berbeda untuk setiap Sub Unit agar masukan Anda dapat dianalisa.';
                }
            }
        }
    }


    public function validateAnswers(
        Form $form,
        Collection $questions,
        Collection $activeRows,
        Collection $competitorIds,
        array $answers
    ): array {
        $errors = [];

        foreach (
            $questions
            as $question
        ) {
            if (
                $this->isTitleQuestion(
                    $form,
                    $question
                )
            ) {
                continue;
            }

            $questionPayload =
                Arr::get(
                    $answers,
                    (string) $question->id,
                    []
                );

            // CUSTOMER
            if (
                in_array(
                    (int) $form->formtype_id,
                    self::CUSTOMER_TYPES,
                    true
                )
            ) {
                $targetIds =
                    $activeRows
                        ->where(
                            'question_id',
                            $question->id
                        )
                        ->pluck(
                            'subunit_id'
                        )
                        ->map(
                            fn ($id) =>
                                (int) $id
                        )
                        ->unique();

                foreach (
                    $targetIds
                    as $subunitId
                ) {
                    $payload =
                        Arr::get(
                            $questionPayload,
                            (string) $subunitId,
                            []
                        );

                    $this
                        ->validateCustomerAnswer(
                            $form,
                            $question,
                            $subunitId,
                            (array) $payload,
                            $errors
                        );
                }

                continue;
            }


            // FEEDBACK
            if (
                in_array(
                    (int) $form->formtype_id,
                    self::FEEDBACK_TYPES,
                    true
                )
            ) {
                $targetIds =
                    $activeRows
                        ->where(
                            'question_id',
                            $question->id
                        )
                        ->pluck(
                            'subunit_id'
                        )
                        ->map(
                            fn ($id) =>
                                (int) $id
                        )
                        ->unique();

                foreach (
                    $targetIds
                    as $subunitId
                ) {
                    $payload =
                        Arr::get(
                            $questionPayload,
                            (string) $subunitId,
                            []
                        );

                    $this
                        ->validateFeedbackAnswer(
                            $form,
                            $question,
                            $subunitId,
                            (array) $payload,
                            $errors
                        );
                }

                // Cek duplicate setelah seluruh
                // Sub Unit divalidasi.
                $this
                    ->validateDuplicateFeedbackAnswers(
                        $form,
                        $question,
                        $targetIds,
                        (array) $questionPayload,
                        $errors
                    );

                continue;
            }


            // RANKING
            if (
                in_array(
                    (int) $form->formtype_id,
                    [6, 7],
                    true
                )
            ) {
                $this
                    ->validateRankingAnswer(
                        $form,
                        $question,
                        (array) $questionPayload,
                        $errors
                    );

                continue;
            }


            // PER SUB UNIT
            if (
                in_array(
                    (int) $form->formtype_id,
                    self::PER_SUBUNIT_TYPES,
                    true
                )
            ) {
                $targetIds =
                    $activeRows
                        ->where(
                            'question_id',
                            $question->id
                        )
                        ->pluck(
                            'subunit_id'
                        )
                        ->map(
                            fn ($id) =>
                                (int) $id
                        )
                        ->unique();

                foreach (
                    $targetIds
                    as $subunitId
                ) {
                    $payload =
                        Arr::get(
                            $questionPayload,
                            (string) $subunitId,
                            []
                        );

                    if (
                        !filled(
                            Arr::get(
                                $payload,
                                'value'
                            )
                        )
                    ) {
                        $errors[
                            "answers.{$question->id}.{$subunitId}.value"
                        ] =
                            "Pertanyaan {$question->name} wajib diisi untuk setiap Sub Unit.";
                    }
                }

                continue;
            }


            // COMPETITOR
            if (
                in_array(
                    (int) $form->formtype_id,
                    self::COMPETITOR_TYPES,
                    true
                )
            ) {
                if ((int) $question->questiontype_id === 3) {
                    $value = trim((string) Arr::get($questionPayload, 'value', ''));

                    if ($value === '') {
                        $errors["answers.{$question->id}.value"] =
                            "Pertanyaan {$question->name} wajib diisi.";
                    } elseif (mb_strlen($value) > 5000) {
                        $errors["answers.{$question->id}.value"] =
                            "Jawaban {$question->name} maksimal 5000 karakter.";
                    }

                    continue;
                }

                foreach (
                    $competitorIds
                    as $competitorId
                ) {
                    $payload =
                        Arr::get(
                            $questionPayload,
                            (string) $competitorId,
                            []
                        );

                    if (
                        !filled(
                            Arr::get(
                                $payload,
                                'value'
                            )
                        )
                    ) {
                        $errors[
                            "answers.{$question->id}.{$competitorId}.value"
                        ] =
                            "Pertanyaan {$question->name} wajib diisi untuk setiap kompetitor.";
                    }
                }

                continue;
            }

            $this
                ->validateGlobalAnswer(
                    $question,
                    (array) $questionPayload,
                    $errors
                );
        }

        return $errors;
    }


    private function validateRankingAnswer(
        Form $form,
        Question $question,
        array $payload,
        array &$errors
    ): void {
        $maximumRank =
            (int) $form->formtype_id
                === 6
                ? 3
                : 5;

        $rankings =
            Arr::get(
                $payload,
                'value',
                []
            );

        $rankings =
            is_array(
                $rankings
            )
                ? $rankings
                : [];

        $selectedOptionIds = [];

        for (
            $rank = 1;
            $rank <= $maximumRank;
            $rank++
        ) {
            $ranking =
                (array) Arr::get(
                    $rankings,
                    (string) $rank,
                    []
                );

            $optionId =
                Arr::get(
                    $ranking,
                    'option_id'
                );

            $errorKey =
                "answers.{$question->id}.value.{$rank}.option_id";

            if (!filled($optionId)) {
                $errors[
                    $errorKey
                ] =
                    "Ranking {$rank} untuk pertanyaan {$question->name} wajib dipilih.";

                continue;
            }

            $option =
                $question
                    ->options
                    ->firstWhere(
                        'id',
                        (int) $optionId
                    );

            if (!$option) {
                $errors[
                    $errorKey
                ] =
                    "Pilihan Ranking {$rank} untuk pertanyaan {$question->name} tidak valid.";

                continue;
            }

            if (
                in_array(
                    (int) $option->id,
                    $selectedOptionIds,
                    true
                )
            ) {
                $errors[
                    $errorKey
                ] =
                    "Pilihan pada setiap urutan Ranking untuk pertanyaan {$question->name} tidak boleh sama.";

                continue;
            }

            $selectedOptionIds[] =
                (int) $option->id;

            if (
                (int) $option->has_child
                === 1
            ) {
                $childValue =
                    Arr::get(
                        $ranking,
                        'child'
                    );

                $childErrorKey =
                    "answers.{$question->id}.value.{$rank}.child";

                if (!filled($childValue)) {
                    $errors[
                        $childErrorKey
                    ] =
                        "Jawaban tambahan untuk {$option->answer_text} wajib diisi.";

                    continue;
                }

                if (
                    $this->shouldValidateMeaningfulAnswers()
                    &&
                    $this->isMeaninglessAnswer(
                        $childValue
                    )
                ) {
                    $errors[
                        $childErrorKey
                    ] =
                        'Berikan pendapat agar masukan Anda dapat dianalisa.';
                }
            }
        }
    }


    private function validateCustomerAnswer(
        Form $form,
        Question $question,
        int $subunitId,
        array $payload,
        array &$errors
    ): void {
        $questionTypeId =
            (int) $question
                ->questiontype_id;

        if ($question->comparison_enabled) {
            $comparison = Arr::get($payload, 'comparison');
            $validComparisons = collect($question->comparison_options ?? [])
                ->map(fn ($option) => (string) $option)
                ->all();

            if (!filled($comparison) || !in_array((string) $comparison, $validComparisons, true)) {
                $errors["answers.{$question->id}.{$subunitId}.comparison"] =
                    "Jawaban pembanding tahun {$question->name} wajib dipilih.";
            }
        }

        if (
            in_array(
                $questionTypeId,
                [2, 3, 4],
                true
            )
        ) {
            $importance =
                Arr::get(
                    $payload,
                    'importance'
                );

            $performance =
                Arr::get(
                    $payload,
                    'performance'
                );

            $maximumScale = match ((int) $form->formtype_id) {
                2, 15 => 5,
                17, 19 => 10,
                default => 7,
            };

            $allowedValues = range(1, $maximumScale);

            if (!in_array((int) $form->formtype_id, [15, 16, 19], true)) {
                $allowedValues[] = 0;
            }

            if (
                !filled($importance)
                ||
                !in_array(
                    (int) $importance,
                    $allowedValues,
                    true
                )
            ) {
                $errors[
                    "answers.{$question->id}.{$subunitId}.importance"
                ] =
                    "Nilai {$question->importance_label} {$question->name} wajib dipilih.";
            }

            if (
                !filled($performance)
                ||
                !in_array(
                    (int) $performance,
                    $allowedValues,
                    true
                )
            ) {
                $errors[
                    "answers.{$question->id}.{$subunitId}.performance"
                ] =
                    "Nilai {$question->performance_label} {$question->name} wajib dipilih.";
            }

            $reasonMaximum = match ((int) $form->formtype_id) {
                2, 15 => 3,
                17, 19 => 5,
                default => 4,
            };

            $needsReason =
                filled($performance)
                &&
                (int) $performance !== 0
                &&
                (int) $performance
                    <=
                    $reasonMaximum;

            if (
                $questionTypeId === 3
                &&
                $needsReason
                &&
                !filled(
                    Arr::get(
                        $payload,
                        'reason'
                    )
                )
            ) {
                $errors[
                    "answers.{$question->id}.{$subunitId}.reason"
                ] =
                    "Alasan penilaian {$question->performance_label} {$question->name} wajib diisi.";
            }

            if (
                $questionTypeId === 4
                &&
                $needsReason
            ) {
                $selectedReasonIds =
                    collect(
                        Arr::get(
                            $payload,
                            'reasons',
                            []
                        )
                    )
                        ->map(
                            fn ($id) =>
                                (int) $id
                        )
                        ->unique()
                        ->values();

                if (
                    $selectedReasonIds
                        ->isEmpty()
                ) {
                    $errors[
                        "answers.{$question->id}.{$subunitId}.reasons"
                    ] =
                        "Pilih minimal satu alasan penilaian {$question->performance_label} {$question->name}.";
                } else {
                    $validOptions =
                        $question
                            ->options
                            ->whereIn(
                                'id',
                                $selectedReasonIds
                            );

                    if (
                        $validOptions
                            ->count()
                        !==
                        $selectedReasonIds
                            ->count()
                    ) {
                        $errors[
                            "answers.{$question->id}.{$subunitId}.reasons"
                        ] =
                            'Pilihan alasan tidak valid.';
                    }

                    foreach (
                        $validOptions
                        as $option
                    ) {
                        if (
                            (int) $option
                                ->has_child
                            !== 1
                        ) {
                            continue;
                        }

                        $childValue =
                            Arr::get(
                                $payload,
                                "children.{$option->id}"
                            );

                        $childErrorKey =
                            "answers.{$question->id}.{$subunitId}.children.{$option->id}";

                        if (
                            !filled(
                                $childValue
                            )
                        ) {
                            $errors[
                                $childErrorKey
                            ] =
                                "Jawaban tambahan untuk alasan {$option->answer_text} wajib diisi.";

                            continue;
                        }

                        if (
                            $this
                                ->shouldValidateMeaningfulAnswers()
                            &&
                            $this
                                ->isMeaninglessAnswer(
                                    $childValue
                                )
                        ) {
                            $errors[
                                $childErrorKey
                            ] =
                                'Berikan pendapat agar masukan Anda dapat dianalisa.';
                        }
                    }
                }
            }

            return;
        }

        if (
            in_array(
                $questionTypeId,
                [5, 6],
                true
            )
            &&
            !filled(
                Arr::get(
                    $payload,
                    'value'
                )
            )
        ) {
            $errors[
                "answers.{$question->id}.{$subunitId}.value"
            ] =
                "Pertanyaan {$question->name} wajib diisi.";
        }

        if (
            $questionTypeId === 5
            && in_array((int) $form->formtype_id, [15, 16, 19], true)
            && !in_array(
                (int) Arr::get($payload, 'value'),
                range(1, match ((int) $form->formtype_id) {
                    15 => 5,
                    16 => 7,
                    19 => 10,
                }),
                true
            )
        ) {
            $errors[
                "answers.{$question->id}.{$subunitId}.value"
            ] = "Nilai {$question->name} wajib dipilih.";
        }
    }


    private function validateGlobalAnswer(
        Question $question,
        array $payload,
        array &$errors
    ): void {
        $questionTypeId =
            (int) $question
                ->questiontype_id;

        $value =
            Arr::get(
                $payload,
                'value'
            );

        if (!filled($value)) {
            $errors[
                "answers.{$question->id}.value"
            ] =
                "Pertanyaan {$question->name} wajib diisi.";

            return;
        }

        if ($questionTypeId === 11) {
            $minimum = (int) ($question->scale_min ?? 1);
            $maximum = (int) ($question->scale_max ?? 10);
            $isAdditionalZero = (bool) $question->scale_include_zero && (int) $value === 0;

            if (
                filter_var($value, FILTER_VALIDATE_INT) === false
                || (! $isAdditionalZero && ((int) $value < $minimum || (int) $value > $maximum))
            ) {
                $errors[
                    "answers.{$question->id}.value"
                ] = 'Pilih nilai skala '.$minimum.' sampai '.$maximum
                    .($question->scale_include_zero ? ' atau 0' : '')
                    ." untuk {$question->name}.";
            }

            $triggerValues = collect($question->scale_child_values ?? [])
                ->map(fn ($triggerValue) => (int) $triggerValue);
            if ($triggerValues->contains((int) $value)) {
                $childValue = Arr::get($payload, 'child.scale');
                $childErrorKey = "answers.{$question->id}.child.scale";

                if (! filled($childValue)) {
                    $errors[$childErrorKey] = "Jawaban tambahan untuk {$question->name} wajib diisi.";
                } elseif (mb_strlen((string) $childValue) > 5000) {
                    $errors[$childErrorKey] = 'Jawaban tambahan maksimal 5000 karakter.';
                } elseif ($this->shouldValidateMeaningfulAnswers() && $this->isMeaninglessAnswer($childValue)) {
                    $errors[$childErrorKey] = 'Berikan pendapat agar masukan Anda dapat dianalisa.';
                }
            }

            return;
        }

        if (
            $questionTypeId === 2
            && in_array((int) $question->form?->formtype_id, [4, 5, 18], true)
        ) {
            $maximum = (int) $question->form->formtype_id === 4 ? 5
                : ((int) $question->form->formtype_id === 5 ? 7 : 10);

            if (
                filter_var($value, FILTER_VALIDATE_INT) === false
                || (int) $value < 1
                || (int) $value > $maximum
            ) {
                $errors["answers.{$question->id}.value"] =
                    "Pilih nilai 1 sampai {$maximum} untuk {$question->name}.";
            }

            return;
        }

        if (
            in_array(
                $questionTypeId,
                [3, 4, 5],
                true
            )
        ) {
            $selectedOptionIds =
                is_array(
                    $value
                )
                    ? $value
                    : [$value];

            $selectedOptionIds =
                collect(
                    $selectedOptionIds
                )
                    ->map(
                        fn ($id) =>
                            (int) $id
                    )
                    ->unique()
                    ->values();

            $validOptions =
                $question
                    ->options
                    ->whereIn(
                        'id',
                        $selectedOptionIds
                    );

            if (
                $validOptions
                    ->count()
                !==
                $selectedOptionIds
                    ->count()
            ) {
                $errors[
                    "answers.{$question->id}.value"
                ] =
                    "Pilihan jawaban {$question->name} tidak valid.";

                return;
            }

            foreach (
                $validOptions
                as $option
            ) {
                if (
                    (int) $option
                        ->has_child
                    !== 1
                ) {
                    continue;
                }

                $childValue =
                    Arr::get(
                        $payload,
                        "child.{$option->id}"
                    );

                $childErrorKey =
                    "answers.{$question->id}.child.{$option->id}";

                if (
                    !filled(
                        $childValue
                    )
                ) {
                    $errors[
                        $childErrorKey
                    ] =
                        "Jawaban tambahan untuk {$option->answer_text} wajib diisi.";

                    continue;
                }

                if (
                    $this
                        ->shouldValidateMeaningfulAnswers()
                    &&
                    $this
                        ->isMeaninglessAnswer(
                            $childValue
                        )
                ) {
                    $errors[
                        $childErrorKey
                    ] =
                        'Berikan pendapat agar masukan Anda dapat dianalisa.';
                }
            }
        }
    }


    private function shouldValidateMeaningfulAnswers(): bool
    {
        return in_array(
            (int) Auth::user()
                ?->role_id,
            self::MEANINGFUL_ANSWER_ROLE_IDS,
            true
        );
    }


    // NORMALIZE
    private function normalizeAnswer(
        mixed $value
    ): string {
        if (!is_scalar($value)) {
            return '';
        }

        $normalized =
            mb_strtolower(
                trim(
                    (string) $value
                ),
                'UTF-8'
            );

        $normalized =
            preg_replace(
                '/[^\p{L}\p{N}]+/u',
                ' ',
                $normalized
            );

        $normalized =
            preg_replace(
                '/\s+/u',
                ' ',
                (string) $normalized
            );

        return trim(
            (string) $normalized
        );
    }


    private function isMeaninglessAnswer(
        mixed $value
    ): bool {
        if (!is_scalar($value)) {
            return false;
        }

        $value =
            trim(
                (string) $value
            );

        if ($value === '') {
            return true;
        }

        if (
            preg_match(
                '/^[\p{P}\p{S}\s]+$/u',
                $value
            ) === 1
        ) {
            return true;
        }

        $normalized =
            $this->normalizeAnswer(
                $value
            );

        if ($normalized === '') {
            return true;
        }

        return in_array(
            $normalized,
            self::MEANINGLESS_ANSWERS,
            true
        );
    }


    private function isTitleQuestion(
        Form $form,
        Question $question
    ): bool {
        return $question
            ->questiontype
            ?->isTitleOnly()
            ||
            (
                (int) $form
                    ->formtype_id
                !== 1
                &&
                (int) $question
                    ->questiontype_id
                === 1
            );
    }


    private function saveAnswer(
        Form $form,
        int $questionId,
        array $value,
        ?int $subunitId,
        ?int $competitorId
    ): void {
        $attributes = [
            'user_id' =>
                Auth::id(),

            'form_id' =>
                $form->id,

            'question_id' =>
                $questionId,

            'subunit_id' =>
                $subunitId,

            'competitor_id' =>
                $competitorId,

            'respondent_competitor_id' =>
                null,
        ];

        $answer =
            Answer::query()
                ->updateOrCreate(
                    $attributes,
                    [
                        'answer' =>
                            $value,
                    ]
                );

        Answer::query()
            ->where(
                $attributes
            )
            ->whereKeyNot(
                $answer->getKey()
            )
            ->delete();
    }


    private function saveRespondentCompetitorAnswers(
        Request $request,
        Form $form,
        UserProfile $profile,
        Collection $questions,
        array $answers,
        bool $navigate = true
    ): ?RedirectResponse {
        $rows =
            collect(
                (array) $request
                    ->input(
                        'respondent_competitors',
                        []
                    )
            );

        $errors = [];

        if (
            $rows->isEmpty()
            ||
            $rows->count() > 10
        ) {
            $errors[
                'respondent_competitors'
            ] =
                'Jumlah kompetitor harus antara 1 sampai 10.';
        }

        $names = [];

        foreach (
            $rows
            as $index => $row
        ) {
            $name =
                trim(
                    (string) Arr::get(
                        (array) $row,
                        'name'
                    )
                );

            if ($name === '') {
                $errors[
                    "respondent_competitors.{$index}.name"
                ] =
                    'Nama kompetitor wajib diisi.';
            } elseif (
                in_array(
                    mb_strtolower(
                        $name
                    ),
                    $names,
                    true
                )
            ) {
                $errors[
                    "respondent_competitors.{$index}.name"
                ] =
                    'Nama kompetitor tidak boleh sama.';
            }

            $names[] =
                mb_strtolower(
                    $name
                );

            foreach (
                $questions
                as $question
            ) {
                if (
                    $this
                        ->isTitleQuestion(
                            $form,
                            $question
                        )
                ) {
                    continue;
                }

                $value =
                    Arr::get(
                        $answers,
                        "{$question->id}.{$index}.value"
                    );

                if (
                    !in_array(
                        (string) $value,
                        [
                            '0',
                            '1',
                            '2',
                            '3',
                            '4',
                            '5',
                            '6',
                            '7',
                        ],
                        true
                    )
                ) {
                    $errors[
                        "answers.{$question->id}.{$index}.value"
                    ] =
                        "Penilaian {$question->name} untuk {$name} wajib dipilih.";
                }
            }
        }

        if (
            $errors !== []
        ) {
            throw ValidationException
                ::withMessages(
                    $errors
                );
        }

        DB::transaction(
            function () use (
                $rows,
                $form,
                $profile,
                $questions,
                $answers
            ): void {
                $existing =
                    RespondentCompetitor
                        ::query()
                        ->where(
                            'user_id',
                            Auth::id()
                        )
                        ->where(
                            'form_id',
                            $form->id
                        )
                        ->get()
                        ->keyBy('id');

                $submittedIds =
                    $rows
                        ->pluck('id')
                        ->map(
                            fn ($id) =>
                                (int) $id
                        )
                        ->filter(
                            fn (int $id) =>
                                $existing
                                    ->has($id)
                        )
                        ->values();

                RespondentCompetitor
                    ::query()
                    ->where(
                        'user_id',
                        Auth::id()
                    )
                    ->where(
                        'form_id',
                        $form->id
                    )
                    ->whereNotIn(
                        'id',
                        $submittedIds
                    )
                    ->delete();

                $existing =
                    $existing
                        ->only(
                            $submittedIds
                                ->all()
                        );

                $kept = [];

                foreach (
                    $rows->values()
                    as $position => $row
                ) {
                    $row =
                        (array) $row;

                    $requestedId =
                        (int) (
                            $row['id']
                            ?? 0
                        );

                    $competitor =
                        $requestedId
                        &&
                        $existing
                            ->has(
                                $requestedId
                            )
                            ? $existing
                                ->get(
                                    $requestedId
                                )
                            : new RespondentCompetitor();

                    $competitor
                        ->fill([
                            'user_id' =>
                                Auth::id(),

                            'activity_id' =>
                                $profile
                                    ->activity_id,

                            'form_id' =>
                                $form->id,

                            'position' =>
                                $position + 1,

                            'name' =>
                                trim(
                                    (string) $row['name']
                                ),
                        ])
                        ->save();

                    $kept[] =
                        $competitor->id;

                    foreach (
                        $questions
                        as $question
                    ) {
                        if (
                            $this
                                ->isTitleQuestion(
                                    $form,
                                    $question
                                )
                        ) {
                            continue;
                        }

                        $value =
                            Arr::get(
                                $answers,
                                "{$question->id}.{$rows->keys()->get($position)}.value"
                            );

                        Answer::query()
                            ->updateOrCreate(
                                [
                                    'user_id' =>
                                        Auth::id(),

                                    'form_id' =>
                                        $form->id,

                                    'question_id' =>
                                        $question->id,

                                    'subunit_id' =>
                                        null,

                                    'competitor_id' =>
                                        null,

                                    'respondent_competitor_id' =>
                                        $competitor->id,
                                ],
                                [
                                    'answer' => [
                                        'value' =>
                                            $value,
                                    ],
                                ]
                            );
                    }
                }

                RespondentCompetitor
                    ::query()
                    ->where(
                        'user_id',
                        Auth::id()
                    )
                    ->where(
                        'form_id',
                        $form->id
                    )
                    ->whereNotIn(
                        'id',
                        $kept
                    )
                    ->delete();
            }
        );

        return $navigate ? $this->goToNextForm($form) : null;
    }


    private function goToNextForm(
        Form $form
    ): RedirectResponse {
        if (Schema::hasTable('survey_drafts')) {
            $mergedFormIds = app(\App\Services\FormMergeService::class)
                ->members($form)
                ->pluck('id');
            SurveyDraft::query()
                ->where('user_id', Auth::id())
                ->whereIn('form_id', $mergedFormIds)
                ->delete();
        }

        $nextForm =
            app(
                \App\Services\SurveyBranchingService::class
            )
                ->nextVisibleForm(
                    $form,
                    (int) Auth::id()
                );

        if ($nextForm?->merge_parent_id) {
            $nextForm = app(\App\Services\FormMergeService::class)->root($nextForm);
        }

        SurveySession::query()
            ->where(
                'user_id',
                Auth::id()
            )
            ->update([
                'current_form_id' =>
                    $nextForm?->id,
            ]);

        return $nextForm
            ? redirect()
                ->route(
                    'survey.show',
                    [
                        'form' =>
                            $nextForm->id,
                    ]
                )
            : redirect()
                ->route(
                    'survey.finish.page'
                );
    }
}

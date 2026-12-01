<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Group;
use App\Models\Unit;
use App\Models\UserProfile;
use App\Services\AnswerReviewFormatter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class MonitoringDashboardController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'username'       => ['nullable', 'string', 'max:255'],
            'activity_id'    => ['nullable', 'integer', 'exists:activities,id'],
            'group_id'       => ['nullable', 'integer', 'exists:groups,id'],
            'unit_id'        => ['nullable', 'integer', 'exists:units,id'],
            'status'         => ['nullable', 'in:completed,in_progress,not_started'],
            'sort_by'        => ['nullable', 'in:username'],
            'sort_direction' => ['nullable', 'in:asc,desc'],
            'per_page'       => ['nullable', 'in:10,20,50,100,all'],
            'data_order'     => ['nullable', 'in:newest,oldest'],
            'submit_until'   => ['nullable', 'date_format:Y-m-d'],
        ]);

        // Query Dasar Responden

        $baseQuery = $this->respondentQuery($filters);

        // Ringkasan Status Responden

        $totalRespondents = (clone $baseQuery)->count();

        $completedCount = (clone $baseQuery)
            ->whereHas('user.surveySession', function (Builder $query) {
                $query->where('status', 'completed');
            })
            ->count();

        $inProgressCount = (clone $baseQuery)
            ->whereDoesntHave('user.surveySession', function (Builder $query) {
                $query->where('status', 'completed');
            })
            ->where(function (Builder $query) {
                $query
                    ->whereHas('user.surveySession', function (Builder $sessionQuery) {
                        $sessionQuery->where(function (Builder $statusQuery) {
                            $statusQuery
                                ->where('status', 'in_progress')
                                ->orWhereNotNull('started_at');
                        });
                    })
                    ->orWhereHas('user.answers');
            })
            ->count();

        $notStartedCount = max(
            0,
            $totalRespondents - $completedCount - $inProgressCount
        );

        // Query Tabel Responden

        $respondentsQuery = (clone $baseQuery)
            ->with([
                'activity:id,name',
                'group:id,name,activity_id',
                'unit:id,name,group_id',

                'user' => function ($query) {
                    $query
                        ->select([
                            'users.id',
                            'users.username',
                            'users.role_id',
                        ])
                        ->with([
                            'role:id,name',

                            'surveySession' => function ($sessionQuery) {
                                $sessionQuery->select([
                                    'survey_sessions.id',
                                    'survey_sessions.user_id',
                                    'survey_sessions.activity_id',
                                    'survey_sessions.group_id',
                                    'survey_sessions.unit_id',
                                    'survey_sessions.current_form_id',
                                    'survey_sessions.status',
                                    'survey_sessions.started_at',
                                    'survey_sessions.finished_at',
                                    'survey_sessions.reopened_at',
                                    'survey_sessions.updated_at',
                                ]);
                            },

                            'answers' => function ($answerQuery) {
                                $answerQuery->select([
                                    'answers.id',
                                    'answers.user_id',
                                    'answers.form_id',
                                    'answers.question_id',
                                ]);
                            },
                        ])
                        ->withCount('answers');
                },
            ]);

        // Filter Status Tabel

        $this->applyStatusFilter(
            $respondentsQuery,
            $filters['status'] ?? null
        );

        // Sorting Username
        // Panah atas  : desc = Z ke A
        // Panah bawah : asc  = A ke Z
        // Menggunakan subquery agar tidak mengubah struktur query
        // UserProfile maupun relasi yang sudah digunakan dashboard.

        $sortDirection = $filters['sort_direction'] ?? 'asc';

        if (! empty($filters['data_order'])) {
            $respondentsQuery->orderBy(
                \App\Models\SurveySession::query()->select('finished_at')
                    ->whereColumn('survey_sessions.user_id', 'user_profiles.user_id')
                    ->orderByDesc('id')->limit(1),
                $filters['data_order'] === 'newest' ? 'desc' : 'asc'
            );
        } else {
            $respondentsQuery->orderBy(
                \App\Models\User::query()
                    ->select('users.username')
                    ->whereColumn(
                        'users.id',
                        'user_profiles.user_id'
                    )
                    ->limit(1),
                $sortDirection
            );
        }
        $respondentsQuery->orderBy('user_profiles.id', 'asc');

        // Pagination

        $perPageOption = $filters['per_page'] ?? '20';
        $perPage = $perPageOption === 'all'
            ? max(1, (clone $respondentsQuery)->count())
            : (int) $perPageOption;

        $respondents = $respondentsQuery
            ->paginate($perPage)
            ->withQueryString();

        // Tentukan Status Setiap Responden

        $respondents->getCollection()->transform(function (UserProfile $profile) {
            $session = $profile->user?->surveySession;

            $answersCount = (int) (
                $profile->user?->answers_count ?? 0
            );

            $status = $this->resolveStatus(
                $session?->status,
                $session?->started_at,
                $answersCount
            );

            $profile->monitoring_status = $status;

            $profile->monitoring_status_label = match ($status) {
                'completed'   => 'Sudah Mengisi',
                'in_progress' => 'Sedang Mengisi',
                default       => 'Belum Mengisi',
            };

            return $profile;
        });

        // Master Data Filter

        $activities = Activity::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $groups = Group::query()
            ->select('id', 'activity_id', 'name')
            ->orderBy('name')
            ->get();

        $units = Unit::query()
            ->select('id', 'group_id', 'name')
            ->orderBy('name')
            ->get();

        // Return View

        return view('admin.dashboard.modern', compact(
            'respondents',
            'activities',
            'groups',
            'units',
            'totalRespondents',
            'completedCount',
            'inProgressCount',
            'notStartedCount',
            'filters'
        ));
    }

    public function respondentDetail(
        Request $request,
        int $userId,
        AnswerReviewFormatter $formatter
    )
    {
        $profile = UserProfile::query()
            ->where('user_id', $userId)
            ->whereHas('user.role', function (Builder $query) {
                $query->whereRaw('LOWER(name) = ?', ['user']);
            })
            ->with([
                'activity:id,name',
                'group:id,name',
                'unit:id,name',
                'user' => function ($query) {
                    $query
                        ->select('id', 'username', 'role_id')
                        ->with([
                            'role:id,name',
                            'surveySession',
                            'answers' => function ($answerQuery) {
                                $answerQuery
                                    ->with([
                                        'form:id,name',
                                        'question:id,no_header,no,name,questiontype_id',
                                        'question.options:id,question_id,no,answer_text,answer_text2,has_child',
                                        'competitor:id,name',
                'respondentCompetitor:id,name',
                                        'subunit:id,name',
                                    ])
                                    ->orderBy('form_id')
                                    ->orderBy('question_id')
                                    ->orderBy('id');
                            },
                        ]);
                },
            ])
            ->firstOrFail();

        $session = $profile->user?->surveySession;
        $answers = $profile->user?->answers ?? collect();
        $status = $this->resolveStatus(
            $session?->status,
            $session?->started_at,
            $answers->count()
        );

        $answers->each(function ($answer) use ($formatter): void {
            $answer->setAttribute(
                'review_details',
                $formatter->format($answer)
            );
        });

        $survey = [
            'status' => $status,
            'status_label' => match ($status) {
                'completed' => 'Sudah Mengisi',
                'in_progress' => 'Sedang Mengisi',
                default => 'Belum Mengisi',
            },
            'started_at' => $session?->started_at?->format('d-m-Y H:i'),
            'finished_at' => $session?->finished_at?->format('d-m-Y H:i'),
            'reopened_at' => $session?->reopened_at?->format('d-m-Y H:i'),
            'answers_count' => $answers->count(),
        ];

        $dashboardRouteName = strtolower((string) $request->user()?->role?->name) === 'pm'
            ? 'pm.dashboard'
            : 'admin.dashboard';
        $dashboardReturnUrl = route($dashboardRouteName);
        $requestedReturnUrl = (string) $request->query('return_to', '');

        if ($requestedReturnUrl !== '') {
            $returnParts = parse_url($requestedReturnUrl);
            $expectedPath = parse_url(route($dashboardRouteName), PHP_URL_PATH);

            if (is_array($returnParts)
                && ! isset($returnParts['host'])
                && ! isset($returnParts['scheme'])
                && ($returnParts['path'] ?? null) === $expectedPath
                && ! str_starts_with($requestedReturnUrl, '//')) {
                $dashboardReturnUrl = $requestedReturnUrl;
            }
        }

        return view('admin.dashboard.respondent-detail', [
            'user' => $profile->user,
            'profile' => $profile,
            'answers' => $answers,
            'survey' => $survey,
            'dashboardReturnUrl' => $dashboardReturnUrl,
        ]);
    }

    private function respondentQuery(array $filters): Builder
    {
        return UserProfile::query()
            ->whereHas('user.role', function (Builder $query) {
                $query->whereRaw('LOWER(name) = ?', ['user']);
            })
            ->when($filters['username'] ?? null, function (Builder $query, string $keyword) {
                $query->where(function (Builder $searchQuery) use ($keyword) {
                    $searchQuery
                        ->where('fullname', 'like', "%{$keyword}%")
                        ->orWhere('email', 'like', "%{$keyword}%")
                        ->orWhereHas('user', function (Builder $userQuery) use ($keyword) {
                            $userQuery->where('username', 'like', "%{$keyword}%");
                        });
                });
            })
            ->when($filters['activity_id'] ?? null, fn (Builder $query, $id) => $query->where('activity_id', $id))
            ->when($filters['group_id'] ?? null, fn (Builder $query, $id) => $query->where('group_id', $id))
            ->when($filters['unit_id'] ?? null, fn (Builder $query, $id) => $query->where('unit_id', $id))
            ->when(($filters['submit_until'] ?? null) || ($filters['data_order'] ?? null), function (Builder $query) use ($filters) {
                $query->whereHas('user.surveySession', function (Builder $session) use ($filters) {
                    $session->where('status', 'completed')->whereNotNull('finished_at');
                    if (! empty($filters['submit_until'])) {
                        $nextDay = \Carbon\Carbon::createFromFormat('!Y-m-d', $filters['submit_until'])->addDay()->format('Y-m-d');
                        $session->where('finished_at', '>=', $filters['submit_until'])
                            ->where('finished_at', '<', $nextDay);
                    }
                });
            });
    }

    private function applyStatusFilter(Builder $query, ?string $status): void
    {
        if ($status === 'completed') {
            $query->whereHas('user.surveySession', fn (Builder $session) => $session->where('status', 'completed'));
            return;
        }

        if ($status === 'in_progress') {
            $query
                ->whereDoesntHave('user.surveySession', fn (Builder $session) => $session->where('status', 'completed'))
                ->where(function (Builder $progress) {
                    $progress
                        ->whereHas('user.surveySession', function (Builder $session) {
                            $session->where(function (Builder $started) {
                                $started->where('status', 'in_progress')->orWhereNotNull('started_at');
                            });
                        })
                        ->orWhereHas('user.answers');
                });
            return;
        }

        if ($status === 'not_started') {
            $query
                ->whereDoesntHave('user.surveySession', function (Builder $session) {
                    $session->where('status', 'completed')
                        ->orWhere('status', 'in_progress')
                        ->orWhereNotNull('started_at');
                })
                ->whereDoesntHave('user.answers');
        }
    }

    private function resolveStatus(?string $sessionStatus, $startedAt, int $answersCount): string
    {
        if ($sessionStatus === 'completed') {
            return 'completed';
        }

        if ($sessionStatus === 'in_progress' || $startedAt || $answersCount > 0) {
            return 'in_progress';
        }

        return 'not_started';
    }

}


<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AnswerController;
use App\Http\Controllers\BlockedFeedbackPhraseController;
use App\Http\Controllers\CompetitorController;
use App\Http\Controllers\CompleteProfileController;
use App\Http\Controllers\DataUserController;
use App\Http\Controllers\DescriptionController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\FormTypeController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\MonitoringDashboardController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\RawDataController;
use App\Http\Controllers\OptionController;
use App\Http\Controllers\OperationalDocumentController;
use App\Http\Controllers\SignatoryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\QuestionTypeController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SubUnitController;
use App\Http\Controllers\SubUnitQuestionController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\SurveyBranchRuleController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UnitFormVisibilityController;
use App\Http\Controllers\UserDashboardController;

use App\Http\Controllers\Auth\LoginController;


// Login dan Register

Route::controller(LoginController::class)->middleware('guest')->group(function () {
    Route::get('/login', 'showLoginForm')
        ->name('login');

    Route::post('/login', 'login');

});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');


// Semua route yang membutuhkan login

Route::middleware('auth')->group(function () {

    // Dashboard

    Route::middleware('role:Admin,pm')->group(function () {
        Route::get(
            '/admin/dashboard',
            [MonitoringDashboardController::class, 'index']
        )->name('admin.dashboard');
Route::get(
            '/pm/dashboard',
            [MonitoringDashboardController::class, 'index']
        )->name('pm.dashboard');

        Route::get(
            '/monitoring/respondent/{userId}/detail',
            [MonitoringDashboardController::class, 'respondentDetail']
        )
            ->whereNumber('userId')
            ->name('monitoring.respondent.detail');
    });

    Route::middleware('role:surveyor')->group(function () {
        Route::get('/surveyor/operasional', [\App\Http\Controllers\SurveyorOperationalController::class, 'index'])->name('surveyor.operasional.index');
        Route::get('/surveyor/operasional/unit/{unit}/ba/{mode}', [\App\Http\Controllers\SurveyorOperationalController::class, 'pdf'])->whereIn('mode', ['view', 'download'])->name('surveyor.operasional.pdf');
        Route::get(
            '/surveyor/dashboard',
            [MonitoringController::class, 'index']
        )->name('surveyor.dashboard');

        Route::get(
            '/surveyor/respondent/{userId}/profile',
            [MonitoringController::class, 'respondentProfile']
        )->whereNumber('userId')->name('surveyor.respondent.profile');

        Route::get(
            '/surveyor/respondent/{userId}/answers',
            [MonitoringController::class, 'respondentAnswers']
        )->whereNumber('userId')->name('surveyor.respondent.answers');
    });

    Route::middleware('role:monitoring')->group(function () {

        Route::get(
            '/monitoring/dashboard',
            [MonitoringController::class, 'index']
        )->name('monitoring.dashboard');

        Route::get(
            '/monitoring/dashboard/export',
            [MonitoringController::class, 'exportDashboardRespondents']
        )->name('monitoring.dashboard.export');

        Route::get(
            '/monitoring/unit-recap',
            [MonitoringController::class, 'unitRecap']
        )->name('monitoring.unit-recap');

        Route::get(
            '/monitoring/unit-recap/export',
            [MonitoringController::class, 'exportUnitRecap']
        )->name('monitoring.unit-recap.export');
    });

    Route::middleware('role:Admin')->group(function () {

        Route::get('/apps-set/unlock', [\App\Http\Controllers\AppsSetController::class, 'show'])->name('admin.apps-set.unlock');
        Route::post('/apps-set/unlock', [\App\Http\Controllers\AppsSetController::class, 'unlock'])->middleware('throttle:5,1')->name('admin.apps-set.unlock.submit');
        Route::post('/apps-set/lock', [\App\Http\Controllers\AppsSetController::class, 'lock'])->name('admin.apps-set.lock');
        Route::middleware('apps-set.unlocked')->group(function () {
            Route::get('/database', [\App\Http\Controllers\DatabaseOverviewController::class, 'index'])->name('admin.database.index');
            Route::post('/database/export', [\App\Http\Controllers\DatabaseOverviewController::class, 'export'])->middleware('throttle:2,1')->name('admin.database.export');
            Route::get('/database/{table}', [\App\Http\Controllers\DatabaseOverviewController::class, 'show'])->name('admin.database.show');
            Route::get('/apps-set/log', [\App\Http\Controllers\ApplicationLogController::class, 'index'])->name('admin.apps-set.log');
        });

        Route::get('/master-tanda-tangan', [SignatoryController::class, 'index'])->name('admin.signatories.index');
        Route::post('/master-tanda-tangan', [SignatoryController::class, 'store'])->name('admin.signatories.store');
        Route::put('/master-tanda-tangan/{signatory}', [SignatoryController::class, 'update'])->name('admin.signatories.update');
        Route::delete('/master-tanda-tangan/{signatory}', [SignatoryController::class, 'destroy'])->name('admin.signatories.destroy');
        Route::get('/master-tanda-tangan/{signatory}/gambar/{type}', [SignatoryController::class, 'image'])->name('admin.signatories.image');

        Route::get('/operasional', [ActivityController::class, 'operationalIndex'])
            ->name('admin.operasional.index');
        Route::get('/operasional/{activity}/dashboard', [ActivityController::class, 'operationalDashboard'])
            ->name('admin.operasional.dashboard');
        Route::get('/operasional/{activity}/dokumen/input', [OperationalDocumentController::class, 'bulk'])->name('admin.operasional.documents.bulk');
        Route::post('/operasional/{activity}/dokumen', [OperationalDocumentController::class, 'store'])->name('admin.operasional.documents.store');
        Route::get('/operasional/{activity}/unit/{unit}/ba-preview', [OperationalDocumentController::class, 'preview'])->name('admin.operasional.documents.preview');
        Route::get('/operasional/{activity}/unit/{unit}/ba/{mode}', [OperationalDocumentController::class, 'pdf'])->whereIn('mode', ['view', 'download'])->name('admin.operasional.documents.pdf');

        Route::resource(
            'blocked-feedback-phrases',
            BlockedFeedbackPhraseController::class
        )->only(['index', 'store', 'update', 'destroy'])
            ->names('admin.blocked-feedback-phrases');

        Route::get('/raw-data', [RawDataController::class, 'index'])
            ->name('admin.raw-data.index');
        Route::get('/raw-data/download', [RawDataController::class, 'download'])
            ->name('admin.raw-data.download');
        Route::controller(DataUserController::class)->group(function () {
            Route::get('/datauser', 'index')
                ->name('admin.datauser');

            Route::post('/datauser/store', 'store')
                ->name('admin.datauser.store');

            Route::get('/export-template-user', 'export')
                ->name('admin.export.usertemplate');

            Route::post('/import-datauser', 'import')
                ->name('admin.import.datauser');

            Route::delete('/bulk-delete', 'bulkDelete')
                ->name('admin.datauser.bulk-delete');

            Route::put('/datauser/bulk-update', 'bulkUpdate')
                ->name('admin.datauser.bulk-update');

            Route::post('/datauser/bulk-reset-account', 'bulkResetAccount')
                ->name('admin.datauser.bulk-reset-account');

            Route::post('/datauser/bulk-unlock-submit', 'bulkUnlockSubmit')
                ->name('admin.datauser.bulk-unlock-submit');

            Route::get('/datauseredit/{id}/edit', 'edit')
                ->name('admin.datauser.edit');

            Route::put('/admin/datauser/{id}', 'update')
                ->name('admin.datauser.update');

            Route::get(
                '/datauseredit/{id}/editpassword',
                'edit_password'
            )->name('admin.datauser.editpassword');

            Route::put(
                '/datauser/{id}/updatepassword',
                'update_password'
            )->name('admin.datauser.updatepassword');

            Route::post(
                '/datauser/{id}/resetprofile',
                'resetAccount'
            )->name('admin.datauser.resetaccount');
            Route::post(
                '/datauser/{id}/clear-profile-assignment',
                'clearProfileAssignment'
            )->name('admin.datauser.clear-profile-assignment');
            Route::delete(
                '/datauser/{id}/answers',
                'deleteAnswers'
            )->name('admin.datauser.delete-answers');

            Route::post(
                '/datauser/{id}/reopen-survey',
                'reopenSurvey'
            )->name('admin.datauser.reopen-survey');

            Route::get('/datauser/{id}/show', 'show')
                ->name('admin.datauser.show');

            Route::get('/datauser/{id}/answers', 'answers')
                ->whereNumber('id')
                ->name('admin.datauser.answers');

            Route::get('/datauser/{id}/answers/pdf', 'downloadAnswersPdf')
                ->whereNumber('id')
                ->name('admin.datauser.answers.pdf');

            Route::delete('/datauser/{id}', 'destroy')
                ->name('admin.datauser.destroy');
        });

        Route::controller(ActivityController::class)->group(function () {
            Route::get('/dataactivity', 'index')
                ->name('admin.activity');

            Route::get('/masterdataactivity', 'masterdata')
                ->name('admin.masterdata.activity');

            Route::post('/activity/store', 'store')
                ->name('admin.storeactivity');

            Route::get('/export-activity', 'export')
                ->name('admin.export.activity');

            Route::post('/import-activity', 'import')
                ->name('admin.import.activity');

            Route::delete('/activities/bulk-delete', 'bulkDelete')
                ->name('activities.bulkDelete');

            Route::get('/activities/{id}/edit', 'edit')
                ->name('activities.edit');

            Route::put('/activities/{id}', 'update')
                ->name('activities.update');

            Route::patch('/activities/{activity}/survey-status', 'updateSurveyStatus')
                ->name('activities.survey-status');

            Route::delete('/activities/{id}', 'destroy')
                ->name('activities.destroy');
        });

        Route::controller(GroupController::class)->group(function () {
            Route::get('/masterdatagroup', 'masterdata')
                ->name('admin.masterdata.groups');

            Route::get('/groups/download-template', 'downloadTemplate')
                ->name('groups.downloadTemplate');

            Route::post('/groups/import', 'import')
                ->name('groups.import');

            Route::post('/groups/store', 'store')
                ->name('groups.store');

            Route::delete('/groups/bulkDelete', 'bulkDelete')
                ->name('groups.bulkDelete');

            Route::get('/groups/{id}/edit', 'edit')
                ->name('groups.edit');

            Route::put('/groups/{id}', 'update')
                ->name('groups.update');

            Route::delete('/groups/{id}', 'destroy')
                ->name('groups.destroy');

            Route::get('/groups/{id}', 'index')
                ->name('admin.groups');
        });

        Route::controller(CompleteProfileController::class)
            ->group(function () {
            Route::post('/cprofile/store', 'store')
                ->name('cprofile.store');

            Route::put('/cprofile/{id}', 'update')
                ->name('cprofile.update');

            Route::delete('/cprofile/{id}', 'destroy')
                    ->name('cprofile.destroy');
        });

        Route::post('/groups/{group}/branch-rules', [SurveyBranchRuleController::class, 'store'])
            ->name('admin.branch-rules.store');
        Route::put('/groups/{group}/branch-rules/{rule}', [SurveyBranchRuleController::class, 'update'])
    ->name('admin.branch-rules.update');
Route::delete('/groups/{group}/branch-rules/{rule}', [SurveyBranchRuleController::class, 'destroy'])
            ->name('admin.branch-rules.destroy');

        Route::controller(UnitController::class)->group(function () {
            Route::get('/masterdataunit', 'masterdata')
                ->name('admin.masterdata.unit');

            Route::post('/units/store', 'store')
                ->name('units.store');

            Route::delete('/units/bulkDelete', 'bulkDelete')
                ->name('units.bulkDelete');

            Route::get('/export-units', 'downloadTemplate')
                ->name('units.export');

            Route::post('/unit/import-unit', 'import')
                ->name('units.import');

            Route::get('/units/{id}/edit', 'edit')
                ->name('units.edit');

            Route::put('/unit/{id}', 'update')
                ->name('units.update');

            Route::delete('/units/{id}', 'destroy')
                ->name('units.destroy');

            Route::get('/units/{id}', 'index')
                ->name('admin.units');
        });

        Route::controller(FormController::class)->group(function () {
            Route::get('/masterdataform', 'masterdata')
                ->name('forms.masterdata');

            Route::post('/forms/storeforms', 'store')
                ->name('forms.storeforms');

            Route::post('/forms/import-form', 'import')
                ->name('forms.import');

            Route::get('/export-forms', 'export')
                ->name('forms.export');

            Route::delete('/forms/bulkDelete', 'bulkDelete')
                ->name('forms.bulkDelete');

            Route::put('/forms/merge-configuration', 'updateMergeConfiguration')
                ->name('forms.merge-configuration.update');

            Route::post('/forms/{id}/copy', 'copy')
                ->name('forms.copy');

            Route::get('/forms/{id}/edit', 'edit')
                ->name('forms.edit');

            Route::put('/forms/{id}', 'update')
                ->name('forms.update');

            Route::delete('/forms/{id}', 'destroy')
                ->name('forms.destroy');

            Route::get('/forms/{id}', 'index')
                ->name('admin.forms');
        });

        Route::controller(RoleController::class)->group(function () {
            Route::get('/roles', 'index')
                ->name('admin.roles');

            Route::post('/roles/storeroles', 'store')
                ->name('roles.storeroles');

            Route::get('/export-roles', 'export')
                ->name('roles.export');

            Route::post('/import-roles', 'import')
                ->name('roles.import');

            Route::delete('/roles.bulkDelete', 'bulkDelete')
                ->name('roles.bulkDelete');

            Route::get('/roles/{id}/edit', 'edit')
                ->name('roles.edit');

            Route::put('/roles/{id}', 'update')
                ->name('roles.update');

            Route::delete('/roles/{id}', 'destroy')
                ->name('roles.destroy');
        });

        Route::controller(FormTypeController::class)
            ->group(function () {
                Route::get('/formtype', 'index')
                    ->name('admin.formtype');

                Route::post('/formtype/store', 'store')
                    ->name('formtype.store');

                Route::get('/export-formtype', 'export')
                    ->name('formtype.export');

                Route::post('/formtype-import', 'import')
                    ->name('formtype.import');

                Route::delete('/formtype/bulkDelete', 'bulkDelete')
                    ->name('formtype.blukDelete');

                Route::get('/formtype/{id}/edit', 'edit')
                    ->name('formtype.edit');

                Route::put('/formtype/{id}', 'update')
                    ->name('formtype.update');

                Route::delete('/formtype/{id}', 'destroy')
                    ->name('formtype.destroy');
        });

        Route::controller(QuestionTypeController::class)
            ->group(function () {
                Route::get('/questtype', 'index')
                    ->name('admin.questtype');

                Route::post('/questtype/store', 'store')
                    ->name('questtype.store');

                Route::get('/export-questtype', 'export')
                    ->name('questtype.export');

                Route::post('/questtype-import', 'import')
                    ->name('questtype.import');

                Route::delete('/questtype/bulkDelete', 'bulkDelete')
                    ->name('questtype.bulkDelete');

                Route::get('/questtype/{id}/edit', 'edit')
                    ->name('questtype.edit');

                Route::put('/questtype/{id}', 'update')
                    ->name('questtype.update');

                Route::delete('/questtype/{id}', 'destroy')
                    ->name('questtype.destroy');
        });

        Route::controller(QuestionController::class)
            ->group(function () {
                Route::get('/masterdataquestion', 'masterdata')
                    ->name('question.masterdata');

                Route::post('/question/store', 'store')
                    ->name('question.store');

                Route::get(
                    '/question/template/{formId}',
                    'downloadTemplate'
                )->name('question.template');

                Route::post(
                    '/question/import/{formId}',
                    'import'
                )->name('question.import');

                Route::delete(
                    '/questions/bulk-delete',
                    'bulkDelete'
                )->name('questions.bulk-delete');

                Route::put(
                    '/questions/bulk-update',
                    'bulkUpdate'
                )->name('questions.bulk-update');

                Route::get('/question/{id}/edit', 'edit')
                    ->name('question.edit');

                Route::put('/question/{id}', 'update')
                    ->name('question.update');

                Route::put('/question/{id}/comparison', 'updateComparison')
                    ->name('question.comparison.update');

                Route::delete('/question/{id}', 'destroy')
                    ->name('question.destroy');
        });

        Route::controller(OptionController::class)
            ->group(function () {
                Route::post('/options/store', 'store')
                    ->name('options.store');

                Route::get('/options/{id}/edit', 'edit')
                    ->name('options.edit');

                Route::put('/options/{id}', 'update')
                    ->name('options.update');

                Route::delete('/options/{id}', 'destroy')
                    ->name('options.destroy');
        });

        Route::controller(SubUnitController::class)
            ->group(function () {
                Route::post('/subunits/store', 'store')
                    ->name('subunits.store');

                Route::post(
                    '/subunits/import-subunits',
                    'import'
                )->name('subunits.import');

                Route::get(
                    '/subunits/template/{unitId}',
                    'downloadTemplate'
                )->name('subunits.template');

                Route::get(
                    '/subunits/export/{unitId}',
                    'export'
                )->name('subunits.export');

                Route::delete(
                    '/subunits/bulk-delete',
                    'bulkDelete'
                )->name('subunits.bulk-delete');

                Route::post('/subunits/{id}/competitor-visibility', 'updateCompetitorVisibility')
                    ->name('subunits.competitor-visibility.update');

                Route::put('/subunits/{id}', 'update')
                    ->name('subunits.update');

                Route::delete('/subunits/{id}', 'destroy')
                    ->name('subunits.destroy');

                Route::get('/subunits/{id}', 'index')
                    ->name('admin.subunit');
        });

        Route::prefix('subunit-questions')->group(function () {
            Route::post(
                '/show-all',
                [SubUnitQuestionController::class, 'showAll']
            )->name('subunit-question.show-all');

            Route::post(
                '/toggle',
                [SubUnitQuestionController::class, 'toggle']
            )->name('subunit-question.toggle');
        });

        Route::post(
            '/unit-form-visibility/toggle-all',
            [UnitFormVisibilityController::class, 'toggleAll']
        )->name('unit-form-visibility.toggle-all');

        Route::post(
            '/unit-form-visibility/toggle',
            [UnitFormVisibilityController::class, 'toggle']
        )->name('unit-form-visibility.toggle');

        Route::controller(CompetitorController::class)
        ->group(function () {
            Route::post('/competitor/store', 'store')
                ->name('competitor.store');

            Route::put('/competitor/{id}', 'update')
                ->name('competitor.update');

            Route::delete('/competitor/{id}', 'destroy')
                ->name('competitor.destroy');
        });

        Route::controller(DescriptionController::class)
            ->group(function () {
                Route::post('/description/store', 'store')
                    ->name('description.store');

                Route::put('/description/{id}', 'update')
                    ->name('description.update');

                Route::delete('/description/{id}', 'destroy')
                    ->name('description.destroy');
            });

            Route::get(
                '/get-groups/{activityID}',
                [GroupController::class, 'getGroups']
            )
                ->whereNumber('activityID')
                ->name('get-groups');
        });

        Route::middleware('role:user,surveyor,dummy')->group(function () {
            Route::get(
                '/user/dashboard',
                [UserDashboardController::class, 'index']
            )->name('user.dashboard');

            Route::controller(ProfileController::class)
                ->group(function () {
                Route::get(
                    '/user/complete-profile',
                    'complete'
                )->name('profile.complete');

                Route::post(
                    '/user/complete-profile',
                    'store'
                )->name('profile.store');

                Route::get('/user/profile', 'show')
                    ->name('profile.show');

                Route::get('/user/profile/edit', 'edit')
                    ->name('profile.edit');

                Route::put('/user/profile', 'update')
                    ->name('profile.update');

                Route::post('/surveyor/reset-account', 'resetOwnAccount')
                    ->name('surveyor.reset-account');

                Route::get(
                    '/user/profile/groups/{group}/units',
                    'getUnitsByGroup'
                )->name('profile.units');
        });

        Route::middleware(['check.profile', 'survey.open'])->group(function () {
            Route::get(
                '/user/survey',
                [SurveyController::class, 'index']
            )->name('survey.index');

            Route::get(
                '/survey/form/{form}',
                [SurveyController::class, 'show']
            )->name('survey.show');

            Route::post(
                '/survey/form/{form}/save',
                [AnswerController::class, 'store']
            )->name('survey.save');

            Route::post(
                '/survey/form/{form}/draft',
                [\App\Http\Controllers\SurveyDraftController::class, 'store']
            )->name('survey.draft.store');

            Route::put(
                '/survey/form/{form}',
                [AnswerController::class, 'update']
            )->name('survey.update');

            Route::get(
                '/survey/finish',
                [SurveyController::class, 'finishPage']
            )->name('survey.finish.page');

            Route::post(
                '/survey/finish',
                [SurveyController::class, 'finish']
            )->name('survey.finish');
        });
    });
});

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    $role = strtolower(trim((string) auth()->user()->role?->name));

    return match ($role) {
        'admin' => redirect()->route('admin.dashboard'),
        'pm' => redirect()->route('pm.dashboard'),
        'surveyor', 'dummy' => redirect()->route('user.dashboard'),
        'monitoring' => redirect()->route('monitoring.dashboard'),
        'user' => redirect()->route('user.dashboard'),
        default => abort(403, 'Role tidak dikenali.'),
    };
});

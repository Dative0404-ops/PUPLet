<?php

use App\Http\Controllers\Admin\AiMonitorController as AdminAiMonitorController;
use App\Http\Controllers\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Admin\GenerationController as AdminGenerationController;
use App\Http\Controllers\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Admin\QuestionReportController as AdminQuestionReportController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SubjectController as AdminSubjectController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VerificationController as AdminVerificationController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Exam\ExamAttemptController;
use App\Http\Controllers\Exam\ExamController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Student\DashboardController;
use App\Http\Controllers\Student\StudyAssistantController;
use App\Http\Controllers\Student\StudyDocumentController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'backend',
    ]);
});

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
|
| Every route here is rate-limited by a named limiter registered in
| AppServiceProvider — including reset-password.
|
*/
Route::prefix('auth')->group(function () {
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth-register');

    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login');

    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:auth-password');

    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:auth-password');
});

/*
|--------------------------------------------------------------------------
| Signed-in
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {
    // Outside the `suspended` group on purpose: a suspended user must still be
    // able to end their session.
    Route::post('/auth/logout', [AuthenticatedSessionController::class, 'destroy']);

    Route::middleware('suspended')->group(function () {
        Route::get('/user', fn (Request $request) => new UserResource($request->user()));

        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::put('/profile/password', [PasswordController::class, 'update']);

        Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'send'])
            ->middleware('throttle:auth-verification');

        // The link in the email points at the SPA, which calls this route with
        // the `expires` + `signature` the notification generated. `signed`
        // proves the URL was not tampered with; the Form Request proves the
        // id/hash belong to the signed-in user.
        Route::get('/auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:auth-verification'])
            ->name('verification.verify');
    });
});

/*
|--------------------------------------------------------------------------
| Admin
|--------------------------------------------------------------------------
|
| Authorised by App\Policies\UserPolicy, App\Policies\QuestionPolicy and
| App\Policies\SubjectPolicy.
|
*/
Route::middleware(['auth:sanctum', 'suspended'])->prefix('admin')->group(function () {
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole']);
    Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend']);
    Route::delete('/users/{user}/suspend', [AdminUserController::class, 'unsuspend']);

    // Feeds the question list's subject and topic filters.
    Route::get('/subjects', [AdminSubjectController::class, 'index']);

    // The question bank. There is no DELETE: `archive` is how an item leaves the
    // bank, so the provenance trail and any exam that cites it survive.
    Route::get('/questions', [AdminQuestionController::class, 'index']);
    Route::post('/questions', [AdminQuestionController::class, 'store']);
    Route::get('/questions/{question}', [AdminQuestionController::class, 'show']);
    Route::patch('/questions/{question}', [AdminQuestionController::class, 'update']);
    Route::post('/questions/{question}/archive', [AdminQuestionController::class, 'archive']);
    Route::delete('/questions/{question}/archive', [AdminQuestionController::class, 'restore']);
    Route::post('/questions/{question}/verify', [AdminQuestionController::class, 'verify']);
    Route::post('/questions/{question}/reject', [AdminQuestionController::class, 'reject']);

    // The PDF pipeline. Uploads are stored on the private disk, so the file is
    // only ever handed over by `preview`/`download`, both authorised by
    // App\Policies\DocumentPolicy. The literal suffixes are declared before the
    // bare `{document}` so they are not swallowed by it.
    Route::get('/documents', [AdminDocumentController::class, 'index']);
    Route::post('/documents', [AdminDocumentController::class, 'store']);
    Route::get('/documents/{document}/pages', [AdminDocumentController::class, 'pages']);
    Route::get('/documents/{document}/history', [AdminDocumentController::class, 'history']);
    Route::get('/documents/{document}/preview', [AdminDocumentController::class, 'preview']);
    Route::get('/documents/{document}/download', [AdminDocumentController::class, 'download']);
    Route::get('/documents/{document}', [AdminDocumentController::class, 'show']);
    Route::patch('/documents/{document}', [AdminDocumentController::class, 'update']);
    Route::delete('/documents/{document}', [AdminDocumentController::class, 'destroy']);

    // AI question drafting. A batch is queued and polled; the items it produces
    // land in the bank as `pending` and are then saved or discarded through the
    // ordinary question review endpoints, so an item never reaches an exam
    // without a person signing it off. Rate-limited because every call spends
    // money with the provider.
    Route::post('/generations', [AdminGenerationController::class, 'store'])
        ->middleware(['ensure.ai-budget', 'throttle:ai-generate']);
    Route::get('/generations/{generation}', [AdminGenerationController::class, 'show']);

    // AI verification. One question is checked at a time, queued and polled the
    // same way a drafting batch is. The verdict is advisory: it is shown beside
    // the manual Approve/Reject buttons and never moves the item into the
    // examinable pool on its own. Rate-limited because every call spends money
    // with the provider.
    Route::post('/questions/{question}/verifications', [AdminVerificationController::class, 'store'])
        ->middleware(['ensure.ai-budget', 'throttle:ai-verify']);
    Route::get('/verifications/{verification}', [AdminVerificationController::class, 'show']);

    // Reported questions — the moderation queue. A report is filed against one
    // question; the queue is authorised by App\Policies\QuestionReportPolicy and
    // triaged by resolving or dismissing it, never deleted, so the record of who
    // looked at it survives.
    Route::get('/question-reports', [AdminQuestionReportController::class, 'index']);
    Route::post('/question-reports/{report}/resolve', [AdminQuestionReportController::class, 'resolve']);
    Route::post('/question-reports/{report}/dismiss', [AdminQuestionReportController::class, 'dismiss']);

    // Editable platform settings. The registry lives in App\Services\SettingService;
    // every value here is wired to real behaviour (registration, the exam pass
    // mark, the AI spend cap, the flag escalation threshold).
    Route::get('/settings', [AdminSettingController::class, 'index']);
    Route::patch('/settings', [AdminSettingController::class, 'update']);

    // Performance and provenance reporting. The three `.csv` routes hand a
    // download back to the browser; `print` returns a self-contained HTML page
    // the admin saves as PDF from the browser's print dialog. Reading any of
    // them is gated by the `view-admin-reports` gate.
    Route::get('/reports', [AdminReportController::class, 'index']);
    Route::get('/reports/print', [AdminReportController::class, 'print']);
    Route::get('/reports/exam-records.csv', [AdminReportController::class, 'examRecords']);
    Route::get('/reports/performance.csv', [AdminReportController::class, 'performance']);
    Route::get('/reports/question-bank.csv', [AdminReportController::class, 'questionBank']);

    // What the AI has cost. Read-only spend and failure figures, gated by the
    // `view-ai-monitor` gate.
    Route::get('/ai-monitor', [AdminAiMonitorController::class, 'index']);
});

/*
|--------------------------------------------------------------------------
| Exams
|--------------------------------------------------------------------------
|
| Authorised by App\Policies\ExamPolicy and App\Policies\ExamAttemptPolicy.
| `setup` is declared before `{exam}` so the literal is matched first. The
| attempt routes are flat (`/attempts/...`) rather than nested under the exam,
| because a sitting is addressed by its own id.
|
*/
Route::middleware(['auth:sanctum', 'suspended'])->group(function () {
    Route::get('/exams/setup', [ExamController::class, 'setup']);
    Route::get('/exams', [ExamController::class, 'index']);
    Route::post('/exams', [ExamController::class, 'store']);
    Route::get('/exams/{exam}', [ExamController::class, 'show']);

    Route::get('/attempts', [ExamAttemptController::class, 'index']);
    Route::post('/exams/{exam}/attempts', [ExamAttemptController::class, 'start']);
    Route::get('/attempts/{attempt}', [ExamAttemptController::class, 'show']);
    Route::patch('/attempts/{attempt}/answers', [ExamAttemptController::class, 'saveAnswers']);
    Route::post('/attempts/{attempt}/submit', [ExamAttemptController::class, 'submit']);
    Route::get('/attempts/{attempt}/results', [ExamAttemptController::class, 'results']);
    Route::post('/attempts/{attempt}/retake', [ExamAttemptController::class, 'retake']);
});

/*
|--------------------------------------------------------------------------
| Dashboard & decision support
|--------------------------------------------------------------------------
|
| Read-only views of the candidate's own history, plus the weekly study goal
| that sits behind them. Nothing here takes an id: every figure is scoped to
| the caller inside App\Services\DssService, so one candidate can never read
| another's data. The goal is authorised by App\Policies\StudyGoalPolicy.
|
*/
Route::middleware(['auth:sanctum', 'suspended'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'show']);

    Route::get('/study-goal', [DashboardController::class, 'studyGoal']);
    Route::put('/study-goal', [DashboardController::class, 'updateStudyGoal']);
});

/*
|--------------------------------------------------------------------------
| Study assistant
|--------------------------------------------------------------------------
|
| The RAG chat. `sources` is what the scope picker is filled from — the ready
| documents and the subjects they belong to; retrieval is grounded on nothing
| else. A chat is private to the candidate who opened it, authorised by
| App\Policies\ConversationPolicy. The turn itself streams, so it is
| rate-limited per candidate (`throttle:ai-chat`) like the other AI routes,
| because every turn spends money with the provider. `documents/{document}/
| preview` is the same read the admin preview performs, granted to a student
| for a ready document by App\Policies\DocumentPolicy::view — it is what lets a
| citation chip open the page it points at.
|
*/
Route::middleware(['auth:sanctum', 'suspended'])->prefix('study')->group(function () {
    Route::get('/sources', [StudyAssistantController::class, 'sources']);

    Route::get('/conversations', [StudyAssistantController::class, 'index']);
    Route::get('/conversations/{conversation}', [StudyAssistantController::class, 'show']);

    Route::post('/chat', [StudyAssistantController::class, 'chat'])
        ->middleware('throttle:ai-chat');

    Route::get('/documents/{document}/preview', [StudyDocumentController::class, 'preview']);
});

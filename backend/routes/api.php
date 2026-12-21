<?php

use App\Http\Controllers\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Admin\QuestionController as AdminQuestionController;
use App\Http\Controllers\Admin\SubjectController as AdminSubjectController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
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

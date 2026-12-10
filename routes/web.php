<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\GoogleOnboardingReviewController;
use App\Http\Controllers\Admin\LegacyDocumentController;
use App\Http\Controllers\Admin\LegacyLinkConflictController;
use App\Http\Controllers\Admin\MigrationReviewController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\GoogleOAuthController;
use App\Http\Controllers\Auth\GoogleOnboardingController;
use App\Http\Controllers\Auth\LegacyTransitionController;
use App\Http\Controllers\DocumentAttachmentController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LegacyNotificationController;
use App\Http\Controllers\LegacyRecordsController;
use App\Http\Controllers\ProfileCompletionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

Route::get('/dashboard', App\Http\Controllers\DashboardController::class)
    ->middleware(['auth', 'verified', 'active', 'profile.complete', 'cache.headers:private;no_store'])->name('dashboard');

Route::middleware(['auth', 'verified', 'active', 'profile.complete', 'cache.headers:private;no_store'])->prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->name('index');
    foreach (['incoming', 'outgoing', 'pending'] as $folder) {
        Route::get($folder, [DocumentController::class, 'index'])->defaults('folder', $folder)->name($folder);
    }
    Route::get('historical', [DocumentController::class, 'redirectHistorical'])->name('historical');
    Route::get('unseen', [DocumentController::class, 'redirectUnseen'])->name('unseen');
    Route::get('create', [DocumentController::class, 'create'])->name('create');
    Route::post('/', [DocumentController::class, 'store'])->name('store');
    foreach (['receive', 'decline', 'forward', 'close'] as $action) {
        Route::post('bulk-'.$action, [DocumentController::class, 'bulkAction'])->defaults('action', $action)->name('bulk-'.$action);
    }
    Route::get('{document}', [DocumentController::class, 'show'])->name('show');
    Route::get('{document}/attachments/{attachment}/preview', [DocumentAttachmentController::class, 'preview'])->whereUuid('attachment')->name('attachments.preview');
    Route::get('{document}/attachments/{attachment}/download', [DocumentAttachmentController::class, 'download'])->whereUuid('attachment')->name('attachments.download');
    Route::put('{document}/historical/{action}', [DocumentController::class, 'continueHistorical'])
        ->whereIn('action', ['receive', 'decline', 'forward', 'close'])->name('historical.action');
    foreach (['receive', 'decline', 'forward', 'close'] as $action) {
        Route::put('{document}/'.$action, [DocumentController::class, $action])->name($action);
    }
});

Route::middleware(['guest', 'cache.headers:private;no_store'])->prefix('onboarding')->name('onboarding.')->group(function () {
    Route::get('/', [GoogleOnboardingController::class, 'profile'])->name('profile');
    Route::post('find', [GoogleOnboardingController::class, 'find'])->middleware('throttle:10,1')->block()->name('find');
    Route::get('matches', [GoogleOnboardingController::class, 'matches'])->name('matches');
    Route::post('confirm', [GoogleOnboardingController::class, 'confirm'])->middleware('throttle:10,1')->block()->name('confirm');
    Route::post('resume', [GoogleOnboardingController::class, 'resume'])->middleware('throttle:10,1')->block()->name('resume');
});

Route::middleware('auth')->group(function () {
    Route::get('/notifications', [LegacyNotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [LegacyNotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');
    Route::get('/profile/complete', [ProfileCompletionController::class, 'show'])->name('profile.complete');
    Route::post('/profile/complete', [ProfileCompletionController::class, 'store'])->name('profile.complete.store');
    Route::get('/auth/google/link', [GoogleOAuthController::class, 'link'])->middleware('password.confirm')->name('google.link');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/transition-email', [LegacyTransitionController::class, 'register'])
        ->middleware(['active', 'throttle:5,1'])->name('profile.transition-email');
    Route::post('/profile/transition-email/verify', [LegacyTransitionController::class, 'verify'])
        ->middleware(['active', 'throttle:8,1'])->name('profile.transition-email.verify');
    Route::middleware(['active', 'profile.complete', 'cache.headers:private;no_store'])->group(function () {
        Route::get('/profile/previous-records/link', [GoogleOnboardingController::class, 'picker'])->name('profile.legacy-picker');
        Route::post('/profile/previous-records/link', [GoogleOnboardingController::class, 'claim'])->middleware('throttle:10,1')->block()->name('profile.legacy-claim');
        Route::get('/profile/previous-records', [GoogleOnboardingController::class, 'profile'])->name('profile.legacy-match');
        Route::post('/profile/previous-records/find', [GoogleOnboardingController::class, 'find'])->middleware('throttle:10,1')->block()->name('profile.legacy-match.find');
        Route::get('/profile/previous-records/matches', [GoogleOnboardingController::class, 'matches'])->name('profile.legacy-match.results');
        Route::post('/profile/previous-records/confirm', [GoogleOnboardingController::class, 'confirm'])->middleware('throttle:10,1')->block()->name('profile.legacy-match.confirm');
        Route::post('/profile/previous-records/resume', [GoogleOnboardingController::class, 'resume'])->middleware('throttle:10,1')->block()->name('profile.legacy-match.resume');
        Route::post('/profile/previous-records/unlink', [LegacyRecordsController::class, 'unlink'])->middleware('throttle:8,1')->block()->name('profile.legacy-unlink');
    });
});

Route::middleware(['auth', 'verified', 'active', 'admin', 'profile.complete'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('legacy-documents', [LegacyDocumentController::class, 'index'])->name('legacy-documents.index');
        Route::get('legacy-documents/exceptions', [LegacyDocumentController::class, 'exceptions'])->name('legacy-documents.exceptions');
        Route::get('legacy-documents/{id}', [LegacyDocumentController::class, 'show'])->whereNumber('id')->name('legacy-documents.show');
        Route::get('migration-review', [MigrationReviewController::class, 'index'])->name('migration-review.index');
        Route::get('migration-review/documents/{document}', [MigrationReviewController::class, 'show'])->name('migration-review.show');
        Route::post('migration-review/identities/{legacyId}', [MigrationReviewController::class, 'identity'])->whereNumber('legacyId')->name('migration-review.identity');
        Route::post('migration-review/documents/{document}/associate', [MigrationReviewController::class, 'associate'])->name('migration-review.associate');
        Route::post('migration-review/documents/{document}/resolve', [MigrationReviewController::class, 'resolve'])->name('migration-review.resolve');
        Route::resource('departments', DepartmentController::class)->except(['show', 'destroy']);
        Route::get('users/google-onboarding', [GoogleOnboardingReviewController::class, 'index'])->name('users.google-onboarding');
        Route::get('users/legacy-conflicts', [LegacyLinkConflictController::class, 'index'])->name('legacy-conflicts.index');
        Route::get('users/legacy-conflicts/{conflict}', [LegacyLinkConflictController::class, 'show'])->whereNumber('conflict')->name('legacy-conflicts.show');
        Route::post('users/legacy-conflicts/{conflict}/dismiss', [LegacyLinkConflictController::class, 'dismiss'])->whereNumber('conflict')->middleware('throttle:12,1')->name('legacy-conflicts.dismiss');
        Route::post('users/legacy-conflicts/{conflict}/reset', [LegacyLinkConflictController::class, 'reset'])->whereNumber('conflict')->middleware('throttle:12,1')->name('legacy-conflicts.reset');
        Route::post('users/legacy-associations/{association}', [GoogleOnboardingReviewController::class, 'correct'])->whereNumber('association')->middleware('throttle:12,1')->name('users.legacy-associations.correct');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::post('users/{user}/legacy-login', [LegacyTransitionController::class, 'eligibility'])
            ->middleware('throttle:6,1')->name('users.legacy-login');
        Route::post('users/{user}/transition-email', [LegacyTransitionController::class, 'assist'])
            ->middleware('throttle:6,1')->name('users.transition-email');
        Route::put('users/{user}/password', [UserController::class, 'password'])
            ->middleware('throttle:6,1')->name('users.password');
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');
    });

require __DIR__.'/auth.php';

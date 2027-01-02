<?php

use App\Http\Controllers\GalleryController;
use App\Http\Controllers\StudioController;
use App\Http\Middleware\RequireStudioPlan;
use App\Http\Middleware\SaveLocalProject;
use App\Services\BetaActivity;
use Illuminate\Support\Facades\Route;

Route::get('/', [GalleryController::class, 'index'])->middleware('throttle:60,1,gallery')->name('home');
Route::get('my-projects', [StudioController::class, 'localProjects'])->name('myProjects');
Route::get('my-projects/child-report', [StudioController::class, 'childReport'])->name('childReport');
Route::post('my-projects/{project}', [StudioController::class, 'openLocalProject'])->whereAlphaNumeric('project')->name('openLocalProject');
Route::get('my-projects/{project}/reference', [StudioController::class, 'localReference'])->whereAlphaNumeric('project')->name('localReference');
Route::get('the-first-100-orders', [GalleryController::class, 'article'])->middleware('throttle:60,1,gallery')->name('article');
Route::get('publications/day-14', [StudioController::class, 'rehearsal'])->middleware('throttle:60,1,gallery')->name('rehearsal');
Route::get('publications', [GalleryController::class, 'publications'])->middleware('throttle:60,1,gallery')->name('publications');
Route::get('publications/{document}.pdf', [GalleryController::class, 'publication'])
    ->whereIn('document', array_keys(BetaActivity::PUBLICATIONS))->middleware('throttle:30,1,publication')->name('publication');
Route::post('films/activity/{event}', [GalleryController::class, 'videoActivity'])
    ->whereIn('event', BetaActivity::VIDEO_ACTIONS)->middleware('throttle:60,1,video')->name('videoActivity');
Route::delete('studio/guest-data', [GalleryController::class, 'clearGuestData'])->middleware('throttle:20,1,clear')->name('studio.clearGuestData');
Route::get('examples/{example}.{format}', [GalleryController::class, 'download'])
    ->whereIn('format', ['pdf', 'yaml'])->middleware('throttle:30,1,downloads')->name('examples.download');

Route::prefix('studio')->middleware(['throttle:180,1,workspace', RequireStudioPlan::class, SaveLocalProject::class])->controller(StudioController::class)->group(function (): void {
    Route::get('/', '__invoke')->name('studio');
    Route::get('examples/{example}/schedule', 'exampleSchedule')->middleware('throttle:120,1,preview')->name('studio.exampleSchedule');
    Route::post('examples/{example}', 'startExample')->name('studio.startExample');
    Route::post('create/preview', 'previewPlan')->middleware('throttle:120,1,preview')->name('studio.previewPlan');
    Route::post('create', 'createPlan')->name('studio.createPlan');
    Route::get('blank.pdf', 'blankPdf')->middleware('throttle:30,1,downloads')->name('studio.blankPdf');
    Route::get('execution/archive/{date}', 'archiveMeeting')->middleware('throttle:120,1,preview')->name('studio.archiveMeeting');
    Route::get('execution/compare/{earlier}/{later}', 'compareMeetings')->middleware('throttle:120,1,preview')->name('studio.compareMeetings');
    Route::post('pdf/branded', 'pdf')->middleware('throttle:30,1,downloads')->name('studio.brandedPdf');
    Route::post('book/branded', 'pdf')->middleware('throttle:30,1,downloads')->name('studio.brandedBook');
    Route::get('pdf', 'pdf')->middleware('throttle:30,1,downloads')->name('studio.pdf');
    Route::patch('timeline/order', 'reorderPeriod')->name('studio.reorderPeriod');
    Route::patch('timeline/period', 'changePeriod')->name('studio.changePeriod');
    Route::patch('timeline', 'updateTimeline')->name('studio.updateTimeline');
    Route::patch('header', 'updateHeader')->name('studio.updateHeader');
    Route::post('roles', 'addRole')->name('studio.addRole');
    Route::delete('roles', 'removeRole')->name('studio.removeRole');
    Route::patch('roles', 'updateRoles')->name('studio.updateRoles');
    Route::patch('roles/order', 'reorderRole')->name('studio.reorderRole');
    Route::patch('objective/order', 'reorderObjective')->name('studio.reorderObjective');
    Route::post('objective', 'addObjective')->name('studio.addObjective');
    Route::delete('objective', 'removeObjective')->name('studio.removeObjective');
    Route::patch('objective', 'updateObjective')->name('studio.updateObjective');
    Route::patch('summary/order', 'reorderForecast')->name('studio.reorderForecast');
    Route::patch('summary/entries', 'changeForecast')->name('studio.changeForecast');
    Route::patch('summary', 'updateSummary')->name('studio.updateSummary');
    Route::patch('dashboard/order', 'reorderMetric')->name('studio.reorderMetric');
    Route::post('execution/recovery', 'recordRecovery')->name('studio.recordRecovery');
    Route::post('execution/escalations', 'recordEscalation')->name('studio.recordEscalation');
    Route::post('execution/decisions', 'recordDecision')->name('studio.recordDecision');
    Route::post('execution/reviews', 'recordReview')->name('studio.recordReview');
    Route::patch('execution', 'updateExecution')->name('studio.updateExecution');
    Route::patch('dashboard', 'updateDashboard')->name('studio.updateDashboard');
    Route::patch('risk/order', 'reorderRisk')->name('studio.reorderRisk');
    Route::post('risk', 'addRisk')->name('studio.addRisk');
    Route::delete('risk', 'removeRisk')->name('studio.removeRisk');
    Route::patch('risk', 'updateRisk')->name('studio.updateRisk');
    Route::patch('task/order', 'reorderTask')->name('studio.reorderTask');
    Route::post('task', 'addTask')->name('studio.addTask');
    Route::delete('task', 'removeTask')->name('studio.removeTask');
    Route::patch('task', 'updateTask')->name('studio.updateTask');
    Route::patch('progress', 'progress')->name('studio.progress');
    Route::post('undo', 'undo')->name('studio.undo');
    Route::post('redo', 'redo')->name('studio.redo');
    Route::post('updates/preview', 'updateProposal')->name('studio.previewUpdate');
    Route::post('updates/apply', 'updateProposal')->name('studio.applyUpdate');
    Route::get('yaml', 'exportYaml')->name('studio.exportYaml');
    Route::post('yaml', 'importYaml')->middleware('throttle:10,1,imports')->name('studio.importYaml');
    Route::post('draft/pdf', 'savedPdf')->middleware('throttle:30,1,downloads')->name('studio.savedPdf');
    Route::post('draft/restore', 'restoreDraft')->middleware('throttle:10,1,restore')->name('studio.restoreDraft');
    Route::delete('progress', 'reset')->name('studio.reset');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

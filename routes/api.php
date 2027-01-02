<?php

use App\Http\Controllers\GoalInterpretationController;
use App\Http\Controllers\GoalPlanController;
use App\Http\Controllers\PlanningAssessmentController;
use App\Http\Controllers\PlanningPreviewController;
use Illuminate\Support\Facades\Route;

Route::post('v1/planning/assess', PlanningAssessmentController::class)
    ->middleware('throttle:90,1,planning')
    ->name('planning.assess');

Route::post('v1/planning/preview', PlanningPreviewController::class)->middleware('throttle:15,1,planpreview')->name('planning.preview');

Route::post('v1/planning/draft', GoalPlanController::class)
    ->middleware('throttle:15,1,goaldraft')->name('planning.draft');

Route::post('v1/planning/interpret', GoalInterpretationController::class)
    ->middleware('throttle:15,1,goalinterpret')->name('planning.interpret');

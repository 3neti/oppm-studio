<?php

use App\Http\Controllers\PlanningAssessmentController;
use Illuminate\Support\Facades\Route;

Route::post('v1/planning/assess', PlanningAssessmentController::class)
    ->middleware('throttle:90,1,planning')
    ->name('planning.assess');

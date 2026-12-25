<?php

use App\Http\Controllers\Admin\InterviewSchedulingController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:verify_documents')->prefix('interview-scheduling')->name('interview-scheduling.')->group(function (): void {
    Route::get('/', [InterviewSchedulingController::class, 'index'])->name('index');
    Route::post('/{registration}/assign', [InterviewSchedulingController::class, 'assign'])->name('assign');
    Route::post('/swap', [InterviewSchedulingController::class, 'swap'])->name('swap');
    Route::post('/{registration}/publish', [InterviewSchedulingController::class, 'publish'])->name('publish');
    Route::post('/batches/{interviewBatch}/fill', [InterviewSchedulingController::class, 'fill'])->name('fill');
    Route::post('/batches/{interviewBatch}/publish', [InterviewSchedulingController::class, 'publishBatch'])->name('publish-batch');
    Route::post('/requests/{rescheduleRequest}/decide', [InterviewSchedulingController::class, 'decide'])->name('decide');
    Route::post('/periods/{admissionPeriod}/settings', [InterviewSchedulingController::class, 'settings'])->name('settings');
});

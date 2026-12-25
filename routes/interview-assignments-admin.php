<?php

use App\Http\Controllers\Admin\InterviewAssignmentController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:superadmin')->prefix('interview-assignments')->name('interview-assignments.')->group(function (): void {
    Route::get('/', [InterviewAssignmentController::class, 'index'])->name('index');
    Route::post('/', [InterviewAssignmentController::class, 'store'])->name('store');
    Route::put('/{assignment}', [InterviewAssignmentController::class, 'update'])->name('update');
});

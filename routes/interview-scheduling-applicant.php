<?php

use App\Http\Controllers\Applicant\InterviewRescheduleController;
use Illuminate\Support\Facades\Route;

Route::post('/jadwal/{registration}/reschedule', [InterviewRescheduleController::class, 'store'])->name('schedule.request');
Route::post('/jadwal/reschedule/{rescheduleRequest}/cancel', [InterviewRescheduleController::class, 'cancel'])->name('schedule.cancel');

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Heckler\Domains\Report\Http\Controllers\ReportController;
use RefactorCircus\Heckler\Domains\Report\ReportServiceProvider;
use RefactorCircus\Keen\Facades\Keen;

Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
Route::post('reports', [ReportController::class, 'store'])->name('reports.store')->middleware('throttle:'.ReportServiceProvider::SUBMIT_LIMITER);
Route::get('reports/{report:reference}', [ReportController::class, 'show'])->name('reports.show');
Route::patch('reports/{report:reference}/consent', [ReportController::class, 'consent'])->name('reports.consent');
Route::post('reports/{report:reference}/approve', [ReportController::class, 'approve'])->name('reports.approve');
Route::post('reports/{report:reference}/retry', [ReportController::class, 'retry'])->name('reports.retry');
Route::post('reports/{report:reference}/dismiss', [ReportController::class, 'dismiss'])->name('reports.dismiss');

// heckler.history.index, while heckler.keen.history.routes is on.
Keen::historyRoutes('heckler');

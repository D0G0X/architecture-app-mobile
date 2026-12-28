<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CrewController;
use App\Http\Controllers\CrewPaymentController;
use App\Http\Controllers\DocumentImportController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\MfaController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectResidentController;
use App\Http\Controllers\ResidentController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['data' => ['status' => 'ok'], 'message' => 'Operación realizada correctamente.', 'status' => 200]));
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
Route::post('/auth/mfa/verify', [AuthController::class, 'verifyMfa'])->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/notices', [\App\Http\Controllers\SiteNoticeController::class, 'index'])->middleware('role:architect');
    Route::post('/notices/device', [\App\Http\Controllers\SiteNoticeController::class, 'register'])->middleware(['role:architect','throttle:5,1']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/mfa/status', [MfaController::class, 'status']);
    Route::post('/auth/mfa/setup', [MfaController::class, 'setup']);
    Route::post('/auth/mfa/enable', [MfaController::class, 'enable']);
    Route::post('/auth/mfa/disable', [MfaController::class, 'disable']);

    Route::get('/backup', \App\Http\Controllers\BackupController::class)->middleware(['role:architect', 'throttle:3,1']);
    Route::get('/projects/{projectId}/crew-payments', [CrewPaymentController::class, 'index'])->whereUuid('projectId');
    Route::post('/projects/{projectId}/crew-payments', [CrewPaymentController::class, 'store'])
        ->whereUuid('projectId')->middleware('throttle:30,1');

    Route::get('/crew', [CrewController::class, 'index']);
    Route::get('/crew/{memberId}', [CrewController::class, 'show'])->whereUuid('memberId');
    Route::post('/crew', [CrewController::class, 'store'])->middleware('throttle:90,1');

    Route::get('/projects/assigned', [ProjectController::class, 'assigned'])->middleware('role:resident');
    Route::get('/projects/overview', [ProjectController::class, 'overview'])->middleware('role:architect');
    Route::get('/projects', [ProjectController::class, 'index'])->middleware('role:architect');
    Route::post('/projects', [ProjectController::class, 'store'])->middleware('role:architect');
    Route::put('/projects/{projectId}', [ProjectController::class, 'update'])->middleware('role:architect');
    Route::delete('/projects/{projectId}', [ProjectController::class, 'archive'])->middleware('role:architect');
    Route::patch('/projects/{projectId}/restore', [ProjectController::class, 'restore'])->middleware('role:architect');
    Route::get('/projects/{projectId}', [ProjectController::class, 'show'])->middleware('role:architect');

    Route::post('/residents', [ResidentController::class, 'store'])->middleware('role:architect');
    Route::get('/residents/available', [ResidentController::class, 'available'])->middleware('role:architect');
    Route::get('/residents', [ResidentController::class, 'index'])->middleware('role:architect');
    Route::get('/residents/{residentId}/activity', [ResidentController::class, 'activity'])->middleware('role:architect');
    Route::get('/residents/{residentId}', [ResidentController::class, 'show'])->middleware('role:architect');

    Route::put('/projects/{projectId}/resident', [ProjectResidentController::class, 'assign'])->middleware('role:architect');
    Route::delete('/projects/{projectId}/resident', [ProjectResidentController::class, 'remove'])->middleware('role:architect');

    Route::get('/projects/{projectId}/imports/{importId}', [DocumentImportController::class, 'show'])
        ->whereUuid(['projectId', 'importId']);
    Route::get('/projects/{projectId}/budget/source', [BudgetController::class, 'source'])->middleware('role:architect');
    Route::post('/projects/{projectId}/budget/preview', [BudgetController::class, 'preview'])->middleware(['role:architect', 'throttle:10,1']);
    Route::post('/projects/{projectId}/budget', [BudgetController::class, 'store'])->middleware('role:architect');
    Route::delete('/projects/{projectId}/budget', [BudgetController::class, 'destroy'])->middleware('role:architect');
    Route::get('/projects/{projectId}/budget/items/{budgetItemId}', [BudgetController::class, 'item']);

    Route::get('/projects/{projectId}/progress/summary', [ProgressController::class, 'summary']);
    Route::get('/projects/{projectId}/progress/budget-items', [ProgressController::class, 'budgetItems'])->middleware('role:architect,resident');
    Route::get('/projects/{projectId}/progress/filter-options', [ProgressController::class, 'filterOptions']);
    Route::get('/projects/{projectId}/progress/financial-summary', [ProgressController::class, 'financialSummary'])->middleware('role:architect');
    Route::post('/projects/{projectId}/progress', [ProgressController::class, 'store'])->middleware('role:architect,resident');
    Route::get('/projects/{projectId}/progress', [ProgressController::class, 'index']);
    Route::get('/projects/{projectId}/progress/{progressId}/history', [ProgressController::class, 'history']);
    Route::get('/projects/{projectId}/progress/{progressId}/photos/{photoId}', [ProgressController::class, 'photo']);
    Route::get('/projects/{projectId}/progress/{progressId}', [ProgressController::class, 'show']);
    Route::patch('/projects/{projectId}/progress/{progressId}', [ProgressController::class, 'update'])->middleware('role:architect,resident');
    Route::post('/projects/{projectId}/progress/{progressId}/rectifications', [ProgressController::class, 'rectify'])->middleware('role:architect,resident');
    Route::post('/projects/{projectId}/progress/{progressId}/review', [ProgressController::class, 'review'])->middleware('role:architect');
    Route::delete('/projects/{projectId}/progress/{progressId}', [ProgressController::class, 'deactivate'])->middleware('role:architect');

    Route::post('/projects/{projectId}/incidents', [IncidentController::class, 'store']);
    Route::get('/projects/{projectId}/incidents', [IncidentController::class, 'index']);
    Route::get('/projects/{projectId}/incidents/{incidentId}/photos/{photoId}', [IncidentController::class, 'photo']);
    Route::post('/projects/{projectId}/incidents/{incidentId}/review', [IncidentController::class, 'review'])->middleware('role:architect');

    Route::get('/projects/{projectId}/expenses/{expenseId}/receipts/{receiptId}', [ExpenseController::class, 'receipt'])
        ->whereUuid(['projectId', 'expenseId', 'receiptId']);
    Route::post('/projects/{projectId}/expenses/scan', [ExpenseController::class, 'scan'])->middleware('throttle:8,1');
    Route::post('/projects/{projectId}/expenses', [ExpenseController::class, 'store']);
    Route::get('/projects/{projectId}/expenses/prices', [ExpenseController::class, 'prices'])->whereUuid('projectId')->middleware('role:architect');
    Route::get('/projects/{projectId}/expenses/summary', [ExpenseController::class, 'summary'])->middleware('role:architect');
    Route::get('/projects/{projectId}/expenses', [ExpenseController::class, 'index']);
    Route::post('/projects/{projectId}/expenses/{expenseId}/review', [ExpenseController::class, 'review'])->middleware('role:architect');
});

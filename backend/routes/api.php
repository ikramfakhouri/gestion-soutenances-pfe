<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BinomeController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\DistributionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\EncadrantController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SalleController;
use App\Http\Controllers\FiliereController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\AnneeController;

// Auth Routes
Route::post('/login', [AuthController::class, 'login'])->name('login');

Route::middleware([])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Dashboard
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    // Students (Etudiants)
    Route::get('/students', [StudentController::class, 'index']);
    Route::post('/students', [StudentController::class, 'store']);
    Route::post('/students/import', [StudentController::class, 'import']);
    Route::post('/students/import-centralized', [StudentController::class, 'importCentralized']);
    Route::post('/students/import-only', [StudentController::class, 'importOnly']);
    Route::put('/students/{id}', [StudentController::class, 'update']);
    Route::delete('/students/{id}', [StudentController::class, 'destroy']);
    Route::post('/students/{id}/affecter', [StudentController::class, 'affecter']);
    Route::post('/students/auto-affecter', [StudentController::class, 'autoAffecter']);

    // Encadrants
    Route::get('/encadrants', [EncadrantController::class, 'index']);
    Route::post('/encadrants', [EncadrantController::class, 'store']);
    Route::post('/encadrants/import', [EncadrantController::class, 'import']);
    Route::put('/encadrants/{id}', [EncadrantController::class, 'update']);
    Route::delete('/encadrants/{id}', [EncadrantController::class, 'destroy']);

    // Salles
    Route::get('/salles', [SalleController::class, 'index']);
    Route::post('/salles', [SalleController::class, 'store']);
    Route::post('/salles/import', [SalleController::class, 'import']);

    // Années Universitaires
    Route::get('/annees',              [AnneeController::class, 'index']);
    Route::post('/annees',             [AnneeController::class, 'store']);
    Route::post('/annees/{id}/activer',[AnneeController::class, 'activer']);
    Route::get('/annees/{id}/stats',   [AnneeController::class, 'stats']);

});

// Routes de Planning (Temporairement Hors Auth pour Debug)
Route::get('/planning', [PlanningController::class, 'index']);
Route::post('/generer-planning', [PlanningController::class, 'generer']);
Route::get('/planning/audit', [PlanningController::class, 'audit']);

Route::middleware([])->group(function () {
    Route::get('/convocations', [PlanningController::class, 'convocations']);
    Route::get('/planning/conflicts', [DistributionController::class, 'getConflicts']);

    // PDF & Word Exports
    Route::get('/pdf/planning', [ExportController::class, 'downloadPlanningPdf']);
    Route::get('/pdf/affectations', [ExportController::class, 'downloadAffectationsPdf']);
    Route::get('/pdf/pv/{id}', [ExportController::class, 'downloadPVPdf']);
    
    Route::get('/word/planning', [ExportController::class, 'downloadPlanningWord']);
    Route::get('/word/affectations', [ExportController::class, 'downloadAffectationsWord']);
    Route::get('/word/pv/{id}', [ExportController::class, 'downloadPVWord']);
    Route::get('/zip/pvs', [ExportController::class, 'downloadAllPVsZip']);
    

    // Notifications
    Route::post('/notifications/send-all', [NotificationController::class, 'sendAllConvocations']);
    Route::post('/notifications/test-mail', [NotificationController::class, 'testConvocation']);
});
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StackController;
use App\Http\Controllers\Api\StackFolderGuideController;
use App\Http\Controllers\Api\StackRuleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\EnvironmentVariableController;
use App\Http\Controllers\Api\VersionController;
use App\Http\Controllers\Api\ValidationController;
use App\Http\Controllers\Api\DeploymentController;



// Read-only publik untuk referensi stack, aturan, dan panduan folder
Route::get('stacks', [StackController::class, 'index']);
Route::get('stacks/{stack}', [StackController::class, 'show']);
Route::get('stacks/{stack}/template', [StackController::class, 'template']);
Route::get('stacks/{stack}/rules', [StackRuleController::class, 'index']);
Route::get('stacks/{stack}/folder-guides', [StackFolderGuideController::class, 'index']);

// Endpoint admin terkunci autentikasi Sanctum + role admin
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::apiResource('stacks', StackController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('stacks.rules', StackRuleController::class)
        ->shallow()
        ->only(['store', 'update', 'destroy']);
    Route::apiResource('stacks.folder-guides', StackFolderGuideController::class)
        ->shallow()
        ->only(['store', 'update', 'destroy']);
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');


// Auth Controller
Route::prefix('auth')->group(function () {
    Route::get('/providers', [AuthController::class, 'providers']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->name('api.verification.verify');
    Route::post('/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1');
    Route::get('/google/redirect', [AuthController::class, 'googleRedirect']);
    Route::get('/google/callback', [AuthController::class, 'googleCallback']);
    Route::post('/google/exchange', [AuthController::class, 'googleExchange']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Route buat Application, Environment Variable, dan Versioning
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('applications', ApplicationController::class);
    Route::apiResource('applications.env-vars', EnvironmentVariableController::class)
        ->shallow()
        ->except(['show']);
    Route::apiResource('applications.versions', VersionController::class)
        ->shallow()
        ->only(['index', 'store', 'show']);
    // Validasi struktur folder hasil ekstrak ZIP
    Route::get('versions/{version}/validations', [ValidationController::class, 'show']);
    Route::post('versions/{version}/validate', [ValidationController::class, 'run']);
    // Generator skrip deploy, panduan, Dockerfile, database, & lifecycle deployment
    Route::get('applications/{application}/deploy-guide', [DeploymentController::class, 'guide']);
    Route::get('applications/{application}/deploy-script/download', [DeploymentController::class, 'downloadScript']);
    Route::get('applications/{application}/deploy-guide/download', [DeploymentController::class, 'downloadGuide']);
    Route::get('applications/{application}/dockerfile/download', [DeploymentController::class, 'downloadDockerfile']);
    Route::get('applications/{application}/database-status', [DeploymentController::class, 'databaseStatus']);
    Route::post('applications/{application}/provision-database', [DeploymentController::class, 'provisionDatabase']);
    Route::get('applications/{application}/deployments', [DeploymentController::class, 'index']);
    Route::post('applications/{application}/deployments', [DeploymentController::class, 'store']);
    Route::post('applications/{application}/deployments/stop', [DeploymentController::class, 'stop']);
    Route::post('applications/{application}/deployments/rollback', [DeploymentController::class, 'rollback']);
});

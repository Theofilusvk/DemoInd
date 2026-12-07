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



Route::apiResource('stacks.rules', StackRuleController::class)
    ->shallow()
    ->except(['show']);

Route::apiResource('stacks.folder-guides', StackFolderGuideController::class)
    //buat nyari pemilik stack nya
    ->shallow()

    ->except(['show']);


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// udh ambil semua get/post/put/delete
Route::get('stacks/{stack}/template', [StackController::class, 'template']);
Route::apiResource('stacks', StackController::class);


// Auth Controller
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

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
    // Generator skrip deploy, panduan, & lifecycle deployment
    Route::get('applications/{application}/deploy-guide', [DeploymentController::class, 'guide']);
    Route::get('applications/{application}/deploy-script/download', [DeploymentController::class, 'downloadScript']);
    Route::get('applications/{application}/deploy-guide/download', [DeploymentController::class, 'downloadGuide']);
    Route::get('applications/{application}/deployments', [DeploymentController::class, 'index']);
    Route::post('applications/{application}/deployments', [DeploymentController::class, 'store']);
    Route::post('applications/{application}/deployments/stop', [DeploymentController::class, 'stop']);
    Route::post('applications/{application}/deployments/rollback', [DeploymentController::class, 'rollback']);
});

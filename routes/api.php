<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\CashBookController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\DashboardController;

/*
|--------------------------------------------------------------------------
| API Routes — All prefixed with /api
|--------------------------------------------------------------------------
*/

// ========== PUBLIC ROUTES (No Auth) ==========
Route::prefix('auth')->group(function () {
    Route::post('login',   [AuthController::class, 'login']);
     Route::post('create-admin', [AuthController::class, 'createAdmin']);
});

// ========== PROTECTED ROUTES (JWT Required) ==========
Route::middleware('jwt.auth')->group(function () {

    // Auth
    Route::prefix('auth')->group(function () {
        Route::get('me',      [AuthController::class, 'me']);
        Route::post('refresh',[AuthController::class, 'refresh']);
        Route::post('logout', [AuthController::class, 'logout']);

       
    });

    // Dashboard
    Route::get('dashboard', [DashboardController::class, 'index']);

    // Employees
    Route::prefix('employees')->group(function () {
        Route::get('/',              [EmployeeController::class, 'index']);
        Route::get('/all',           [EmployeeController::class, 'all']);      // for dropdown
        Route::post('/',             [EmployeeController::class, 'store']);
        Route::get('/{id}',          [EmployeeController::class, 'show']);
        Route::post('/{id}',         [EmployeeController::class, 'update']);   // POST for file upload
        Route::delete('/{id}',       [EmployeeController::class, 'destroy']);
        Route::patch('/{id}/toggle-status', [EmployeeController::class, 'toggleStatus']);
    });

    // Projects
    Route::prefix('projects')->group(function () {
        Route::get('/',              [ProjectController::class, 'index']);
        Route::get('/all',           [ProjectController::class, 'all']);       // for dropdown
        Route::post('/',             [ProjectController::class, 'store']);
        Route::get('/{id}',          [ProjectController::class, 'show']);
        Route::put('/{id}',          [ProjectController::class, 'update']);
        Route::delete('/{id}',       [ProjectController::class, 'destroy']);
        Route::patch('/{id}/toggle-status', [ProjectController::class, 'toggleStatus']);
    });

    // Tasks
    Route::prefix('tasks')->group(function () {
        Route::get('/',              [TaskController::class, 'index']);
        Route::post('/',             [TaskController::class, 'store']);
        Route::get('/{id}',          [TaskController::class, 'show']);
        Route::put('/{id}',          [TaskController::class, 'update']);
        Route::delete('/{id}',       [TaskController::class, 'destroy']);
    });

    // Cash Books + Entries (nested)
    Route::prefix('cash-books')->group(function () {
        Route::get('/',                              [CashBookController::class, 'index']);
        Route::post('/',                             [CashBookController::class, 'store']);
        Route::get('/{id}',                          [CashBookController::class, 'show']);
        Route::delete('/{id}',                       [CashBookController::class, 'destroy']);

        // Entries inside a book
        Route::get('/{bookId}/entries',              [CashBookController::class, 'entries']);
        Route::post('/{bookId}/entries',             [CashBookController::class, 'addEntry']);
        Route::delete('/{bookId}/entries/{entryId}', [CashBookController::class, 'deleteEntry']);
    });

    // Invoices
    Route::prefix('invoices')->group(function () {
        Route::get('/',              [InvoiceController::class, 'index']);
        Route::post('/',             [InvoiceController::class, 'store']);
        Route::get('/{id}',          [InvoiceController::class, 'show']);
        Route::patch('/{id}/status', [InvoiceController::class, 'updateStatus']);
        Route::delete('/{id}',       [InvoiceController::class, 'destroy']);
    });

    // Profile
    Route::prefix('profile')->group(function () {
        Route::get('/',                  [ProfileController::class, 'show']);
        Route::post('/',                 [ProfileController::class, 'update']);   // POST for file upload
        Route::put('/change-password',   [ProfileController::class, 'changePassword']);
    });
});

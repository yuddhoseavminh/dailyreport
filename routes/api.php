<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\LookupController;
use App\Http\Controllers\Api\ProductCatalogController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ReportAttachmentController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReportItemController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SalesReportController;
use App\Http\Controllers\Api\SummaryController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\TelegramController;
use App\Http\Controllers\Api\UserController;
use App\Support\Permissions as P;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::put('auth/profile', [AuthController::class, 'updateProfile']);

    Route::get('lookups', LookupController::class);
    Route::get('dashboard', DashboardController::class);

    // Reports — authorization per report is enforced by ReportPolicy.
    Route::get('report-items', [ReportItemController::class, 'index']);
    Route::get('report-items/export', [ReportItemController::class, 'export']);
    Route::get('summaries/daily', [SummaryController::class, 'daily']);
    Route::get('summaries/monthly', [SummaryController::class, 'monthly']);
    Route::get('summaries/{type}/export', [SummaryController::class, 'export']);

    Route::middleware(['permission:'.P::REPORTS_VIEW, 'permission:'.P::REPORTS_EXPORT])
        ->get('sales-reports/export', [SalesReportController::class, 'export']);
    Route::middleware('permission:'.P::REPORTS_VIEW)->get('sales-reports', [SalesReportController::class, 'index']);
    Route::middleware('permission:'.P::REPORTS_CREATE)->group(function () {
        Route::post('sales-reports', [SalesReportController::class, 'store']);
        Route::put('sales-reports/{salesReport}', [SalesReportController::class, 'update']);
    });

    Route::apiResource('reports', ReportController::class);
    Route::prefix('reports/{report}')->group(function () {
        Route::post('submit', [ReportController::class, 'submit']);
        Route::post('start-review', [ReportController::class, 'startReview']);
        Route::post('approve', [ReportController::class, 'approve']);
        Route::post('reject', [ReportController::class, 'reject']);
        Route::post('request-correction', [ReportController::class, 'requestCorrection']);
        Route::post('attachments', [ReportAttachmentController::class, 'store']);
        Route::get('attachments/{attachment}', [ReportAttachmentController::class, 'show']);
        Route::delete('attachments/{attachment}', [ReportAttachmentController::class, 'destroy']);
    });

    Route::middleware('permission:'.P::BRANCHES_MANAGE.','.P::USERS_MANAGE.','.P::TELEGRAM_MANAGE)
        ->get('branches', [BranchController::class, 'index']);
    Route::middleware('permission:'.P::BRANCHES_MANAGE)->group(function () {
        Route::post('branches', [BranchController::class, 'store']);
        Route::put('branches/{branch}', [BranchController::class, 'update']);
        Route::delete('branches/{branch}', [BranchController::class, 'destroy']);
    });

    Route::middleware('permission:'.P::BRANDS_MANAGE.','.P::BRANCHES_MANAGE.','.P::PRODUCTS_MANAGE)
        ->get('brands', [BrandController::class, 'index']);
    Route::middleware('permission:'.P::BRANDS_MANAGE)->group(function () {
        Route::post('brands', [BrandController::class, 'store']);
        Route::put('brands/{brand}', [BrandController::class, 'update']);
        Route::delete('brands/{brand}', [BrandController::class, 'destroy']);
    });

    Route::middleware('permission:'.P::PRODUCTS_MANAGE)->group(function () {
        Route::get('products/import-template', [ProductController::class, 'importTemplate']);
        Route::post('products/import', [ProductController::class, 'import'])->middleware('throttle:10,1');
        Route::apiResource('products', ProductController::class)->except('show');
        Route::get('product-categories', [ProductCatalogController::class, 'categories']);
        Route::post('product-categories', [ProductCatalogController::class, 'storeCategory']);
        Route::put('product-categories/{category}', [ProductCatalogController::class, 'updateCategory']);
        Route::delete('product-categories/{category}', [ProductCatalogController::class, 'destroyCategory']);
        Route::get('product-units', [ProductCatalogController::class, 'units']);
        Route::post('product-units', [ProductCatalogController::class, 'storeUnit']);
        Route::put('product-units/{unit}', [ProductCatalogController::class, 'updateUnit']);
        Route::delete('product-units/{unit}', [ProductCatalogController::class, 'destroyUnit']);
    });

    Route::middleware('permission:'.P::USERS_MANAGE)->group(function () {
        Route::apiResource('users', UserController::class)->except('show');
        Route::get('roles', [RoleController::class, 'index']);
        Route::put('roles/{role}', [RoleController::class, 'update']);
    });

    Route::middleware('permission:'.P::TELEGRAM_MANAGE)->prefix('telegram')->group(function () {
        Route::get('status', [TelegramController::class, 'status']);
        Route::put('token', [TelegramController::class, 'updateToken'])->middleware('throttle:10,1');
        Route::delete('token', [TelegramController::class, 'removeToken']);
        Route::get('groups', [TelegramController::class, 'groups']);
        Route::post('groups', [TelegramController::class, 'storeGroup']);
        Route::put('groups/{group}', [TelegramController::class, 'updateGroup']);
        Route::delete('groups/{group}', [TelegramController::class, 'destroyGroup']);
        Route::post('groups/{group}/test', [TelegramController::class, 'testGroup'])->middleware('throttle:10,1');
        Route::get('logs', [TelegramController::class, 'logs']);
        Route::post('logs/{log}/retry', [TelegramController::class, 'retry']);
        Route::post('send', [TelegramController::class, 'send'])->middleware('throttle:10,1');
    });

    Route::middleware('permission:'.P::SETTINGS_MANAGE)->group(function () {
        Route::get('settings', [SystemController::class, 'settings']);
        Route::put('settings', [SystemController::class, 'updateSettings']);
        Route::put('schedules/{schedule}', [SystemController::class, 'updateSchedule']);
    });

    Route::middleware('permission:'.P::AUDIT_VIEW)->get('audit-logs', [SystemController::class, 'auditLogs']);
});

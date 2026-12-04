<?php

use App\Http\Controllers\Api\AssignedSiteController;
use App\Http\Controllers\Api\AuditTemplateController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CheckpointController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\CustomerEquipmentController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\InspectionVerificationController;
use App\Http\Controllers\Api\MobileInspectionController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PortalAuthController;
use App\Http\Controllers\Api\PortalDashboardController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\StateController;
use App\Http\Controllers\Api\StaticPageController;
use App\Http\Controllers\Api\SupportController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [PortalAuthController::class, 'login']);
Route::get('states', [StateController::class, 'index']);
Route::get('static-pages', [StaticPageController::class, 'index']);
Route::get('static-pages/{slug}', [StaticPageController::class, 'show']);
Route::get('inspection-verification/{token}', InspectionVerificationController::class);

Route::middleware('api.token')->group(function (): void {
    Route::post('auth/logout', [PortalAuthController::class, 'logout']);
    Route::get('me', [PortalAuthController::class, 'me']);
    Route::get('dashboard', PortalDashboardController::class);
    Route::get('support', SupportController::class);
    Route::get('equipment-audit-types', AuditTemplateController::class);
    Route::get('inspections/today-count', [MobileInspectionController::class, 'todayCount']);
    Route::get('inspections/assigned', [MobileInspectionController::class, 'index']);
    Route::get('inspections/completed', [MobileInspectionController::class, 'history']);
    Route::post('inspections/{inspection}/start', [MobileInspectionController::class, 'start']);
    Route::post('inspections/{inspection}/complete', [MobileInspectionController::class, 'complete']);
    Route::get('assigned-sites', [MobileInspectionController::class, 'index']);
    Route::get('assigned-sites/{inspection}', [MobileInspectionController::class, 'show']);
    Route::get('history', [MobileInspectionController::class, 'history']);
    Route::get('my-sites', [AssignedSiteController::class, 'mySites']);
    Route::get('my-sites/{site}', [AssignedSiteController::class, 'mySite']);
    Route::get('sites/assigned', [AssignedSiteController::class, 'index']);
    Route::get('sites/{site}', [AssignedSiteController::class, 'show']);
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::get('notifications/{notification}', [NotificationController::class, 'show']);
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::patch('inspections/{inspection}/status', [InspectionController::class, 'updateStatus']);
    Route::prefix('customer')->group(function (): void {
        Route::get('equipment', [CustomerEquipmentController::class, 'index']);
        Route::get('equipment/{equipment}', [CustomerEquipmentController::class, 'show']);
        Route::get('equipment/{equipment}/reports', [CustomerEquipmentController::class, 'reports']);
        Route::get('reports/{report}', [CustomerEquipmentController::class, 'report']);
    });
});

Route::prefix('admin')->group(function (): void {
    Route::prefix('auth')->controller(AuthController::class)->group(function (): void {
        Route::post('signup', 'signup');
        Route::post('login', 'login');
        Route::post('forgot-password', 'forgotPassword');
        Route::post('password/verify-otp', 'verifyPasswordOtp');
        Route::post('password/resend-otp', 'resendPasswordOtp');
        Route::post('password/reset', 'resetPassword');
        Route::post('email-login', 'emailLogin');
        Route::post('email-login/verify-otp', 'verifyEmailLoginOtp');
        Route::post('email-login/resend-otp', 'resendEmailLoginOtp');
    });

    Route::get('dashboard/counts', PortalDashboardController::class)->middleware('api.token');

    Route::middleware('api.token')->group(function (): void {
        Route::get('profile', [ProfileController::class, 'show']);
        Route::match(['put', 'patch'], 'profile', [ProfileController::class, 'update']);
        Route::match(['put', 'patch'], 'preferences', [ProfileController::class, 'updatePreferences']);
        Route::match(['put', 'patch'], 'password', [ProfileController::class, 'updatePassword']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('checkpoints/search', [CheckpointController::class, 'search']);
        Route::apiResource('checkpoints', CheckpointController::class);

        Route::get('customers/search', [CustomerController::class, 'search']);
        Route::get('customers/{customer}/sites', [CustomerController::class, 'sites']);
        Route::apiResource('customers', CustomerController::class);

        Route::get('sites/search', [SiteController::class, 'search']);
        Route::patch('sites/{site}/status', [SiteController::class, 'updateStatus']);
        Route::apiResource('sites', SiteController::class);

        Route::get('equipment/{equipment}/certificates', [EquipmentController::class, 'certificates']);
        Route::apiResource('equipment', EquipmentController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

        Route::get('staff/search', [StaffController::class, 'search']);
        Route::apiResource('staff', StaffController::class);

        Route::post('inspections/assign', [InspectionController::class, 'store']);
        Route::get('equipment/{equipment}/inspection-history', [InspectionController::class, 'history']);
        Route::get('inspections/{inspection}', [InspectionController::class, 'show']);
        Route::patch('inspections/{inspection}/reschedule', [InspectionController::class, 'reschedule']);
        Route::get('inspection-reports', [InspectionController::class, 'reports']);
        Route::get('inspection-reports/{inspection}', [InspectionController::class, 'report']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::get('notifications/{notification}', [NotificationController::class, 'show']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead']);
    });
});

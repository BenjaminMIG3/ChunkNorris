<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Admin\StatsAdminController;
use App\Http\Controllers\Api\Admin\UserAdminController;
use App\Http\Controllers\Api\Auth\EmailVerificationController;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\ResetPasswordController;
use App\Http\Controllers\Api\BillingProfileController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\CreditController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::post('/webhooks/stripe', StripeWebhookController::class);

Route::middleware('throttle:auth')->group(function (): void {
    Route::post('/register', RegisterController::class);
    Route::post('/login', LoginController::class);
    Route::post('/forgot-password', ForgotPasswordController::class);
    Route::post('/reset-password', ResetPasswordController::class);
});

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:auth'])
    ->name('verification.verify');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', LogoutController::class);
    Route::get('/user', [UserController::class, 'show']);
    Route::patch('/user', [UserController::class, 'update']);
    Route::put('/user/password', [UserController::class, 'updatePassword']);
    Route::get('/user/billing-profile', [BillingProfileController::class, 'show']);
    Route::put('/user/billing-profile', [BillingProfileController::class, 'update']);
    Route::get('/company', [CompanyController::class, 'show']);
    Route::put('/company', [CompanyController::class, 'update']);

    Route::post('/email/verification-notification', [EmailVerificationController::class, 'notice'])
        ->middleware('throttle:auth');

    Route::get('/documents', [DocumentController::class, 'index']);
    Route::post('/documents', [DocumentController::class, 'store']);
    Route::get('/documents/{document}', [DocumentController::class, 'show']);
    Route::patch('/documents/{document}', [DocumentController::class, 'update']);
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
    Route::get('/documents/{document}/download', [DocumentController::class, 'download']);

    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store']);
    Route::get('/conversations/{conversation}/messages', [ConversationController::class, 'messages']);
    Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'storeMessage']);

    Route::get('/credits', [CreditController::class, 'show']);
    Route::get('/credits/products', [CreditController::class, 'products']);
    Route::post('/credits/checkout', [CreditController::class, 'checkout']);
    Route::post('/credits/payments/{payment}/cancel', [CreditController::class, 'cancelCheckout']);
    Route::post('/credits/payments/{payment}/confirm', [CreditController::class, 'confirmCheckout']);
    Route::post('/credits/purchase-simulated', [CreditController::class, 'purchaseSimulated']);

    Route::get('/invoices', [InvoiceController::class, 'index']);
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'downloadPdf']);
    Route::get('/invoices/{invoice}/xml', [InvoiceController::class, 'downloadXml']);

    Route::get('/admin/users', [UserAdminController::class, 'index']);
    Route::patch('/admin/users/{user}/role', [UserAdminController::class, 'updateRole']);
    Route::post('/admin/users/{user}/disable', [UserAdminController::class, 'disable']);
    Route::delete('/admin/users/{user}', [UserAdminController::class, 'destroy']);
    Route::get('/admin/stats', StatsAdminController::class);
});

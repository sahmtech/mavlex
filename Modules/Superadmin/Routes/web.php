<?php

// use App\Http\Controllers\BusinessController;
// use App\Http\Controllers\Modules;
// use Illuminate\Support\Facades\Route;

Route::get('/pricing', [Modules\Superadmin\Http\Controllers\PricingController::class, 'index'])->name('pricing');
Route::get('/package-duration-update', [Modules\Superadmin\Http\Controllers\PricingController::class, 'package_duration_update'])->name('package_duration_update');

// The conversations are open to the support team too; the rest of these pages to the superadmin only
Route::middleware('web', 'auth', 'language', 'AdminSidebarMenu', 'supportAgent')->prefix('superadmin')->group(function () {
    Route::get('/support-tickets', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'index'])->name('superadmin.support-tickets');
    Route::get('/support-tickets/create', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'create'])->name('superadmin.support-tickets.create');
    Route::post('/support-tickets', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'store'])->name('superadmin.support-tickets.store');
    Route::get('/support-tickets/attachments/{id}', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'download'])->name('superadmin.support-tickets.attachment')->whereNumber('id');
    Route::get('/support-tickets/{id}', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'show'])->name('superadmin.support-tickets.show')->whereNumber('id');
    Route::post('/support-tickets/{id}/reply', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'reply'])->name('superadmin.support-tickets.reply')->whereNumber('id');
    Route::post('/support-tickets/{id}/status', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'updateStatus'])->name('superadmin.support-tickets.status')->whereNumber('id');
    Route::post('/support-tickets/{id}/department', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'updateTicketDepartment'])->name('superadmin.support-tickets.department')->whereNumber('id');
});

Route::middleware('web', 'auth', 'language', 'AdminSidebarMenu', 'superadmin')->prefix('superadmin')->group(function () {
    Route::get('/install', [Modules\Superadmin\Http\Controllers\InstallController::class, 'index']);
    Route::post('/install', [Modules\Superadmin\Http\Controllers\InstallController::class, 'install']);
    Route::get('/install/update', [Modules\Superadmin\Http\Controllers\InstallController::class, 'update']);
    Route::get('/install/uninstall', [Modules\Superadmin\Http\Controllers\InstallController::class, 'uninstall']);
    Route::post('/install/update', [Modules\Superadmin\Http\Controllers\InstallController::class, 'updateExecute']);

    Route::get('/', [Modules\Superadmin\Http\Controllers\SuperadminController::class, 'index']);
    Route::get('/stats', [Modules\Superadmin\Http\Controllers\SuperadminController::class, 'stats']);

    Route::get('/{business_id}/toggle-active/{is_active}', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'toggleActive']);

    Route::get('/users/{business_id}', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'usersList']);
    Route::post('/update-password', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'updatePassword']);

    Route::resource('/business', Modules\Superadmin\Http\Controllers\BusinessController::class);
    Route::get('/business/{id}/destroy', [Modules\Superadmin\Http\Controllers\BusinessController::class, 'destroy']);

    Route::resource('/packages', 'Modules\Superadmin\Http\Controllers\PackagesController');
    Route::get('/packages/{id}/destroy', [Modules\Superadmin\Http\Controllers\PackagesController::class, 'destroy']);

    Route::resource('/coupons', 'Modules\Superadmin\Http\Controllers\CouponController');
    Route::get('/coupons/{id}/destroy', [Modules\Superadmin\Http\Controllers\CouponController::class, 'destroy']);
    
    Route::get('/settings', [Modules\Superadmin\Http\Controllers\SuperadminSettingsController::class, 'edit']);
    Route::put('/settings', [Modules\Superadmin\Http\Controllers\SuperadminSettingsController::class, 'update']);
    Route::get('/support-tickets/departments', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'departments'])->name('superadmin.support-tickets.departments');
    Route::post('/support-tickets/departments', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'storeDepartment'])->name('superadmin.support-tickets.departments.store');
    Route::post('/support-tickets/departments/{id}', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'updateDepartment'])->name('superadmin.support-tickets.departments.update');
    Route::post('/support-tickets/departments/{id}/delete', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'destroyDepartment'])->name('superadmin.support-tickets.departments.destroy');
    Route::get('/support-tickets/assign', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'assign'])->name('superadmin.support-tickets.assign');
    Route::post('/support-tickets/assign', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'saveAssign'])->name('superadmin.support-tickets.assign.save');
    Route::post('/support-tickets/agents', [Modules\Superadmin\Http\Controllers\SupportTicketController::class, 'saveAgents'])->name('superadmin.support-tickets.agents.save');
    Route::get('/cashier-devices', [Modules\Superadmin\Http\Controllers\CashierDeviceController::class, 'index'])->name('superadmin.cashier-devices');
    Route::post('/cashier-devices/limit/{business_id}', [Modules\Superadmin\Http\Controllers\CashierDeviceController::class, 'updateLimit'])->name('superadmin.cashier-devices.limit');
    Route::post('/cashier-devices/{id}/block', [Modules\Superadmin\Http\Controllers\CashierDeviceController::class, 'toggleBlock'])->name('superadmin.cashier-devices.block');
    Route::get('/cashier-errors', [Modules\Superadmin\Http\Controllers\CashierErrorController::class, 'index'])->name('superadmin.cashier-errors');
    Route::post('/cashier-errors/{id}/toggle', [Modules\Superadmin\Http\Controllers\CashierErrorController::class, 'toggle'])->name('superadmin.cashier-errors.toggle');
    Route::get('/zatca-log', [Modules\Superadmin\Http\Controllers\ZatcaSyncLogController::class, 'index'])->name('superadmin.zatca-log');
    Route::get('/sessions', [Modules\Superadmin\Http\Controllers\SessionManagementController::class, 'index'])->name('superadmin.sessions');
    Route::get('/sessions/stats', [Modules\Superadmin\Http\Controllers\SessionManagementController::class, 'stats'])->name('superadmin.sessions.stats');
    Route::post('/sessions/act', [Modules\Superadmin\Http\Controllers\SessionManagementController::class, 'act'])->name('superadmin.sessions.act');
    Route::get('/locked-users', [Modules\Superadmin\Http\Controllers\LoginSecurityController::class, 'index'])->name('superadmin.locked-users');
    Route::post('/locked-users/{id}/unlock', [Modules\Superadmin\Http\Controllers\LoginSecurityController::class, 'unlock'])->name('superadmin.locked-users.unlock');
    Route::post('/login-security/sync-disposable-emails', [Modules\Superadmin\Http\Controllers\LoginSecurityController::class, 'syncDisposableEmails'])->name('superadmin.login-security.sync');
    Route::get('/edit-subscription/{id}', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'editSubscription']);
    Route::post('/update-subscription', [Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController::class, 'updateSubscription']);
    Route::resource('/superadmin-subscription', 'Modules\Superadmin\Http\Controllers\SuperadminSubscriptionsController');

    Route::get('/communicator', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'index']);
    Route::post('/communicator/send', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'send']);
    Route::get('/communicator/get-history', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'getHistory']);
    Route::get('/communicator/{id}/viewers', [Modules\Superadmin\Http\Controllers\CommunicatorController::class, 'viewers']);

    Route::resource('/frontend-pages', 'Modules\Superadmin\Http\Controllers\PageController');
});

Route::middleware('web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu')->group(function () {
    //Routes related to paypal checkout
    Route::post('/paypal-express-checkout', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'paypalExpressCheckout'])->name('paypalExpressCheckout');

    Route::post('/capture-paypal-order', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'capturePaypalOrder'])->name('capturePaypalOrder');


    Route::get('/subscription/post-flutterwave-payment', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'postFlutterwavePaymentCallback']);

    Route::post('/subscription/pay-stack', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'getRedirectToPaystack']);
    Route::get('/subscription/post-payment-pay-stack-callback', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'postPaymentPaystackCallback']);

    //Routes related to pesapal checkout
    Route::get('/subscription/{package_id}/pesapal-callback', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pesapalCallback'])->name('pesapalCallback');

    Route::get('/subscription/{package_id}/pay', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay']);
    Route::any('/subscription/{package_id?}/confirm', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'confirm'])->name('subscription-confirm');
    Route::get('/all-subscriptions', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'allSubscriptions']);

    Route::get('/subscription/{package_id}/register-pay', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'registerPay'])->name('register-pay');

    Route::resource('/subscription', 'Modules\Superadmin\Http\Controllers\SubscriptionController');

    Route::get('/subscription/{subcription_id}/force-active', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'forceActive'])->name('force-active');
    Route::get('/myfatoorah-callback', [Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'myfatoorahcallback'])->name('myfatoorah_callback');

});

Route::get('/page/{slug}', [Modules\Superadmin\Http\Controllers\PageController::class, 'showPage'])->name('frontend-pages');

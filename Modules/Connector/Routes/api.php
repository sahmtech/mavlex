<?php

use Illuminate\Support\Facades\Route;

Route::middleware('auth:api', 'timezone', \App\Http\Middleware\CheckCashierDevice::class)->prefix('connector/api')->group(function () {
    Route::post('cashier-device/link', [Modules\Connector\Http\Controllers\Api\CashierDeviceController::class, 'link']);
    Route::post('cashier-device/register-existing', [Modules\Connector\Http\Controllers\Api\CashierDeviceController::class, 'registerExisting']);
    Route::post('cashier-device/status', [Modules\Connector\Http\Controllers\Api\CashierDeviceController::class, 'status']);
    Route::post('cashier-errors', [Modules\Connector\Http\Controllers\Api\CashierErrorController::class, 'store'])->middleware('throttle:30,1');
    Route::post('cashier-backup/key', [Modules\Connector\Http\Controllers\Api\CashierBackupController::class, 'key']);
    Route::post('cashier-backup/check', [Modules\Connector\Http\Controllers\Api\CashierBackupController::class, 'check']);

    Route::resource('business-location', Modules\Connector\Http\Controllers\Api\BusinessLocationController::class)->only('index', 'show');

    Route::resource('contactapi', Modules\Connector\Http\Controllers\Api\ContactController::class)->only('index', 'show', 'store', 'update');

    Route::post('contactapi-payment', [Modules\Connector\Http\Controllers\Api\ContactController::class, 'contactPay']);

    Route::resource('unit', Modules\Connector\Http\Controllers\Api\UnitController::class)->only('index', 'show');

    Route::resource('taxonomy', 'Modules\Connector\Http\Controllers\Api\CategoryController')->only('index', 'show');

    Route::resource('brand', Modules\Connector\Http\Controllers\Api\BrandController::class)->only('index', 'show');

    Route::resource('product', Modules\Connector\Http\Controllers\Api\ProductController::class)->only('index', 'show');

    Route::get('selling-price-group', [Modules\Connector\Http\Controllers\Api\ProductController::class, 'getSellingPriceGroup']);

    Route::get('variation/{id?}', [Modules\Connector\Http\Controllers\Api\ProductController::class, 'listVariations']);

    Route::resource('tax', 'Modules\Connector\Http\Controllers\Api\TaxController')->only('index', 'show');

    Route::resource('table', Modules\Connector\Http\Controllers\Api\TableController::class)->only('index', 'show');

    Route::get('socket-token', [Modules\Connector\Http\Controllers\Api\SocketController::class, 'token']);

    Route::get('academy', [Modules\Connector\Http\Controllers\Api\AcademyController::class, 'index']);

    Route::prefix('support')->controller(Modules\Connector\Http\Controllers\Api\SupportTicketController::class)->group(function () {
        Route::get('departments', 'departments');
        Route::get('unread', 'unread');
        Route::get('tickets', 'index');
        Route::post('tickets', 'store');
        Route::get('tickets/{id}', 'show')->whereNumber('id');
        Route::post('tickets/{id}/messages', 'reply')->whereNumber('id');
        Route::post('tickets/{id}/read', 'read')->whereNumber('id');
        Route::post('tickets/{id}/close', 'close')->whereNumber('id');
        Route::get('attachments/{id}', 'download')->whereNumber('id');
    });

    Route::prefix('table-orders')->controller(Modules\Connector\Http\Controllers\Api\TableOrderController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::post('{id}/lines', 'addLines')->whereNumber('id');
        Route::delete('{id}/lines/{line}', 'removeLine')->whereNumber('id')->whereUuid('line');
        Route::post('{id}/take', 'take')->whereNumber('id');
        Route::post('{id}/checkout', 'startCheckout')->whereNumber('id');
        Route::delete('{id}/checkout', 'stopCheckout')->whereNumber('id');
        Route::post('{id}/close', 'close')->whereNumber('id');
        Route::post('{id}/cancel', 'cancel')->whereNumber('id');
    });

    Route::get('user/loggedin', [Modules\Connector\Http\Controllers\Api\UserController::class, 'loggedin']);
    Route::post('verify-manager-pin', [Modules\Connector\Http\Controllers\Api\UserController::class, 'verifyManagerPin']);
    Route::post('verify-cashier-pin', [Modules\Connector\Http\Controllers\Api\UserController::class, 'verifyCashierPin']);
    Route::post('user-registration', [Modules\Connector\Http\Controllers\Api\UserController::class, 'registerUser']);
    Route::resource('user', Modules\Connector\Http\Controllers\Api\UserController::class)->only('index', 'show');

    Route::resource('types-of-service', Modules\Connector\Http\Controllers\Api\TypesOfServiceController::class)->only('index', 'show');

    Route::get('payment-accounts', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getPaymentAccounts']);

    Route::get('payment-methods', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getPaymentMethods']);

    Route::resource('sell', Modules\Connector\Http\Controllers\Api\SellController::class)->only('index', 'store', 'show', 'update', 'destroy');

    Route::post('sell-return', [Modules\Connector\Http\Controllers\Api\SellController::class, 'addSellReturn']);

    Route::get('list-sell-return', [Modules\Connector\Http\Controllers\Api\SellController::class, 'listSellReturn']);

    Route::post('update-shipping-status', [Modules\Connector\Http\Controllers\Api\SellController::class, 'updateSellShippingStatus']);

    Route::resource('expense', Modules\Connector\Http\Controllers\Api\ExpenseController::class)->only('index', 'store', 'show', 'update');
    Route::get('expense-refund', [Modules\Connector\Http\Controllers\Api\ExpenseController::class, 'listExpenseRefund']);

    Route::get('expense-categories', [Modules\Connector\Http\Controllers\Api\ExpenseController::class, 'listExpenseCategories']);

    Route::post('cash-register/{id}', [Modules\Connector\Http\Controllers\Api\CashRegisterController::class,'update']);
    Route::resource('cash-register', Modules\Connector\Http\Controllers\Api\CashRegisterController::class)->only('index', 'store', 'show');

    // Route::resource('cash-register', Modules\Connector\Http\Controllers\Api\CashRegisterController::class)->only('index', 'store', 'show', 'update');

    Route::get('business-details', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getBusinessDetails']);

    Route::get('profit-loss-report', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getProfitLoss']);

    Route::get('product-stock-report', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getProductStock']);
    Route::get('notifications', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getNotifications']);

    Route::get('active-subscription', [Modules\Connector\Http\Controllers\Api\SuperadminController::class, 'getActiveSubscription']);
    Route::get('packages', [Modules\Connector\Http\Controllers\Api\SuperadminController::class, 'getPackages']);

    Route::get('get-attendance/{user_id}', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'getAttendance']);
    Route::post('clock-in', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'clockin']);
    Route::post('clock-out', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'clockout']);
    Route::get('holidays', [Modules\Connector\Http\Controllers\Api\AttendanceController::class, 'getHolidays']);
    Route::post('update-password', [Modules\Connector\Http\Controllers\Api\UserController::class, 'updatePassword']);
    Route::post('forget-password', [Modules\Connector\Http\Controllers\Api\UserController::class, 'forgetPassword']);
    Route::get('get-location', [Modules\Connector\Http\Controllers\Api\CommonResourceController::class, 'getLocation']);

    Route::get('new_product', [Modules\Connector\Http\Controllers\Api\ProductSellController::class, 'newProduct'])->name('new_product');
    Route::get('new_sell', [Modules\Connector\Http\Controllers\Api\ProductSellController::class, 'newSell'])->name('new_sell');
    Route::get('new_contactapi', [Modules\Connector\Http\Controllers\Api\ProductSellController::class, 'newContactApi'])->name('new_contactapi');
});

Route::middleware('auth:api', 'timezone')->prefix('connector/api/crm')->group(function () {
    Route::resource('follow-ups', 'Modules\Connector\Http\Controllers\Api\Crm\FollowUpController')->only('index', 'store', 'show', 'update');

    Route::get('follow-up-resources', [Modules\Connector\Http\Controllers\Api\Crm\FollowUpController::class, 'getFollowUpResources']);

    Route::get('leads', [Modules\Connector\Http\Controllers\Api\Crm\FollowUpController::class, 'getLeads']);

    Route::post('call-logs', [Modules\Connector\Http\Controllers\Api\Crm\CallLogsController::class, 'saveCallLogs']);
});

Route::middleware('auth:api', 'timezone')->prefix('connector/api')->group(function () {
    Route::get('field-force', [Modules\Connector\Http\Controllers\Api\FieldForce\FieldForceController::class, 'index']);
    Route::post('field-force/create', [Modules\Connector\Http\Controllers\Api\FieldForce\FieldForceController::class, 'store']);
    Route::post('field-force/update-visit-status/{id}', [Modules\Connector\Http\Controllers\Api\FieldForce\FieldForceController::class, 'updateStatus']);
});

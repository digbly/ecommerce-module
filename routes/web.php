<?php

use Digbly\Core\Admin\Http\Middleware\RequireAdminPermission;
use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Enums\Permission;
use Modules\Ecommerce\Http\Controllers\CategoryController;
use Modules\Ecommerce\Http\Controllers\CouponController;
use Modules\Ecommerce\Http\Controllers\OrderController;
use Modules\Ecommerce\Http\Controllers\PaymentMethodController;
use Modules\Ecommerce\Http\Controllers\ProductController;
use Modules\Ecommerce\Http\Controllers\SettingsController;

$can = fn (Permission $permission): string => RequireAdminPermission::class.':'.$permission->value;

Route::middleware(['auth:web'])
    ->prefix(config('app.admin_prefix', 'admin').'/ecommerce')
    ->name('admin.ecommerce.')
    ->group(function () use ($can) {
        $resources = [
            'products' => [ProductController::class, 'product', 'Products'],
            'categories' => [CategoryController::class, 'category', 'Categories'],
            'coupons' => [CouponController::class, 'coupon', 'Coupons'],
            'payment-methods' => [PaymentMethodController::class, 'method', 'PaymentMethods'],
        ];

        foreach ($resources as $name => [$controller, $parameter, $prefix]) {
            $permission = fn (string $action): string => $can(constant(Permission::class."::{$prefix}{$action}"));

            Route::prefix($name)->name("{$name}.")->group(function () use ($controller, $parameter, $permission) {
                Route::get('/', [$controller, 'index'])->middleware($permission('View'))->name('index');
                Route::get('create', [$controller, 'create'])->middleware($permission('Create'))->name('create');
                Route::post('/', [$controller, 'store'])->middleware($permission('Create'))->name('store');
                Route::get("{{$parameter}}/edit", [$controller, 'edit'])->middleware($permission('Update'))->name('edit');
                Route::put("{{$parameter}}", [$controller, 'update'])->middleware($permission('Update'))->name('update');
                Route::delete("{{$parameter}}", [$controller, 'destroy'])->middleware($permission('Delete'))->name('destroy');
            });
        }

        Route::prefix('orders')->name('orders.')->group(function () use ($can) {
            Route::get('/', [OrderController::class, 'index'])->middleware($can(Permission::OrdersView))->name('index');
            Route::get('create', [OrderController::class, 'create'])->middleware($can(Permission::OrdersCreate))->name('create');
            Route::post('/', [OrderController::class, 'store'])->middleware($can(Permission::OrdersCreate))->name('store');
            Route::get('{order}', [OrderController::class, 'show'])->middleware($can(Permission::OrdersView))->name('show');
            Route::put('{order}/status', [OrderController::class, 'status'])->middleware($can(Permission::OrdersUpdate))->name('status');
            Route::put('{order}/payment', [OrderController::class, 'payment'])->middleware($can(Permission::OrdersUpdate))->name('payment');
            Route::post('{order}/payment-link', [OrderController::class, 'paymentLink'])->middleware($can(Permission::OrdersUpdate))->name('payment-link');
        });

        Route::get('settings', [SettingsController::class, 'edit'])->middleware($can(Permission::SettingsUpdate))->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->middleware($can(Permission::SettingsUpdate))->name('settings.update');
    });

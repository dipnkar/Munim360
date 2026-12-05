<?php

use App\Http\Controllers\DocumentsController;
use App\Http\Controllers\ProductsController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [WorkspaceController::class, 'login'])->name('login');
    Route::post('/login', [WorkspaceController::class, 'authenticate'])->middleware('throttle:8,1');
});
Route::middleware('auth')->group(function () {
    Route::get('/', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::post('/logout', [WorkspaceController::class, 'logout'])->name('logout');
    Route::get('/products', [ProductsController::class, 'index'])->name('products');
    Route::get('/products/export', [ProductsController::class, 'export'])->name('products.export');
    Route::get('/inventory', [ProductsController::class, 'inventory'])->name('inventory');
    Route::get('/product-image/{product}', [ProductsController::class, 'image'])->name('products.image');
    Route::get('/customers/{id}', [WorkspaceController::class, 'party'])->name('customers.show');
    Route::get('/suppliers/{id}', [WorkspaceController::class, 'party'])->name('suppliers.show');
    foreach (['customers', 'suppliers', 'expenses'] as $section) {
        Route::get('/'.$section, [WorkspaceController::class, 'listing'])->name($section);
        Route::post('/'.$section.'/{id?}', [WorkspaceController::class, 'save'])->whereNumber('id')->name($section.'.save');
    }
    foreach (['sales', 'purchases'] as $section) {
        Route::get('/'.$section, [DocumentsController::class, 'index'])->name($section);
        Route::get('/'.$section.'/new', [DocumentsController::class, 'create'])->name($section.'.create');
        Route::post('/'.$section, [DocumentsController::class, 'store'])->name($section.'.store');
        Route::get('/'.$section.'/{id}', [DocumentsController::class, 'show'])->whereNumber('id')->name($section.'.show');
        Route::post('/'.$section.'/{id}/payment', [DocumentsController::class, 'payment'])->name($section.'.payment');
        Route::post('/'.$section.'/{id}/return', [DocumentsController::class, 'return'])->name($section.'.return');
        Route::post('/'.$section.'/{id}/cancel', [DocumentsController::class, 'cancel'])->middleware('can:admin')->name($section.'.cancel');
    }
    Route::get('/invoices', [DocumentsController::class, 'index'])->name('invoices');
    Route::get('/invoices/{id}/{format}', [DocumentsController::class, 'invoice'])->whereIn('format', ['a4', 'thermal'])->name('invoices.print');
    Route::get('/reports', [WorkspaceController::class, 'reports'])->name('reports');
    Route::middleware('can:admin')->group(function () {
        Route::post('/products/import', [ProductsController::class, 'import'])->name('products.import');
        Route::post('/products/{id?}', [ProductsController::class, 'save'])->whereNumber('id')->name('products.save');
        Route::post('/categories', [ProductsController::class, 'category'])->name('categories.store');
        Route::post('/inventory', [ProductsController::class, 'adjust'])->name('inventory.adjust');
        Route::get('/settings', [WorkspaceController::class, 'settings'])->name('settings');
        Route::post('/settings', [WorkspaceController::class, 'updateSettings'])->name('settings.save');
        Route::post('/settings/users', [WorkspaceController::class, 'addUser'])->name('settings.users');
        Route::get('/settings/backup', [WorkspaceController::class, 'backup'])->name('settings.backup');
    });
});

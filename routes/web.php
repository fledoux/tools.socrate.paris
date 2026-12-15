<?php

use App\Http\Controllers\GmailSignatureController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Controllers\SupportRequestController;
use App\Http\Controllers\XeroxCatalogController;
use App\Http\Controllers\XeroxOrderController;
use App\Http\Controllers\XeroxOrderHistoryController;
use Illuminate\Support\Facades\Route;

Route::view('/connexion', 'google-login')->name('login');
Route::get('/auth/google', [GoogleLoginController::class, 'redirect'])->middleware('throttle:20,1')->name('google.redirect');
Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');

Route::middleware('auth')->group(function (): void {
    Route::view('/', 'dashboard')->name('dashboard');
    Route::redirect('/tableau-de-bord', '/');
    Route::post('/deconnexion', [GoogleLoginController::class, 'logout'])->name('logout');
    Route::get('/signatures-gmail', [GmailSignatureController::class, 'index'])->name('gmail-signatures');
    Route::post('/signatures-gmail/profile', [GmailSignatureController::class, 'saveProfile'])->name('gmail-signatures.profile');
    Route::post('/signatures-gmail/preview', [GmailSignatureController::class, 'preview'])->name('gmail-signatures.preview');
    Route::post('/signatures-gmail/deploy', [GmailSignatureController::class, 'deploy'])
        ->middleware('throttle:10,1')
        ->name('gmail-signatures.deploy');
    Route::get('/assistance-informatique', [SupportRequestController::class, 'index'])->block()->name('support-request');
    Route::post('/assistance-informatique', [SupportRequestController::class, 'store'])
        ->block(150)
        ->middleware('throttle:5,1')
        ->name('support-request.store');
    Route::get('/assistance-informatique/mes-demandes', [SupportRequestController::class, 'history'])->name('support-request.history');
    Route::post('/assistance-informatique/mes-demandes/{ticket}/portail', [SupportRequestController::class, 'portal'])
        ->whereNumber('ticket')
        ->middleware('throttle:10,1')
        ->name('support-request.portal');
    Route::post('/assistance-informatique/mes-demandes/{ticket}/resoudre', [SupportRequestController::class, 'resolve'])
        ->whereNumber('ticket')
        ->middleware('throttle:10,1')
        ->name('support-request.resolve');
    Route::get('/commande-xerox/niveaux', [XeroxOrderController::class, 'levels'])->name('xerox-order.levels');
    Route::middleware('can:manage-xerox-orders')->group(function (): void {
        Route::get('/commande-xerox', [XeroxOrderController::class, 'index'])->block()->name('xerox-order');
        Route::post('/commande-xerox/panier/ajouter', [XeroxOrderController::class, 'add'])->block()->name('xerox-order.cart.add');
        Route::post('/commande-xerox/panier', [XeroxOrderController::class, 'updateCart'])->block()->name('xerox-order.cart.update');
        Route::post('/commande-xerox', [XeroxOrderController::class, 'store'])
            ->block(120)
            ->middleware('throttle:10,1')
            ->name('xerox-order.store');
    });
    Route::get('/commande-xerox/historique', [XeroxOrderHistoryController::class, 'index'])->name('xerox-order.history');
    Route::delete('/commande-xerox/historique/{order}', [XeroxOrderHistoryController::class, 'destroy'])
        ->can('manage-xerox-orders')
        ->name('xerox-order.history.destroy');

    Route::middleware('can:manage-xerox-catalog')->prefix('administration/catalogue-xerox')->name('xerox-catalog.')->group(function (): void {
        Route::get('/', [XeroxCatalogController::class, 'index'])->name('index');
        Route::post('/', [XeroxCatalogController::class, 'store'])->name('store');
        Route::get('/{product}/modifier', [XeroxCatalogController::class, 'edit'])->name('edit');
        Route::put('/{product}', [XeroxCatalogController::class, 'update'])->name('update');
        Route::delete('/{product}', [XeroxCatalogController::class, 'destroy'])->name('destroy');
    });
});

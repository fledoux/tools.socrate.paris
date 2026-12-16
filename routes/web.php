<?php

use App\Http\Controllers\ApplicationAdminController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\ApplicationFavoriteController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\ArticleImageController;
use App\Http\Controllers\ArticleShareController;
use App\Http\Controllers\GmailSignatureController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\SharedArticleController;
use App\Http\Controllers\SupportRequestController;
use App\Http\Controllers\XeroxCatalogController;
use App\Http\Controllers\XeroxOrderController;
use App\Http\Controllers\XeroxOrderHistoryController;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

Route::get('/', function (Request $request): View {
    return view($request->user() ? 'dashboard' : 'auth.login');
})->name('dashboard');
Route::permanentRedirect('/connexion', '/');
Route::get('/auth/google', [GoogleLoginController::class, 'redirect'])->middleware('throttle:20,1')->name('google.redirect');
Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');

Route::middleware('auth')->group(function (): void {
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
    Route::middleware('can:place-xerox-orders')->group(function (): void {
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

Route::middleware(['auth', 'can:manage-groups'])->prefix('administration/groupes')->name('groups.')->controller(GroupController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/nouveau', 'index')->name('create');
    Route::post('/', 'save')->name('store');
    Route::put('/membres/{user}', 'memberships')->name('memberships');
    Route::get('/{group}', 'index')->whereNumber('group')->name('edit');
    Route::put('/{group}', 'save')->name('update');
    Route::delete('/{group}', 'destroy')->name('destroy');
});

Route::middleware('auth')->prefix('mes-applications')->name('applications.')->group(function (): void {
    Route::get('/', [ApplicationController::class, 'index'])->name('index');
    Route::get('/ajouter', [ApplicationController::class, 'form'])->name('create');
    Route::get('/icone', [ApplicationController::class, 'icon'])->middleware('throttle:90,1,site-icons')->name('icon');
    Route::post('/', [ApplicationController::class, 'save'])->name('store');
    Route::get('/{application}/ouvrir', [ApplicationController::class, 'open'])->whereNumber('application')->can('view-application', 'application')->name('open');
    Route::get('/{application}/modifier', [ApplicationController::class, 'form'])->can('edit-application', 'application')->name('edit');
    Route::put('/{application}', [ApplicationController::class, 'save'])->can('edit-application', 'application')->name('update');
    Route::delete('/{application}', [ApplicationController::class, 'destroy'])->can('edit-application', 'application')->name('destroy');
    Route::post('/{application}/proposer', [ApplicationController::class, 'propose'])->can('edit-application', 'application')->middleware('throttle:10,1')->name('propose');
    Route::post('/{application}/favori', [ApplicationFavoriteController::class, 'toggle'])->can('view-application', 'application')->block()->name('favorite');
    Route::post('/favoris/ordre', [ApplicationFavoriteController::class, 'order'])->block()->name('order');
});
Route::middleware(['auth', 'can:manage-applications'])->prefix('administration/applications')->name('applications.admin.')->group(function (): void {
    Route::get('/', [ApplicationAdminController::class, 'index'])->name('index');
    Route::get('/ajouter', [ApplicationController::class, 'form'])->name('create');
    Route::post('/', [ApplicationController::class, 'save'])->name('store');
    Route::post('/{directory}/{id?}', [ApplicationAdminController::class, 'directory'])->whereIn('directory', ['agencies', 'application_categories'])->whereNumber('id')->name('directory');
});

Route::prefix('partage/{token}')->whereUuid('token')->name('shared-article.')->controller(SharedArticleController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::get('/images/{image}', 'image')->whereUuid('image')->name('image');
    Route::post('/consultation', 'viewed')->middleware('throttle:60,1')->name('viewed');
});

Route::middleware('auth')->prefix('connaissances')->name('knowledge.')->controller(ArticleController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/articles', 'index')->name('list');
    Route::get('/configuration', 'index')->name('settings');
    Route::put('/tableau-de-bord', 'updateFeatured')->can('publish', Article::class)->name('featured.update');
    Route::get('/nouveau', 'index')->name('create');
    Route::post('/images', [ArticleImageController::class, 'store'])->middleware('throttle:30,1')->name('images.store');
    Route::get('/images/{image}', [ArticleImageController::class, 'show'])->whereUuid('image')->name('images.show');
    Route::post('/apercu', 'preview')->middleware('throttle:60,1')->name('preview');
    Route::delete('/brouillons/{draft}', 'discard')->whereNumber('draft')->name('draft.discard');
    Route::post('/', 'save')->name('store');
    Route::get('/{article}', 'index')->whereNumber('article')->can('view', 'article')->name('show');
    Route::get('/{article}/visualiser', 'read')->whereNumber('article')->can('view', 'article')->name('read');
    Route::post('/{article}/partages', [ArticleShareController::class, 'store'])->can('view', 'article')->middleware('throttle:10,1')->name('shares.store');
    Route::delete('/{article}/partages/{share}', [ArticleShareController::class, 'destroy'])->whereNumber('share')->can('view', 'article')->name('shares.destroy');
    Route::delete('/{article}/partages/{share}/historique', [ArticleShareController::class, 'purge'])
        ->whereNumber('share')->can('publish', Article::class)->name('shares.purge');
    Route::get('/{article}/modifier', 'index')->can('update', 'article')->name('edit');
    Route::put('/{article}', 'save')->can('update', 'article')->name('update');
    Route::patch('/{article}/ordre', 'reorder')->can('update', 'article')->name('reorder');
    Route::patch('/{article}/archive', 'archive')->can('update', 'article')->name('archive');
});

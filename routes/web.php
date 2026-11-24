<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\VoteAdminController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\CacheFileController;
use App\Http\Controllers\Admin\CacheBundleController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\UpdateController;
use App\Http\Controllers\Admin\PerformanceController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\PromotionUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\ReforgedPreviewController;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->middleware('guest');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// Aragon Reforged: pages that only exist in the redesign. 404 for everyone except owners with the preview on.
Route::prefix('reforged')->name('reforged.')->middleware('reforged.only')->group(function () {
    Route::view('/', 'reforged.pages.preview')->name('preview');
    // /login is guest-only, so the owner can't open it while previewing. This shows the Reforged login view
    // (auth.login resolves to reforged/auth/login) for review; ?error=1 shows the error state.
    Route::get('/login', function (\Illuminate\Http\Request $request) {
        $errors = new \Illuminate\Support\ViewErrorBag();
        if ($request->boolean('error')) {
            $errors->put('default', new \Illuminate\Support\MessageBag(['username' => 'The provided credentials do not match our records.']));
        }
        return view('auth.login', ['previewOnly' => true])->with('errors', $errors);
    })->name('login');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'owner'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('reforged-preview', [ReforgedPreviewController::class, 'toggle'])->name('reforged-preview.toggle');

    Route::post('products/update-order', [ProductController::class, 'updateOrder'])->name('products.update-order');
    Route::resource('products', ProductController::class);
    Route::resource('categories', CategoryController::class)->except(['show', 'create']);
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{order}/dispute-pdf', [OrderController::class, 'generateDisputeResponse'])->name('orders.dispute-pdf');

    // Fixed order logs and events routes
    Route::get('order-logs', function () {
        $logs = \App\Models\OrderLog::with(['order.items'])->orderBy('created_at', 'desc')->paginate(20);
        
        // Calculate stats from orders
        $stats = [
            'total_orders' => \App\Models\Order::count(),
            'total_revenue' => \App\Models\Order::where('status', 'paid')->sum('amount'),
            'pending_orders' => \App\Models\Order::where('status', 'pending')->count(),
            'failed_orders' => \App\Models\Order::where('status', 'failed')->count(),
        ];
        
        return view('admin.orders.logs', compact('logs', 'stats'));
    })->name('orders.logs');
    
    Route::get('orders/{order}/events', function ($order) {
        $order = \App\Models\Order::findOrFail($order);
        $events = $order->events()->orderBy('created_at', 'desc')->get();
        return view('admin.orders.events', compact('order', 'events'));
    })->name('orders.events');
    
    Route::get('api-docs', function () {
        return view('admin.api-docs');
    })->name('api-docs');

        // Vote management
    Route::prefix('vote')->name('vote.')->group(function () {
        Route::get('/', [VoteAdminController::class, 'index'])->name('index');
        Route::get('/sites', [VoteAdminController::class, 'index'])->name('sites');
        Route::get('/sites/create', [VoteAdminController::class, 'create'])->name('sites.create');
        Route::post('/sites', [VoteAdminController::class, 'store'])->name('sites.store');
        Route::get('/sites/{voteSite}', [VoteAdminController::class, 'show'])->name('sites.show');
        Route::get('/sites/{voteSite}/edit', [VoteAdminController::class, 'edit'])->name('sites.edit');
        Route::put('/sites/{voteSite}', [VoteAdminController::class, 'update'])->name('sites.update');
        Route::patch('/sites/{voteSite}/toggle', [VoteAdminController::class, 'toggleActive'])->name('sites.toggle');
        Route::delete('/sites/{voteSite}', [VoteAdminController::class, 'destroy'])->name('sites.destroy');
        Route::get('/votes', [VoteAdminController::class, 'votes'])->name('votes');
        Route::patch('/votes/{vote}/claim', [VoteAdminController::class, 'claimVote'])->name('votes.claim');
        Route::get('/stats', [VoteAdminController::class, 'stats'])->name('stats');
    });

    // Client management
    Route::resource('clients', ClientController::class);
    Route::patch('clients/{client}/toggle', [ClientController::class, 'toggle'])->name('clients.toggle');
    Route::get('clients-manifest', [ClientController::class, 'manifest'])->name('clients.manifest');

        // Cache management routes
    Route::prefix('cache')->name('cache.')->group(function () {
        Route::get('/', [CacheFileController::class, 'index'])->name('index');
        Route::post('/', [CacheFileController::class, 'store'])->name('store');
        Route::post('/finalize-upload', [CacheFileController::class, 'finalizeUpload'])->name('finalize-upload');
        Route::post('/check-duplicates', [CacheFileController::class, 'checkDuplicates'])->name('check-duplicates');
        Route::post('/store-tar', [CacheFileController::class, 'storeTar'])->name('store-tar');
        
        // Chunked upload routes
        Route::post('/chunked-init', [CacheFileController::class, 'chunkedUploadInit'])->name('chunked-init');
        Route::post('/chunked-upload', [CacheFileController::class, 'chunkedUpload'])->name('chunked-upload');
        Route::post('/chunked-complete', [CacheFileController::class, 'chunkedUploadComplete'])->name('chunked-complete');
        Route::post('/extract-file', [CacheFileController::class, 'extractFile'])->name('extract-file');
        Route::post('/zip-extract-patch', [CacheFileController::class, 'zipExtractPatch'])->name('zip-extract-patch');
        Route::get('/extraction-progress', [CacheFileController::class, 'extractionProgress'])->name('extraction-progress');
        Route::get('/zip-extraction-progress', [CacheFileController::class, 'zipExtractionProgress'])->name('zip-extraction-progress');
        Route::post('/bulk-delete', [CacheFileController::class, 'bulkDelete'])->name('bulk-delete');
        Route::post('/delete-all', [CacheFileController::class, 'deleteAll'])->name('delete-all');
        Route::post('/regenerate-manifest', [CacheFileController::class, 'regenerateManifest'])->name('regenerate-manifest');
        Route::get('/download-manifest', [CacheFileController::class, 'downloadManifest'])->name('download-manifest');
        
        // Patch management routes (integrated with file manager)
        Route::prefix('patches')->name('patches.')->group(function () {
            Route::get('/manifest', [CacheFileController::class, 'getPatchManifest'])->name('manifest');
            Route::get('/latest', [CacheFileController::class, 'getLatestVersion'])->name('latest');
            Route::post('/check-updates', [CacheFileController::class, 'checkForUpdates'])->name('check-updates');
            Route::get('/{patch}/download', [CacheFileController::class, 'downloadPatch'])->name('download');
            Route::post('/download-combined', [CacheFileController::class, 'downloadCombinedPatches'])->name('download-combined');
            Route::post('/merge', [CacheFileController::class, 'mergePatches'])->name('merge');
            Route::delete('/{patch}', [CacheFileController::class, 'deletePatch'])->name('delete');
            Route::post('/clear-all', [CacheFileController::class, 'clearAllPatches'])->name('clear-all');
            
            // Patch insights & analysis routes
            // SECURITY NOTE: These routes expose patch metadata, file hashes, and system info
            // Ensure authentication middleware is added before production deployment
            Route::get('/compare', [CacheFileController::class, 'comparePatches'])->name('compare');
            Route::get('/{patch}/changelog', [CacheFileController::class, 'generateChangelog'])->name('changelog');
            Route::get('/file-history', [CacheFileController::class, 'getFileHistory'])->name('file-history');
            Route::get('/{patch}/verify', [CacheFileController::class, 'verifyIntegrity'])->name('verify');
        });
        
        // Wildcard delete route must be LAST to avoid catching specific routes
        Route::delete('/{cacheFile}', [CacheFileController::class, 'destroy'])->name('destroy');
    });

    // Event management
    Route::resource('events', EventController::class)->except(['show']);

    // Update management
    Route::post('updates/import', [UpdateController::class, 'import'])->name('updates.import');
    Route::resource('updates', UpdateController::class)->except(['show']);
    Route::patch('updates/{update}/toggle-publish', [UpdateController::class, 'togglePublish'])->name('updates.toggle-publish');
    Route::patch('updates/{update}/toggle-featured', [UpdateController::class, 'toggleFeatured'])->name('updates.toggle-featured');
    Route::patch('updates/{update}/toggle-pinned', [UpdateController::class, 'togglePinned'])->name('updates.toggle-pinned');
    Route::post('updates/{update}/send-to-discord', [UpdateController::class, 'sendToDiscord'])->name('updates.send-to-discord');
    Route::post('updates/{update}/send-to-discord-test', [UpdateController::class, 'sendToDiscordTest'])->name('updates.send-to-discord-test');
    Route::get('updates/{update}/discord-preview', [UpdateController::class, 'discordPreview'])->name('updates.discord-preview');
    Route::post('updates/{update}/notify-client-update', [UpdateController::class, 'notifyClientUpdate'])->name('updates.notify-client-update');
    Route::post('updates/upload-image', [UpdateController::class, 'uploadImage'])->name('updates.upload-image');

    // Performance monitoring
    Route::prefix('performance')->name('performance.')->group(function () {
        Route::get('/', [PerformanceController::class, 'index'])->name('index');
        Route::get('/metrics', [PerformanceController::class, 'metrics'])->name('metrics');
        Route::get('/live', [PerformanceController::class, 'live'])->name('live');
        Route::get('/history', [PerformanceController::class, 'history'])->name('history');
        Route::get('/routes', [PerformanceController::class, 'routes'])->name('routes');
        Route::get('/slow-queries', [PerformanceController::class, 'slowQueries'])->name('slow-queries');
        Route::get('/alerts', [PerformanceController::class, 'alerts'])->name('alerts');
        Route::get('/summaries', [PerformanceController::class, 'summaries'])->name('summaries');
        Route::get('/queue-stats', [PerformanceController::class, 'queueStats'])->name('queue-stats');
        Route::delete('/clear-all', [PerformanceController::class, 'clearAll'])->name('clear-all');
    });

    // Promotions management
    Route::resource('promotions', PromotionController::class);
    Route::patch('promotions/{promotion}/toggle-active', [PromotionController::class, 'toggleActive'])->name('promotions.toggle-active');

    // Webhook management
    Route::resource('webhooks', App\Http\Controllers\Admin\WebhookController::class)->except(['show']);
    Route::patch('webhooks/{webhook}/toggle-active', [App\Http\Controllers\Admin\WebhookController::class, 'toggleActive'])->name('webhooks.toggle-active');

    // Store alerts management
    Route::post('store-alerts/update-order', [\App\Http\Controllers\Admin\StoreAlertController::class, 'updateOrder'])->name('store-alerts.update-order');
    Route::resource('store-alerts', \App\Http\Controllers\Admin\StoreAlertController::class)->only(['index', 'store', 'update', 'destroy']);

    // Team members & payouts management
    Route::resource('team-members', TeamMemberController::class)->except(['show']);
    Route::patch('team-members/{team_member}/toggle-active', [TeamMemberController::class, 'toggleActive'])->name('team-members.toggle-active');
    Route::get('payouts', [TeamMemberController::class, 'payouts'])->name('team-members.payouts');

    // Referral system management
    Route::resource('referrals', \App\Http\Controllers\Admin\ReferralController::class)->only(['index', 'store', 'show', 'destroy']);

    // Account Storage: give players items that the game server delivers while they're online (docs/account-storage-plan.md)
    Route::prefix('account-storage')->name('account-storage.')->controller(\App\Http\Controllers\Admin\AccountStorageController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/items', 'items')->name('items');
        Route::get('/status', 'status')->name('status');
        Route::post('/batch/{batch}/cancel', 'cancelBatch')->name('cancel-batch')->whereUuid('batch');
        Route::post('/{item}/cancel', 'cancel')->name('cancel')->whereNumber('item');
    });

    // Wiki editors (accounts that may open the private wiki and edit pages; no admin access)
    Route::get('wiki/editors', [\App\Http\Controllers\Admin\WikiEditorController::class, 'index'])->name('wiki.editors.index');
    Route::post('wiki/editors', [\App\Http\Controllers\Admin\WikiEditorController::class, 'store'])->name('wiki.editors.store');
    Route::delete('wiki/editors/{user}', [\App\Http\Controllers\Admin\WikiEditorController::class, 'destroy'])->name('wiki.editors.destroy');

    // Wiki game data imports (docs/wiki-plan.md): review, publish / roll back, discard drafts
    Route::prefix('wiki/imports')->name('wiki.imports.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\WikiImportController::class, 'index'])->name('index');
        Route::get('/{import}', [\App\Http\Controllers\Admin\WikiImportController::class, 'show'])->name('show');
        Route::post('/{import}/publish', [\App\Http\Controllers\Admin\WikiImportController::class, 'publish'])->name('publish');
        Route::delete('/{import}', [\App\Http\Controllers\Admin\WikiImportController::class, 'destroy'])->name('destroy');
    });
});

// Referral tracking route
Route::get('/ref/{code}', [\App\Http\Controllers\ReferralController::class, 'track'])->name('referral.track');

// Payment completion pages (NEW ROUTES)
Route::prefix('payment')->name('payment.')->group(function () {
    Route::get('/success', [PaymentController::class, 'success'])->name('success');
    Route::get('/cancel', [PaymentController::class, 'cancel'])->name('cancel');
    Route::get('/receipt/{orderId}/download', [PaymentController::class, 'downloadPdf'])->name('download-pdf');
});

// Public client download routes
Route::get('/download/{os}/{version}', [ClientController::class, 'download'])->name('client.download');
Route::get('/manifest.json', [ClientController::class, 'manifest'])->name('client.manifest');

// Public play page
Route::get('/play', function () {
    $clients = \App\Models\Client::getLatestClients();
    return view('play', compact('clients'));
})->name('play');

// Public store routes
Route::prefix('store')->name('store.')->group(function () {
    Route::get('/', [App\Http\Controllers\StoreController::class, 'index'])->name('index');
    Route::get('/terms', [App\Http\Controllers\StoreController::class, 'terms'])->name('terms');
    Route::post('/set-user', [App\Http\Controllers\StoreController::class, 'setUser'])->name('set-user');
    Route::post('/clear-user', [App\Http\Controllers\StoreController::class, 'clearUser'])->name('clear-user');
    Route::post('/add-to-cart', [App\Http\Controllers\StoreController::class, 'addToCart'])->name('add-to-cart');
    Route::post('/update-cart', [App\Http\Controllers\StoreController::class, 'updateCart'])->name('update-cart');
    Route::delete('/remove-from-cart/{productId}', [App\Http\Controllers\StoreController::class, 'removeFromCart'])->name('remove-from-cart');
    Route::get('/cart', [App\Http\Controllers\StoreController::class, 'getCart'])->name('get-cart');
    Route::post('/clear-cart', [App\Http\Controllers\StoreController::class, 'clearCart'])->name('clear-cart');
});

// Public events and updates routes
Route::get('/events', [HomeController::class, 'events'])->name('events');
// Wiki (docs/wiki-plan.md): private until the Reforged launch (wiki.access: owners and wiki editors, 404 for others).
Route::prefix('wiki')->name('wiki.')->middleware('wiki.access')->group(function () {
    Route::get('/', [\App\Http\Controllers\WikiController::class, 'index'])->name('index');
    Route::get('/search', [\App\Http\Controllers\WikiController::class, 'search'])->name('search');
    Route::get('/npc/{id}', [\App\Http\Controllers\WikiController::class, 'npc'])->whereNumber('id')->name('npc');
    Route::get('/item/{id}', [\App\Http\Controllers\WikiController::class, 'item'])->whereNumber('id')->name('item');
    Route::get('/category/{slug}', [\App\Http\Controllers\WikiController::class, 'category'])->where('slug', '[a-z0-9-]+')->name('category');
    Route::get('/random', [\App\Http\Controllers\WikiController::class, 'random'])->name('random');
    Route::get('/list', [\App\Http\Controllers\WikiListController::class, 'index'])->name('lists');
    Route::get('/list/slot/{slot}', [\App\Http\Controllers\WikiListController::class, 'slot'])->where('slot', '[a-z-]+')->name('list.slot');
    Route::get('/list/{list}', [\App\Http\Controllers\WikiListController::class, 'show'])->where('list', '[a-z-]+')->name('list');

    // Writing the wiki: owners and wiki editors (wiki.edit), also after launch
    Route::prefix('manage')->name('manage.')->middleware('wiki.edit')->group(function () {
        $m = \App\Http\Controllers\WikiManageController::class;
        Route::get('/', [$m, 'index'])->name('index');
        Route::get('/changes', [$m, 'changes'])->name('changes');
        Route::get('/review', [$m, 'review'])->name('review');
        Route::get('/pages/create', [$m, 'create'])->name('pages.create');
        Route::post('/pages', [$m, 'store'])->name('pages.store');
        Route::get('/pages/{page}/edit', [$m, 'edit'])->name('pages.edit');
        Route::put('/pages/{page}', [$m, 'update'])->name('pages.update');
        Route::delete('/pages/{page}', [$m, 'destroy'])->name('pages.destroy');
        Route::get('/pages/{page}/history', [$m, 'history'])->name('pages.history');
        Route::get('/pages/{page}/revisions/{revision}', [$m, 'revision'])->name('pages.revision');
        Route::post('/pages/{page}/revisions/{revision}/restore', [$m, 'restore'])->name('pages.restore');
        Route::post('/preview', [$m, 'preview'])->name('preview');
        Route::get('/lookup', [$m, 'lookup'])->name('lookup');
        Route::post('/resolve', [$m, 'resolve'])->name('resolve');
        Route::post('/upload', [$m, 'upload'])->name('upload');

        $h = \App\Http\Controllers\WikiHiddenController::class;
        Route::get('/hidden', [$h, 'index'])->name('hidden.index');
        Route::post('/hidden', [$h, 'store'])->name('hidden.store');
        Route::delete('/hidden/{type}/{id}', [$h, 'destroy'])->where('type', 'npc|item')->whereNumber('id')->name('hidden.destroy');

        $c = \App\Http\Controllers\WikiCategoryController::class;
        Route::get('/categories', [$c, 'index'])->name('categories.index');
        Route::post('/categories', [$c, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [$c, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [$c, 'destroy'])->name('categories.destroy');
    });

    // A written page, by slug. Keep last: earlier segments (search, npc, item, category, manage) win.
    Route::get('/{slug}', [\App\Http\Controllers\WikiController::class, 'page'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('page');
});

Route::get('/updates', [HomeController::class, 'updates'])->name('updates');
Route::get('/updates/{slug}', [HomeController::class, 'showUpdate'])->name('updates.show');

// Public vote routes (if not already defined)
Route::prefix('vote')->name('vote.')->group(function () {
    Route::get('/', [VoteController::class, 'index'])->name('index');
    Route::post('/set-username', [VoteController::class, 'setUsername'])->name('set-username');
    Route::get('/stats', [VoteController::class, 'stats'])->name('stats');
});

// Public promotion routes
Route::prefix('promotions')->name('promotions.')->group(function () {
    Route::get('/active', [PromotionUserController::class, 'getActive'])->name('active');
    Route::get('/progress/{username}', [PromotionUserController::class, 'getUserProgress'])->name('progress');
    Route::post('/{promotion}/claim', [PromotionUserController::class, 'claim'])->name('claim');
});

// Banner generation route
Route::get('/banner/generate', [App\Http\Controllers\BannerController::class, 'generate'])->name('banner.generate');
Route::get('/banner/demo', function () {
    return view('banner-demo');
})->name('banner.demo');
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CentralAdminUserController;
use App\Http\Controllers\CentralAuthController;
use App\Http\Controllers\CentralBillingController;
use App\Http\Controllers\CentralModuleCatalogController;
use App\Http\Controllers\CentralLawyerAssistantController;
use App\Http\Controllers\CentralServiceTicketController;
use App\Http\Controllers\CentralTenantController;
use App\Http\Controllers\CentralCalendarController;
use App\Http\Controllers\CentralStorageController;
use App\Http\Controllers\CentralAiController;
use App\Http\Controllers\PodcastManageController;
use App\Http\Controllers\PodcastPublicController;

foreach (config('tenancy.central_domains', ['localhost']) as $centralDomain) {
    Route::domain($centralDomain)->group(function () {
        Route::prefix('central-api')->group(function () {
            Route::post('/login', [CentralAuthController::class, 'login'])->middleware('guest:central');
            Route::get('/quick-login', [CentralAuthController::class, 'quickLoginStatus']);
            Route::post('/quick-login', [CentralAuthController::class, 'quickLogin'])->middleware('guest:central');
            Route::post('/logout', [CentralAuthController::class, 'logout'])->middleware('central.admin');
            Route::get('/me', [CentralAuthController::class, 'me'])->middleware('central.admin');

            // دسترسی هر مسیر در App\Support\CentralPermissions تعیین می‌شود؛ مسیر بدون قانون فقط برای مدیر کامل است.
            Route::middleware('central.admin')->group(function () {
                Route::get('/admins', [CentralAdminUserController::class, 'index']);
                Route::post('/admins', [CentralAdminUserController::class, 'store']);
                Route::patch('/admins/{user}', [CentralAdminUserController::class, 'update'])->whereNumber('user');

                Route::get('/billing', [CentralBillingController::class, 'index']);
                Route::post('/billing/plans', [CentralBillingController::class, 'storePlan']);
                Route::patch('/billing/plans/{plan}', [CentralBillingController::class, 'updatePlan']);
                Route::delete('/billing/plans/{plan}', [CentralBillingController::class, 'destroyPlan']);
                Route::patch('/billing/user-pricing', [CentralBillingController::class, 'updateUserPricing']);
                Route::post('/billing/discounts', [CentralBillingController::class, 'storeDiscount']);
                Route::patch('/billing/discounts/{discount}', [CentralBillingController::class, 'updateDiscount']);
                Route::delete('/billing/discounts/{discount}', [CentralBillingController::class, 'destroyDiscount']);
                Route::get('/store-terms', [CentralBillingController::class, 'storeTerms']);
                Route::patch('/store-terms', [CentralBillingController::class, 'updateStoreTerms']);
                Route::get('/modules', [CentralModuleCatalogController::class, 'index']);
                Route::put('/modules', [CentralModuleCatalogController::class, 'sync']);

                Route::get('/tenants', [CentralTenantController::class, 'index']);
                Route::post('/tenants', [CentralTenantController::class, 'store']);
                Route::get('/tenants/provisions', [CentralTenantController::class, 'provisions']);
                Route::get('/tenants/provisions/{provision}', [CentralTenantController::class, 'showProvision'])->whereNumber('provision');
                Route::post('/tenants/provisions/{provision}/retry', [CentralTenantController::class, 'retryProvision'])->whereNumber('provision');
                Route::patch('/tenants/{tenant}', [CentralTenantController::class, 'update']);
                Route::post('/subscriptions/{subscription}/approve', [CentralTenantController::class, 'approveSubscription']);
                Route::post('/subscriptions/{subscription}/reject', [CentralTenantController::class, 'rejectSubscription']);
                Route::post('/tenants/{tenant}/demo-data', [CentralTenantController::class, 'seedDemoData']);
                Route::post('/tenants/{tenant}/domains', [CentralTenantController::class, 'storeDomain']);
                Route::delete('/tenants/{tenant}/domains/{domain}', [CentralTenantController::class, 'destroyDomain']);
                Route::delete('/tenants/{tenant}', [CentralTenantController::class, 'destroy']);
                Route::get('/storage', [CentralStorageController::class, 'index']);
                Route::post('/storage/packages', [CentralStorageController::class, 'savePackage']);
                Route::patch('/storage/packages/{package}', [CentralStorageController::class, 'savePackage']);
                Route::patch('/storage/orders/{order}', [CentralStorageController::class, 'decideOrder']);
                Route::post('/storage/orders/{order}/renew', [CentralStorageController::class, 'renewOrder']);
                Route::post('/storage/tenants/{tenant}/reconcile', [CentralStorageController::class, 'reconcile']);

                Route::get('/app-version', [\App\Http\Controllers\CentralAppVersionController::class, 'index']);
                Route::put('/app-version', [\App\Http\Controllers\CentralAppVersionController::class, 'update']);

                Route::get('/calendar/events', [CentralCalendarController::class, 'index']);
                Route::put('/calendar/events/{date}', [CentralCalendarController::class, 'update']);

                Route::get('/service-tickets', [CentralServiceTicketController::class, 'centralIndex']);
                Route::post('/service-tickets/{ticket}', [CentralServiceTicketController::class, 'centralUpdate']);
                Route::patch('/service-tickets/{ticket}', [CentralServiceTicketController::class, 'centralUpdate']);

                Route::prefix('lawyer-assistant')->group(function () {
                    Route::get('/', [CentralLawyerAssistantController::class, 'index']);
                    Route::get('/summary', [CentralLawyerAssistantController::class, 'summary']);
                    Route::put('/settings', [CentralLawyerAssistantController::class, 'updateSettings']);
                    Route::get('/threads/{tenant}', [CentralLawyerAssistantController::class, 'thread']);
                    Route::post('/threads/{tenant}', [CentralLawyerAssistantController::class, 'answer']);
                    Route::patch('/consultations/{consultation}', [CentralLawyerAssistantController::class, 'decide'])->whereNumber('consultation');
                    Route::get('/files/messages/{message}/{index}', [CentralLawyerAssistantController::class, 'messageFile'])->whereNumber(['message', 'index']);
                    Route::get('/files/receipts/{consultation}', [CentralLawyerAssistantController::class, 'receipt'])->whereNumber('consultation');
                });

                Route::prefix('podcast')->group(function () {
                    Route::get('/settings', [PodcastManageController::class, 'settings']);
                    Route::put('/settings', [PodcastManageController::class, 'updateSettings']);
                    Route::controller(PodcastManageController::class)->group(function () {
                        Route::get('/', 'index');
                        Route::post('/episodes', 'storeEpisode');
                        Route::post('/episodes/{episode}', 'updateEpisode')->whereNumber('episode');
                        Route::delete('/episodes/{episode}', 'destroyEpisode')->whereNumber('episode');
                        Route::get('/stats', 'stats');
                        Route::get('/stats/{episode}', 'listeners')->whereNumber('episode');
                        Route::post('/audio-uploads', 'uploadAudio');
                        Route::post('/tags', 'storeTag');
                        Route::patch('/tags/{tag}', 'updateTag')->whereNumber('tag');
                        Route::delete('/tags/{tag}', 'destroyTag')->whereNumber('tag');
                        Route::post('/banners', 'storeBanner');
                        Route::post('/banners/{banner}', 'updateBanner')->whereNumber('banner');
                        Route::delete('/banners/{banner}', 'destroyBanner')->whereNumber('banner');
                        Route::get('/media/episodes/{episode}/{kind}', 'media')->whereNumber('episode')->whereIn('kind', ['audio', 'cover']);
                        Route::get('/media/banners/{banner}/image', 'bannerImage')->whereNumber('banner');
                    });
                });

                Route::get('/ai', [CentralAiController::class, 'index']);
                Route::patch('/ai/settings', [CentralAiController::class, 'updateSettings']);
                Route::post('/ai/prices', [CentralAiController::class, 'storePrice']);
                Route::patch('/ai/wallets/{tenant}', [CentralAiController::class, 'updateWallet']);
                Route::post('/ai/wallets/{tenant}/charges', [CentralAiController::class, 'charge']);
                Route::post('/ai/wallets/{tenant}/adjustments', [CentralAiController::class, 'adjust']);
                Route::get('/ai/wallets/{tenant}/transactions', [CentralAiController::class, 'transactions']);
                Route::get('/ai/usage/summary', [CentralAiController::class, 'summary']);
                Route::get('/ai/usage/grouped', [CentralAiController::class, 'grouped']);
                Route::get('/ai/usage/requests', [CentralAiController::class, 'requests']);
                Route::get('/ai/usage/options', [CentralAiController::class, 'options']);
                Route::get('/ai/usage/export', [CentralAiController::class, 'export']);
            });
        });

        Route::get('/', function () {
            $frontend = public_path('app.html');

            return is_file($frontend)
                ? response()->file($frontend, [
                    'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                    'Pragma' => 'no-cache',
                    'Expires' => '0',
                ])
                : view('welcome');
        });
    });
}

// صفحه‌های عمومی پادکست برای موتور جست‌وجو: HTML کامل از سرور، بدون نشست و کوکی.
// دامنه در پنل مرکزی تعیین می‌شود و درخواست روی دامنه‌های دیگر به همان منتقل می‌شود.
Route::withoutMiddleware('web')->controller(PodcastPublicController::class)->group(function () {
    Route::get('/podcast', 'index');
    Route::get('/podcast-sitemap.xml', 'sitemap');
    Route::get('/podcast/tag/{tag}/{slug?}', 'tag')->whereNumber('tag');
    Route::get('/podcast/media/{episode}/cover', 'cover')->whereNumber('episode');
    Route::get('/podcast/media/{episode}/audio.{extension}', 'audio')->whereNumber('episode');
    Route::post('/podcast/{episode}/listen', 'listen')->whereNumber('episode')->middleware('throttle:20,1');
    Route::get('/podcast/{episode}/{slug?}', 'show')->whereNumber('episode');
});

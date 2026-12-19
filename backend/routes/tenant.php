<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Api\SatisfactionIntegrationController;
use App\Http\Controllers\Api\VoipPatientController;
use App\Http\Controllers\Api\VoipCallEventController;
use App\Http\Middleware\InitializeTenancyByVoipToken;
use App\Http\Middleware\InitializeTenancyByVoipWebhook;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Illuminate\Support\Facades\Storage;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::middleware([
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    'tenant.active',
])->group(function () {
    Route::middleware('web')->group(function () {
        Route::get('/tenant-files/{path}', function (string $path) {
            abort_if(str_contains($path, '..'), 404);
            if (! Storage::disk('public')->exists($path)) {
                app(\App\Services\TenantStorageService::class)->importLegacyCurrentTenant();
            }
            abort_unless(Storage::disk('public')->exists($path), 404);
            return response()->file(Storage::disk('public')->path($path));
        })->where('path', '.*');
        Route::get('/csrf-cookie', fn () => response()->noContent())->name('tenant.csrf-cookie');
        Route::post('/login', [AuthController::class, 'login'])->middleware('guest')->name('login');
        // ورود سریع با مدیر کل فقط برای IP مجاز (config/quick_login.php) یا اجرای محلی.
        Route::get('/quick-login', [AuthController::class, 'quickLoginStatus']);
        Route::post('/quick-login', [AuthController::class, 'quickLogin'])->middleware(['guest', 'throttle:10,1']);
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth');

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
        Route::get('/r/{token}', function () {
            $frontend = public_path('app.html');
            return is_file($frontend) ? response()->file($frontend, ['Cache-Control'=>'no-store, no-cache, must-revalidate, max-age=0']) : view('welcome');
        })->where('token', '[A-Za-z0-9]+');
        Route::get('/l/{slug}', function () {
            $frontend = public_path('app.html');
            return is_file($frontend) ? response()->file($frontend, ['Cache-Control'=>'no-store, no-cache, must-revalidate, max-age=0']) : view('welcome');
        })->where('slug', '[A-Za-z0-9]{3,16}');
        Route::get('/p/{token}', function () {
            $frontend = public_path('app.html');
            return is_file($frontend) ? response()->file($frontend, ['Cache-Control'=>'no-store, no-cache, must-revalidate, max-age=0']) : view('welcome');
        })->where('token', '[A-Za-z0-9]{1,8}');
        // لینک پیامکی که گوشی متن یا نشانهٔ چسبیده به آن را هم جزو نشانی گرفته است (/l/abcdبرای یا /r/ABCD.).
        Route::get('/{page}/{glued}', fn (string $page, string $glued) => redirect("/{$page}/".preg_replace('/[^A-Za-z0-9].*$/s', '', $glued)))
            ->where(['page' => '[rlp]', 'glued' => '[A-Za-z0-9]+[^A-Za-z0-9\/].*']);
    });

    // فقط گروه api: statefulApi() برای Origin فرانت‌اند نشست را می‌سازد.
    // اگر web هم اضافه شود StartSession دوبار اجرا می‌شود و بعد از اولین
    // درخواست API کوکی نشست خالی جایگزین می‌شود و کاربر را بیرون می‌اندازد.
    // EnsureClientAppVersion: با «به‌روزرسانی اجباری» پنل مرکزی، برنامهٔ قدیمی مرورگر نمی‌تواند ذخیره کند.
    Route::middleware(['api', \App\Http\Middleware\EnsureClientAppVersion::class])
        ->prefix('api')
        ->group(base_path('routes/api.php'));

    // Separate from the application's credentialed /api CORS policy.
    Route::prefix('external-api/satisfaction/v1/invitations')
        ->middleware('api')
        ->group(function () {
            Route::options('/{token}', [SatisfactionIntegrationController::class, 'options'])->middleware('throttle:60,1');
            Route::get('/{token}', [SatisfactionIntegrationController::class, 'show'])->middleware('throttle:60,1');
            Route::post('/{token}', [SatisfactionIntegrationController::class, 'submit'])->middleware('throttle:10,1');
        });
});

// Read-only patient card for the call-center panel. The Bearer token from Settings → «ارتباط با VoIP»
// names the tenant, so this works on any host (an IP, a central or a tenant domain).
Route::get('external-api/voip/v1/patients/by-phone/{phone}', [VoipPatientController::class, 'show'])
    ->middleware(['api', InitializeTenancyByVoipToken::class, 'tenant.active', 'throttle:120,1']);
Route::post('external-api/voip/v1/call-events', [VoipCallEventController::class, 'receive'])
    ->middleware(['api', InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, 'tenant.active', 'throttle:300,1']);
Route::post('external-api/voip/v1/call-events/{tenantId}', [VoipCallEventController::class, 'receive'])
    ->middleware(['api', InitializeTenancyByVoipWebhook::class, 'tenant.active', 'throttle:300,1']);

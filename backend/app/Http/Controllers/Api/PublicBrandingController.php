<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Support\TenantBrand;
use Illuminate\Http\JsonResponse;

/**
 * برندینگ عمومی tenant (بدون ورود) برای صفحهٔ ورود، favicon و اسپلاش.
 */
class PublicBrandingController extends Controller
{
    public function show(): JsonResponse
    {
        $tenant = tenant();
        $clinicLogo = trim((string) AppSetting::getByKey('company_logo', ''));
        $defaultBrand = TenantBrand::fromTenant($tenant instanceof \App\Models\Tenant ? $tenant : null);
        $brandLogo = TenantBrand::assetPath($defaultBrand);

        return response()->json([
            'clinic_name' => AppSetting::clinicName(),
            'clinic_logo' => $clinicLogo !== '' ? $clinicLogo : null,
            'default_brand' => $defaultBrand,
            'brand_logo' => $brandLogo,
            'effective_logo' => $clinicLogo !== '' ? $clinicLogo : $brandLogo,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}

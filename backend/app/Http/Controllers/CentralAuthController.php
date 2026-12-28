<?php

namespace App\Http\Controllers;

use App\Models\CentralAdmin;
use App\Support\QuickLoginAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CentralAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        if (! Auth::guard('central')->attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_active' => true,
        ], $credentials['remember'] ?? false)) {
            throw ValidationException::withMessages([
                'email' => ['ایمیل یا رمز عبور صحیح نیست.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'ورود با موفقیت انجام شد.',
            'admin' => $this->adminData($request),
        ]);
    }

    /** آیا دکمهٔ «ورود سریع» برای این درخواست نمایش داده شود؟ */
    public function quickLoginStatus(Request $request): JsonResponse
    {
        $available = QuickLoginAccess::allowed($request) && $this->quickLoginAdmin() !== null;

        return response()->json(['available' => $available]);
    }

    /** ورود بدون رمز با مدیر مرکزی؛ فقط روی لوکال / IP مجاز. */
    public function quickLogin(Request $request): JsonResponse
    {
        abort_unless(QuickLoginAccess::allowed($request), 404);
        $admin = $this->quickLoginAdmin();
        abort_unless($admin, 404);

        Auth::guard('central')->login($admin, true);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'ورود با موفقیت انجام شد.',
            'admin' => $this->adminData($request),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['admin' => $this->adminData($request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('central')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'از پنل مدیریت خارج شدید.']);
    }

    private function quickLoginAdmin(): ?CentralAdmin
    {
        $admins = CentralAdmin::query()->where('is_super', true)->where('is_active', true)->orderBy('id');

        return (clone $admins)->where('email', 'admin@central.local')->first() ?? $admins->first();
    }

    private function adminData(Request $request): array
    {
        $admin = $request->user('central');

        return [
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email,
            'is_super' => $admin->is_super,
            'permissions' => $admin->permissions ?? [],
        ];
    }
}

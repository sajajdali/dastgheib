<?php

namespace App\Http\Controllers;

use App\Models\CentralAdmin;
use App\Support\CentralPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** کاربران پنل مدیریت مرکزی؛ فقط مدیر با دسترسی کامل به این مسیرها می‌رسد. */
class CentralAdminUserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'users' => CentralAdmin::query()->orderBy('id')->get()->map(fn (CentralAdmin $user) => $this->data($user)),
            'permissions' => collect(CentralPermissions::LABELS)
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->save($request, new CentralAdmin);

        return response()->json(['message' => 'کاربر ساخته شد.', 'user' => $this->data($user)], 201);
    }

    public function update(Request $request, CentralAdmin $user): JsonResponse
    {
        $user = $this->save($request, $user);

        return response()->json(['message' => 'تغییرات کاربر ذخیره شد.', 'user' => $this->data($user)]);
    }

    private function save(Request $request, CentralAdmin $user): CentralAdmin
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique(CentralAdmin::class, 'email')->ignore($user->id)],
            'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
            'is_super' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(CentralPermissions::LABELS))],
        ], [
            'name.required' => 'نام را وارد کنید.',
            'email.required' => 'ایمیل را وارد کنید.',
            'email.email' => 'ایمیل معتبر نیست.',
            'email.unique' => 'کاربری با این ایمیل وجود دارد.',
            'password.required' => 'رمز عبور را وارد کنید.',
            'password.min' => 'رمز عبور باید دست‌کم ۸ نویسه باشد.',
        ]);

        if (! $data['is_super'] && ! $data['permissions']) {
            throw ValidationException::withMessages(['permissions' => ['دست‌کم یک دسترسی انتخاب کنید.']]);
        }
        // مدیر نمی‌تواند خودش را محدود کند؛ پس همیشه یک مدیر کامل و فعال باقی می‌ماند.
        if ($user->is($request->user('central')) && ! ($data['is_super'] && $data['is_active'])) {
            throw ValidationException::withMessages(['is_super' => ['دسترسی کامل یا فعال‌بودن حساب خودتان را نمی‌توانید بردارید.']]);
        }

        $user->forceFill([
            'name' => trim($data['name']),
            'email' => $data['email'],
            'is_super' => $data['is_super'],
            'is_active' => $data['is_active'],
            'permissions' => $data['is_super'] ? [] : array_values(array_unique($data['permissions'])),
        ]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
            $user->setRememberToken(Str::random(60));
        }
        $user->save();

        return $user;
    }

    private function data(CentralAdmin $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_super' => $user->is_super,
            'is_active' => $user->is_active,
            'permissions' => $user->permissions ?? [],
        ];
    }
}

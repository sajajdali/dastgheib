<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\LandingEvent;
use App\Models\LandingLead;
use App\Models\LandingPage;
use App\Models\LandingWheelSpin;
use App\Services\ModuleSubscriptionService;
use App\Services\PatientImageOptimizer;
use App\Services\PatientPhotoSettings;
use App\Services\TenantStorageService;
use App\Support\PagePasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * صفحهٔ عمومی لندینگ (لینک کوتاه /l/{slug}): نمایش، ثبت آمار، فرم مشتری و گردونهٔ جایزه.
 */
class PublicLandingController extends Controller
{
    public function __construct(
        private ModuleSubscriptionService $modules,
        private PatientImageOptimizer $imageOptimizer,
        private PatientPhotoSettings $photoSettings,
        private TenantStorageService $storage,
    ) {
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActive($slug);
        $clinic = $this->clinicPayload();

        if (PagePasswords::isProtected($page) && ! PagePasswords::isUnlocked($request, $page)) {
            return response()->json([
                'locked' => true,
                'page' => [
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'kind' => \App\Support\FormPages::isForm($page) ? \App\Support\FormPages::KIND : ($page->kind ?: LandingPage::KIND_LANDING),
                    'password_protected' => true,
                ],
                'clinic' => $clinic,
                'booking_enabled' => false,
                'suggested' => [],
            ]);
        }

        if (\App\Support\FormPages::isForm($page)) {
            // فرم داخلی فقط عنوان را عمومی می‌دهد؛ سؤال‌ها بعد از ورود از مسیر احراز هویت‌شده می‌آیند.
            $internal = \App\Support\FormPages::isInternal($page);

            return response()->json([
                'locked' => false,
                'page' => [
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'kind' => \App\Support\FormPages::KIND,
                    'internal' => $internal,
                    'content' => $internal ? ['pages' => []] : \App\Support\FormPages::publicContent($page->content ?: ['pages' => []]),
                    'settings' => $internal ? array_intersect_key($page->settings ?: [], array_flip(['bgColor', 'textColor', 'font'])) : ($page->settings ?: (object) []),
                ],
                'clinic' => $clinic,
                'booking_enabled' => false,
                'suggested' => [],
            ]);
        }
        $suggested = LandingPage::query()
            ->where('is_active', true)->where('is_suggested', true)->whereKeyNot($page->id)
            ->when(\App\Support\CarePages::supported(), fn ($q) => $q->where('kind', $page->kind ?: LandingPage::KIND_LANDING))
            ->orderBy('sort_order')->limit(12)->get(['id', 'title', 'slug', 'content', 'settings'])
            ->map(fn (LandingPage $item) => [
                'title' => $item->title,
                'slug' => $item->slug,
                'cover' => $this->coverOf($item),
                'description' => $item->settings['description'] ?? '',
            ])->values();

        return response()->json([
            'locked' => false,
            'page' => [
                'title' => $page->title,
                'slug' => $page->slug,
                'content' => $this->publicContent($page->content ?: ['containers' => []]),
                'settings' => $page->settings ?: (object) [],
            ],
            'clinic' => $clinic,
            'booking_enabled' => $this->bookingEnabled(),
            'suggested' => $suggested,
        ]);
    }

    /** باز کردن صفحهٔ محافظت‌شده با رمز؛ کوکی کوتاه‌عمر مخصوص همین صفحه ست می‌شود. */
    public function unlock(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActive($slug);
        if (! PagePasswords::isProtected($page)) {
            return $this->show($request, $slug);
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'max:120'],
        ], [
            'password.required' => 'رمز عبور را وارد کنید.',
        ]);

        if (! PagePasswords::checkPassword($page, $data['password'])) {
            throw ValidationException::withMessages(['password' => 'رمز عبور نادرست است.']);
        }

        $response = $this->show(
            Request::create($request->url(), 'GET', [], [PagePasswords::cookieName($page) => PagePasswords::unlockToken($page)]),
            $slug
        );

        return $response->withCookie(PagePasswords::unlockCookie($page));
    }

    public function track(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActive($slug);
        $this->assertUnlocked($request, $page);
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', LandingEvent::TYPES)],
            'visitor' => ['nullable', 'string', 'max:40'],
        ]);
        if ($data['type'] === 'lead') {
            return response()->json(['ok' => true]); // لید فقط از مسیر ثبت فرم شمرده می‌شود.
        }

        // هر بازدیدکننده در هر نوع رویداد حداکثر یک‌بار در ۳۰ دقیقه شمرده می‌شود تا آمار با رفرش باد نکند.
        $visitor = $data['visitor'] ?? substr(sha1((string) $request->ip().'|'.$request->userAgent()), 0, 24);
        $recent = LandingEvent::where('landing_page_id', $page->id)
            ->where('type', $data['type'])->where('visitor', $visitor)
            ->where('created_at', '>=', now()->subMinutes(30))->exists();
        if (! $recent) {
            LandingEvent::create(['landing_page_id' => $page->id, 'type' => $data['type'], 'visitor' => $visitor, 'created_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    public function lead(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActive($slug);
        $this->assertUnlocked($request, $page);
        $request->merge(['phone' => $this->normalizeDigits((string) $request->input('phone'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^(\+?98|0)?9\d{9}$/'],
            'message' => ['nullable', 'string', 'max:1000'],
            'preferred_date' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'in:form,booking'],
            'visitor' => ['nullable', 'string', 'max:40'],
            'photo' => ['nullable', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp,heic,heif'],
            'photos' => ['nullable', 'array', 'max:'.LandingPage::MAX_LEAD_PHOTO_MAX],
            'photos.*' => ['file', 'max:8192', 'mimes:jpg,jpeg,png,webp,heic,heif'],
        ], [
            'name.required' => 'نام را وارد کنید.',
            'phone.required' => 'شمارهٔ موبایل را وارد کنید.',
            'phone.regex' => 'شمارهٔ موبایل معتبر نیست.',
            'photo.max' => 'حجم عکس بیشتر از ۸ مگابایت است.',
            'photo.mimes' => 'فرمت عکس مجاز نیست.',
            'photos.max' => 'تعداد عکس‌ها بیشتر از حد مجاز است.',
            'photos.*.max' => 'حجم عکس بیشتر از ۸ مگابایت است.',
            'photos.*.mimes' => 'فرمت عکس مجاز نیست.',
        ]);

        if (($data['source'] ?? 'form') === 'booking' && ! $this->bookingEnabled()) {
            throw ValidationException::withMessages(['source' => 'وقت‌دهی آنلاین برای این مرکز فعال نیست.']);
        }

        $phone = '0'.substr($data['phone'], -10);
        // ثبت تکراری همان شماره در ۱۰ دقیقه، لید جدید نمی‌سازد.
        $duplicate = LandingLead::where('landing_page_id', $page->id)->where('phone', $phone)
            ->where('created_at', '>=', now()->subMinutes(10))->first();
        if ($duplicate) {
            return response()->json(['ok' => true, 'message' => $this->thankYou($page)]);
        }

        $photos = $this->incomingPhotos($request);
        $photoLimit = $page->leadPhotoLimit();
        if ($photos && $photoLimit < 1) {
            throw ValidationException::withMessages(['photos' => 'این فرم عکس نمی‌پذیرد.']);
        }
        if (count($photos) > $photoLimit) {
            throw ValidationException::withMessages(['photos' => "حداکثر {$photoLimit} عکس می‌توانید بفرستید."]);
        }

        $photoPaths = $this->storeLeadPhotos($page, $photos);

        LandingLead::create([
            'landing_page_id' => $page->id,
            'source' => $data['source'] ?? 'form',
            'name' => trim($data['name']),
            'phone' => $phone,
            'photo_path' => $photoPaths[0] ?? null,
            'photo_paths' => $photoPaths ?: null,
            'message' => $data['message'] ?? null,
            'preferred_date' => $data['preferred_date'] ?? null,
            'visitor' => $data['visitor'] ?? null,
            'status' => 'new',
        ]);
        LandingEvent::create(['landing_page_id' => $page->id, 'type' => 'lead', 'visitor' => $data['visitor'] ?? null, 'created_at' => now()]);

        return response()->json(['ok' => true, 'message' => $this->thankYou($page)]);
    }

    public function spin(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActive($slug);
        $this->assertUnlocked($request, $page);
        $request->merge(['phone' => $this->normalizeDigits((string) $request->input('phone'))]);
        $data = $request->validate([
            'element_id' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^(\+?98|0)?9\d{9}$/'],
            'visitor' => ['nullable', 'string', 'max:40'],
        ], [
            'name.required' => 'نام را وارد کنید.',
            'phone.required' => 'شمارهٔ موبایل را وارد کنید.',
            'phone.regex' => 'شمارهٔ موبایل معتبر نیست.',
        ]);

        $wheel = $this->findElement($page->content ?: [], $data['element_id'], 'wheel');
        $segments = array_values(array_filter($wheel['props']['segments'] ?? [], fn ($s) => is_array($s) && trim((string) ($s['label'] ?? '')) !== ''));
        abort_if(count($segments) < 2, 422, 'گردونه تنظیم نشده است.');

        $phone = '0'.substr($data['phone'], -10);
        $existing = LandingWheelSpin::where('landing_page_id', $page->id)
            ->where('element_id', $data['element_id'])->where('phone', $phone)->first();
        if ($existing) {
            $index = $this->segmentIndex($segments, $existing->prize);
            $matched = $segments[$index] ?? [];
            $won = $existing->is_win
                && ! (trim((string) ($matched['label'] ?? '')) === $existing->prize && LandingWheelSpin::isEmptySegment($matched));
            return response()->json([
                'already' => true,
                'index' => $index,
                'prize' => $existing->prize,
                'win' => $won,
                'code' => $won ? $existing->code : null,
                'expires_at' => $won ? $existing->expires_at?->toIso8601String() : null,
                'expired' => $won && $existing->is_expired,
                'message' => 'این شماره قبلاً در گردونه شرکت کرده است.',
            ]);
        }

        $index = $this->pickWeighted($segments);
        $prize = trim((string) $segments[$index]['label']);
        $isWin = ! LandingWheelSpin::isEmptySegment($segments[$index]);

        $expiresAt = $isWin ? LandingWheelSpin::expiryFor(LandingWheelSpin::validDays($segments[$index])) : null;
        $spin = DB::transaction(function () use ($page, $data, $phone, $prize, $isWin, $expiresAt) {
            $code = $isWin ? $this->uniqueCode() : 'X'.$this->uniqueCode();
            return LandingWheelSpin::create([
                'landing_page_id' => $page->id,
                'element_id' => $data['element_id'],
                'name' => trim($data['name']),
                'phone' => $phone,
                'prize' => $prize,
                'code' => $code,
                ...(\Illuminate\Support\Facades\Schema::hasColumn('landing_wheel_spins', 'expires_at') ? ['expires_at' => $expiresAt] : []),
            ]);
        });

        LandingEvent::create(['landing_page_id' => $page->id, 'type' => 'wheel_spin', 'visitor' => $data['visitor'] ?? null, 'created_at' => now()]);
        if ($isWin && ! LandingLead::where('landing_page_id', $page->id)->where('phone', $phone)->exists()) {
            LandingLead::create([
                'landing_page_id' => $page->id,
                'source' => 'wheel',
                'name' => trim($data['name']),
                'phone' => $phone,
                'message' => "برندهٔ گردونه: {$prize} — کد {$spin->code}",
                'visitor' => $data['visitor'] ?? null,
            ]);
        }

        return response()->json([
            'already' => false,
            'index' => $index,
            'prize' => $prize,
            'win' => $isWin,
            'code' => $isWin ? $spin->code : null,
            'expires_at' => $spin->expires_at?->toIso8601String(),
        ]);
    }

    // ----------------------------------------------------------------- helpers

    /** @return list<UploadedFile> */
    private function incomingPhotos(Request $request): array
    {
        $files = [];
        foreach ((array) $request->file('photos', []) as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }
        if ($request->hasFile('photo') && $request->file('photo') instanceof UploadedFile) {
            $files[] = $request->file('photo');
        }

        return $files;
    }

    /**
     * عکس‌های فرم با PatientImageOptimizer ذخیره می‌شوند و سهمیهٔ فضای همان tenant چک می‌شود.
     *
     * @param  list<UploadedFile>  $photos
     * @return list<string>
     */
    private function storeLeadPhotos(LandingPage $page, array $photos): array
    {
        if (! $photos) {
            return [];
        }

        $incoming = 0;
        foreach ($photos as $file) {
            $incoming += (int) $file->getSize();
        }

        $store = function () use ($page, $photos, $incoming) {
            $this->assertLeadPhotoQuota($incoming);

            $settings = $this->photoSettings->current();
            $stored = [];
            try {
                foreach ($photos as $file) {
                    $result = $this->imageOptimizer->store($file, "landing/leads/{$page->id}", $settings);
                    $stored[] = $result['path'];
                }
            } catch (\Throwable $exception) {
                foreach ($stored as $path) {
                    Storage::disk('public')->delete($path);
                }
                throw $exception;
            }

            $this->reconcileLeadStorage();

            return $stored;
        };

        $tenantId = $this->tenantId();
        if ($tenantId === '') {
            return $store();
        }

        $central = DB::connection(config('tenancy.database.central_connection'));
        $this->storage->ensureRow($tenantId);

        return $central->transaction(function () use ($central, $tenantId, $store) {
            $central->table('central_tenant_storage')->where('tenant_id', $tenantId)->lockForUpdate()->first();

            return $store();
        });
    }

    private function tenantId(): string
    {
        return tenant() ? (string) tenant()->getTenantKey() : '';
    }

    private function assertLeadPhotoQuota(int $incoming): void
    {
        $tenantId = $this->tenantId();
        if ($tenantId === '' || $incoming <= 0) {
            return;
        }

        $summary = $this->storage->summary($tenantId);
        if (! $summary['scanned_at']) {
            $summary = $this->storage->reconcileCurrentTenant();
        }
        if ($summary['used_bytes'] >= $summary['quota_bytes'] || $summary['used_bytes'] + $incoming > $summary['quota_bytes']) {
            throw ValidationException::withMessages([
                'photos' => 'فضای ذخیره‌سازی این مرکز کافی نیست. می‌توانید فرم را بدون عکس ارسال کنید.',
            ]);
        }
    }

    private function reconcileLeadStorage(): void
    {
        if ($this->tenantId() === '') {
            return;
        }
        $this->storage->reconcileCurrentTenant();
    }

    private function findActive(string $slug): LandingPage
    {
        $page = LandingPage::where('slug', strtolower($slug))->first();
        abort_unless($page && $page->is_active, 404, 'این صفحه در دسترس نیست.');

        return $page;
    }

    private function assertUnlocked(Request $request, LandingPage $page): void
    {
        if (PagePasswords::isProtected($page) && ! PagePasswords::isUnlocked($request, $page)) {
            abort(response()->json([
                'message' => 'این صفحه با رمز عبور محافظت شده است.',
                'code' => 'page_locked',
                'locked' => true,
            ], 403));
        }
    }

    private function clinicPayload(): array
    {
        $logo = (string) AppSetting::getByKey('company_logo', '');

        return [
            'name' => AppSetting::clinicName(),
            'logo_url' => $logo === '' ? '' : (parse_url($logo, PHP_URL_PATH) ?: $logo),
            'phone' => (string) AppSetting::getByKey('clinic_phone', ''),
        ];
    }

    private function bookingEnabled(): bool
    {
        return app()->environment('local') || $this->modules->tenantHasModule(tenant(), 'booking');
    }

    private function thankYou(LandingPage $page): string
    {
        $text = trim((string) ($page->settings['thankYou'] ?? ''));

        return $text !== '' ? $text : 'اطلاعات شما ثبت شد. همکاران ما به‌زودی با شما تماس می‌گیرند.';
    }

    /** وزن جایزه‌ها برای بازدیدکننده ارسال نمی‌شود. */
    private function publicContent(array $content): array
    {
        foreach (($content['containers'] ?? []) as $ci => $container) {
            foreach (($container['columns'] ?? []) as $col => $elements) {
                foreach ($elements as $ei => $element) {
                    if (($element['type'] ?? '') === 'wheel') {
                        foreach (($element['props']['segments'] ?? []) as $si => $segment) {
                            unset($content['containers'][$ci]['columns'][$col][$ei]['props']['segments'][$si]['weight']);
                        }
                    }
                }
            }
        }

        return $content;
    }

    private function findElement(array $content, string $id, string $type): array
    {
        foreach (($content['containers'] ?? []) as $container) {
            foreach (($container['columns'] ?? []) as $elements) {
                foreach ($elements as $element) {
                    if (($element['id'] ?? null) === $id && ($element['type'] ?? null) === $type) {
                        return $element;
                    }
                }
            }
        }
        abort(404, 'گردونه پیدا نشد.');
    }

    private function pickWeighted(array $segments): int
    {
        $weights = array_map(fn ($s) => max(0, (int) ($s['weight'] ?? 1)), $segments);
        $total = array_sum($weights);
        if ($total <= 0) {
            return random_int(0, count($segments) - 1);
        }
        $roll = random_int(1, $total);
        foreach ($weights as $i => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $i;
            }
        }

        return count($segments) - 1;
    }

    private function segmentIndex(array $segments, string $prize): int
    {
        foreach ($segments as $i => $segment) {
            if (trim((string) ($segment['label'] ?? '')) === $prize) {
                return $i;
            }
        }

        return 0;
    }

    private function uniqueCode(): string
    {
        // بدون X تا کد برنده هیچ‌وقت با پیشوند کد پوچ اشتباه نشود
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (LandingWheelSpin::where('code', $code)->orWhere('code', 'X'.$code)->exists());

        return $code;
    }

    private function normalizeDigits(string $value): string
    {
        $value = strtr($value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        return preg_replace('/[^\d+]/', '', $value) ?? '';
    }

    private function coverOf(LandingPage $page): ?string
    {
        foreach (($page->content['containers'] ?? []) as $container) {
            foreach (($container['columns'] ?? []) as $column) {
                foreach ($column as $element) {
                    if (($element['type'] ?? '') === 'cover' && ! empty($element['props']['slides'][0]['url'])) {
                        return $element['props']['slides'][0]['url'];
                    }
                    if (($element['type'] ?? '') === 'image' && ! empty($element['props']['url'])) {
                        return $element['props']['url'];
                    }
                }
            }
        }

        return null;
    }
}

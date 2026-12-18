<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\CentralModuleSubscription;
use App\Models\LandingEvent;
use App\Models\LandingLead;
use App\Models\LandingMedia;
use App\Models\LandingPage;
use App\Models\LandingWheelSpin;
use App\Services\ModuleSubscriptionService;
use App\Services\TenantStorageService;
use App\Support\ActivityLogger;
use App\Support\CarePages;
use App\Support\FormPages;
use App\Support\PageOffers;
use App\Models\FormResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * مدیریت لندینگ‌ها در پنل کلینیک: لیست، ویرایشگر، آپلود رسانه، لیدها، برنده‌های گردونه و گزارش.
 */
class LandingPageController extends Controller
{
    /** هر واحد خرید ماژول «لندینگ خدمات» اجازهٔ ساخت این تعداد صفحه را می‌دهد. */
    public const PAGES_PER_UNIT = 4;

    /** سقف حجم (بایت) هر نوع رسانه و کل رسانه‌های یک صفحه تا صفحه برای موبایل سنگین نشود. */
    public const MAX_BYTES = [
        'image' => 6 * 1024 * 1024,
        'video' => 60 * 1024 * 1024,
        'audio' => 15 * 1024 * 1024,
    ];
    public const MAX_PAGE_BYTES = 120 * 1024 * 1024;

    public function __construct(
        private ModuleSubscriptionService $modules,
        private TenantStorageService $storage,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $kind = $this->requestKind($request);
        $this->authorizeKind($request, $kind, 'view');
        $isForm = $kind === FormPages::KIND;
        $visible = $isForm ? FormPages::visibleIds($request->user()) : null;
        $pages = $this->ofKind(LandingPage::query(), $kind)
            ->when($visible !== null, fn ($q) => $q->whereIn('id', $visible))
            ->when($isForm, fn ($q) => $q->with('creator:id,name,profile_photo_path'))
            ->orderBy('sort_order')->orderByDesc('id')
            ->get(['id', 'title', 'slug', 'is_active', 'is_suggested', 'settings', 'content', 'updated_at', 'created_at', 'created_by']);

        $ids = $pages->pluck('id');
        $views = LandingEvent::query()->whereIn('landing_page_id', $ids)->where('type', 'view')
            ->select('landing_page_id', DB::raw('count(*) as c'))->groupBy('landing_page_id')->pluck('c', 'landing_page_id');
        $leads = LandingLead::query()->whereIn('landing_page_id', $ids)
            ->select('landing_page_id', DB::raw('count(*) as c'))->groupBy('landing_page_id')->pluck('c', 'landing_page_id');
        $responses = $isForm ? FormResponse::query()->whereIn('landing_page_id', $ids)
            ->select('landing_page_id', DB::raw('count(*) as c'))->groupBy('landing_page_id')->pluck('c', 'landing_page_id') : collect();

        return response()->json([
            'pages' => $pages->map(fn (LandingPage $page) => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'is_active' => $page->is_active,
                'is_suggested' => $page->is_suggested,
                'cover' => $this->coverOf($page),
                'bg_color' => $page->settings['bgColor'] ?? null,
                'views' => (int) ($views[$page->id] ?? 0),
                'leads' => (int) ($leads[$page->id] ?? 0),
                'updated_at' => $page->updated_at?->toIso8601String(),
                'created_at' => $page->created_at?->toIso8601String(),
                'description' => $page->settings['description'] ?? '',
                'offer' => PageOffers::normalize($page->settings['offer'] ?? null),
                ...($isForm ? [
                    'responses' => (int) ($responses[$page->id] ?? 0),
                    'audience' => $page->settings['audience'] ?? 'public',
                    'topic' => $page->settings['topic'] ?? '',
                    'quiz' => (bool) ($page->settings['quiz'] ?? false),
                    'score_value' => (float) ($page->settings['scoreValue'] ?? 0),
                    'my_level' => FormPages::levelOf($request->user(), $page),
                    'creator' => $page->creator ? ['id' => $page->creator->id, 'name' => $page->creator->name, 'avatar' => $page->creator->avatar_url] : null,
                ] : []),
            ])->values(),
            'quota' => $this->quota($kind),
        ]);
    }

    public function show(Request $request, LandingPage $landingPage): JsonResponse
    {
        $kind = $this->pageKind($landingPage);
        $this->authorizeKind($request, $kind, 'view', $landingPage);

        return response()->json([
            'page' => $this->present($landingPage, $request),
            'quota' => $this->quota($kind),
            'context' => $this->context($kind),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'settings' => ['nullable', 'array'],
        ]);
        $kind = $this->requestKind($request);
        $this->authorizeKind($request, $kind, 'manage');

        $quota = $this->quota($kind);
        if ($quota['limit'] !== null && $quota['used'] >= $quota['limit']) {
            return response()->json([
                'message' => "سقف ساخت صفحه ({$quota['limit']} صفحه) پر شده است. برای صفحات بیشتر ماژول را ارتقا دهید.",
                'code' => 'landing_limit',
                'quota' => $quota,
            ], 422);
        }

        $page = LandingPage::create([
            'title' => $data['title'],
            'slug' => LandingPage::generateSlug(),
            ...(CarePages::supported() ? ['kind' => $kind] : []),
            'content' => $kind === FormPages::KIND ? FormPages::sanitizeContent((array) $request->input('content', [])) : ['containers' => []],
            'settings' => $this->sanitizeSettings($data['settings'] ?? []),
            'is_active' => true,
            'created_by' => $request->user()?->id,
            'sort_order' => (int) LandingPage::max('sort_order') + 1,
        ]);
        ActivityLogger::manual('created', $this->logSection($kind), $page, [], ['title' => $page->title]);

        return response()->json(['page' => $this->present($page, $request), 'quota' => $this->quota($kind)], 201);
    }

    public function update(Request $request, LandingPage $landingPage): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'content' => ['sometimes', 'array'],
            'settings' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
            'is_suggested' => ['sometimes', 'boolean'],
            'password_protected' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', 'min:1', 'max:120'],
            'clear_password' => ['sometimes', 'boolean'],
            'updated_at' => ['nullable', 'string'],
        ]);
        $kind = $this->pageKind($landingPage);
        $this->authorizeKind($request, $kind, 'manage', $landingPage);

        // دو نفر هم‌زمان: اگر نسخهٔ سرور جدیدتر است، ذخیره رد می‌شود تا کار دیگری پاک نشود.
        if (! empty($data['updated_at']) && array_key_exists('content', $data)
            && $landingPage->updated_at && $landingPage->updated_at->toIso8601String() !== $data['updated_at']) {
            return response()->json([
                'message' => 'این صفحه در این فاصله توسط کاربر دیگری ذخیره شده است. صفحه را دوباره باز کنید.',
                'code' => 'landing_conflict',
            ], 409);
        }

        if (array_key_exists('content', $data)) {
            $data['content'] = $this->sanitizeContent($data['content'], $kind);
        }
        if (array_key_exists('settings', $data)) {
            $data['settings'] = $this->sanitizeSettings($data['settings']);
        }
        unset($data['updated_at']);

        $passwordFields = [
            'password_protected' => $data['password_protected'] ?? null,
            'password' => $data['password'] ?? null,
            'clear_password' => $data['clear_password'] ?? null,
        ];
        unset($data['password'], $data['clear_password'], $data['password_protected']);

        $wasActive = $landingPage->is_active;
        $landingPage->fill($data);
        \App\Support\PagePasswords::applyFromRequest($landingPage, array_filter(
            $passwordFields,
            fn ($v, $k) => $k === 'password' ? is_string($v) && $v !== '' : $v !== null,
            ARRAY_FILTER_USE_BOTH
        ));
        $landingPage->save();
        if (array_key_exists('is_active', $data) && $wasActive !== $landingPage->is_active) {
            ActivityLogger::manual('updated', $this->logSection($kind), $landingPage, ['is_active' => $wasActive], ['is_active' => $landingPage->is_active]);
        }
        if ($this->cleanupOrphanMedia($landingPage)) {
            $this->reconcileStorage();
        }

        return response()->json(['page' => $this->present($landingPage->fresh(), $request)]);
    }

    public function duplicate(Request $request, LandingPage $landingPage): JsonResponse
    {
        $kind = $this->pageKind($landingPage);
        $this->authorizeKind($request, $kind, 'manage', $landingPage);
        if ($kind === FormPages::KIND) {
            $this->authorizeKind($request, $kind, 'manage');
        }
        $quota = $this->quota($kind);
        if ($quota['limit'] !== null && $quota['used'] >= $quota['limit']) {
            return response()->json(['message' => 'سقف ساخت صفحه پر شده است.', 'code' => 'landing_limit', 'quota' => $quota], 422);
        }

        $copy = LandingPage::create([
            'title' => mb_substr($landingPage->title.' (کپی)', 0, 120),
            'slug' => LandingPage::generateSlug(),
            ...(CarePages::supported() ? ['kind' => $kind] : []),
            'content' => $landingPage->content,
            'settings' => $landingPage->settings,
            'is_active' => false,
            // کپی بدون رمز؛ ادمین باید دوباره رمز بگذارد تا لینک تصادفی قفل نشود.
            'password_protected' => false,
            'page_password' => null,
            'created_by' => $request->user()?->id,
            'sort_order' => (int) LandingPage::max('sort_order') + 1,
        ]);

        // رسانه‌ها مشترک‌اند؛ مالکیت جدید ثبت می‌شود تا حذف صفحهٔ اصلی فایل‌های کپی را پاک نکند.
        foreach (LandingMedia::where('landing_page_id', $landingPage->id)->get() as $media) {
            if (str_contains(json_encode($copy->content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $media->path)) {
                LandingMedia::create([...$media->only(['kind', 'path', 'mime', 'size']), 'landing_page_id' => $copy->id]);
            }
        }

        if ($kind === FormPages::KIND) {
            foreach (DB::table('landing_page_access')->where('landing_page_id', $landingPage->id)->get() as $row) {
                DB::table('landing_page_access')->insert(['landing_page_id' => $copy->id, 'user_id' => $row->user_id, 'level' => $row->level, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return response()->json(['page' => $this->present($copy, $request), 'quota' => $this->quota($kind)], 201);
    }

    public function destroy(Request $request, LandingPage $landingPage): JsonResponse
    {
        $kind = $this->pageKind($landingPage);
        $this->authorizeKind($request, $kind, $kind === FormPages::KIND ? 'owner' : 'manage', $landingPage);
        $paths = LandingMedia::where('landing_page_id', $landingPage->id)->pluck('path');
        if ($kind === FormPages::KIND) {
            $leadPhotosFromForms = FormResponse::where('landing_page_id', $landingPage->id)->get()
                ->flatMap(fn (FormResponse $r) => $r->storedPaths());
        }
        $leadPhotos = LandingLead::where('landing_page_id', $landingPage->id)->get()
            ->flatMap(fn (LandingLead $lead) => $lead->storedPhotoPaths());
        ActivityLogger::manual('deleted', $this->logSection($kind), $landingPage, ['title' => $landingPage->title]);
        if ($kind === CarePages::KIND && \Illuminate\Support\Facades\Schema::hasColumn('inventories', 'care_page_id')) {
            // خدمتی که این صفحه را داشت، دیگر صفحهٔ مراقبتی ندارد (لینک مرده پیامک نشود).
            \App\Models\Inventory::query()->where('care_page_id', $landingPage->id)->update(['care_page_id' => null]);
        }
        $landingPage->delete();

        foreach ($paths as $path) {
            if (! LandingMedia::where('path', $path)->exists()) {
                Storage::disk('public')->delete($path);
            }
        }
        foreach ([...$leadPhotos, ...($leadPhotosFromForms ?? [])] as $path) {
            Storage::disk('public')->delete($path);
        }
        $this->reconcileStorage();

        return response()->json(['ok' => true, 'quota' => $this->quota($kind)]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $kind = $this->requestKind($request);
        $this->authorizeKind($request, $kind, 'manage');
        foreach (array_values($ids) as $index => $id) {
            $this->ofKind(LandingPage::whereKey($id), $kind)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['ok' => true]);
    }

    public function upload(Request $request, LandingPage $landingPage): JsonResponse
    {
        $this->authorizeKind($request, $this->pageKind($landingPage), 'manage', $landingPage);
        $request->validate([
            'file' => ['required', 'file'],
            'kind' => ['required', 'in:image,video,audio'],
        ]);
        $kind = $request->input('kind');
        $file = $request->file('file');
        $mime = (string) $file->getMimeType();

        $allowed = [
            'image' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'],
            'video' => ['video/mp4', 'video/webm', 'video/quicktime'],
            'audio' => ['audio/mpeg', 'audio/mp3', 'audio/mp4', 'audio/x-m4a', 'audio/aac', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/webm', 'video/webm'],
        ];
        if (! in_array($mime, $allowed[$kind], true)) {
            throw ValidationException::withMessages(['file' => 'فرمت فایل برای این المان مجاز نیست.']);
        }

        $size = (int) $file->getSize();
        if ($size > self::MAX_BYTES[$kind]) {
            $mb = (int) round(self::MAX_BYTES[$kind] / 1024 / 1024);
            throw ValidationException::withMessages(['file' => "حجم فایل بیشتر از {$mb} مگابایت است. لطفاً فایل سبک‌تری انتخاب کنید."]);
        }

        $pageBytes = (int) LandingMedia::where('landing_page_id', $landingPage->id)->sum('size');
        if ($pageBytes + $size > self::MAX_PAGE_BYTES) {
            throw ValidationException::withMessages(['file' => 'مجموع حجم رسانه‌های این صفحه از ۱۲۰ مگابایت بیشتر می‌شود. چند فایل را حذف یا سبک‌تر کنید تا صفحه سنگین نشود.']);
        }

        $this->assertStorageAvailable($size, 'file');

        $path = $file->store("landing/{$landingPage->id}", 'public');
        $media = LandingMedia::create([
            'landing_page_id' => $landingPage->id,
            'kind' => $kind,
            'path' => $path,
            'mime' => $mime,
            'size' => $size,
        ]);

        $this->reconcileStorage();

        return response()->json([
            'url' => $media->url,
            'path' => $path,
            'size' => $size,
            'page_bytes' => $pageBytes + $size,
            'page_limit_bytes' => self::MAX_PAGE_BYTES,
        ], 201);
    }

    public function stats(Request $request, LandingPage $landingPage): JsonResponse
    {
        $this->authorizeKind($request, $this->pageKind($landingPage), 'report', $landingPage);
        $days = max(1, min(365, (int) $request->query('days', 30)));
        $from = now()->subDays($days)->startOfDay();

        $base = LandingEvent::query()->where('landing_page_id', $landingPage->id)->where('created_at', '>=', $from);
        $counts = (clone $base)->select('type', DB::raw('count(*) as total'), DB::raw('count(distinct visitor) as uniq'))
            ->groupBy('type')->get()->keyBy('type');

        $daily = (clone $base)->where('type', 'view')
            ->select(DB::raw('date(created_at) as d'), DB::raw('count(*) as c'))
            ->groupBy('d')->orderBy('d')->pluck('c', 'd');

        $metric = fn (string $type, string $field = 'total') => (int) ($counts[$type]->{$field} ?? 0);
        $leadQuery = LandingLead::where('landing_page_id', $landingPage->id)->where('created_at', '>=', $from);
        $leads = (clone $leadQuery)->count();
        $people = (int) (clone $leadQuery)->distinct()->count('phone'); // هر شخص یک‌بار در نرخ تبدیل
        $visitors = $metric('view', 'uniq');

        return response()->json([
            'days' => $days,
            'metrics' => [
                'views' => $metric('view'),
                'visitors' => $visitors,
                'leads' => $leads,
                'conversion' => $visitors > 0 ? min(100, round($people * 100 / $visitors, 1)) : 0,
                'video_plays' => $metric('video_play'),
                'audio_plays' => $metric('audio_play'),
                'button_clicks' => $metric('button_click'),
                'call_clicks' => $metric('call_click'),
                'social_clicks' => $metric('social_click'),
                'location_clicks' => $metric('location_click'),
                'wheel_spins' => $metric('wheel_spin'),
            ],
            'daily' => $daily,
            ...($this->pageKind($landingPage) === FormPages::KIND ? ['responses' => FormResponse::where('landing_page_id', $landingPage->id)->where('created_at', '>=', $from)->count()] : []),
        ]);
    }

    public function leads(Request $request): JsonResponse
    {
        $query = LandingLead::query()
            ->with('landingPage:id,title,slug,is_active')
            ->whereHas('landingPage', fn ($q) => $q->where('is_active', true))
            ->orderByDesc('id');

        if ($request->filled('landing_page_id')) {
            $query->where('landing_page_id', (int) $request->query('landing_page_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('consultant')) {
            $query->where('consultant', $request->query('consultant'));
        }
        if ($request->boolean('with_photo')) {
            $query->where(function ($q) {
                $q->where(function ($legacy) {
                    $legacy->whereNotNull('photo_path')->where('photo_path', '<>', '');
                })->orWhere(function ($many) {
                    $many->whereNotNull('photo_paths')->where('photo_paths', '<>', '[]')->where('photo_paths', '<>', '');
                });
            });
        }
        if ($request->filled('q')) {
            $term = '%'.trim((string) $request->query('q')).'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('phone', 'like', $term));
        }

        $leads = $query->limit(500)->get();

        return response()->json([
            'leads' => $leads,
            'new_count' => LandingLead::where('status', 'new')
                ->whereHas('landingPage', fn ($q) => $q->where('is_active', true))->count(),
            'pages' => $this->ofKind(LandingPage::query(), LandingPage::KIND_LANDING)->orderBy('sort_order')->get(['id', 'title', 'is_active']),
        ]);
    }

    public function updateLead(Request $request, LandingLead $landingLead): JsonResponse
    {
        $data = $request->validate([
            'consultant' => ['nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'in:new,contacted,booked,not_interested'],
            'note' => ['nullable', 'string', 'max:2000'],
            'follow_up_date' => ['nullable', 'date'],
        ]);
        $landingLead->fill($data)->save();

        return response()->json(['lead' => $landingLead->load('landingPage:id,title,slug,is_active')]);
    }

    public function destroyLead(LandingLead $landingLead): JsonResponse
    {
        foreach ($landingLead->storedPhotoPaths() as $path) {
            Storage::disk('public')->delete($path);
        }
        $landingLead->delete();
        $this->reconcileStorage();

        return response()->json(['ok' => true]);
    }

    public function spins(Request $request): JsonResponse
    {
        $query = LandingWheelSpin::query()->with('landingPage:id,title')->orderByDesc('id');
        if ($request->filled('landing_page_id')) {
            $query->where('landing_page_id', (int) $request->query('landing_page_id'));
        }
        if ($request->filled('q')) {
            $raw = trim((string) $request->query('q'));
            $term = '%'.$raw.'%';
            $query->where(fn ($q) => $q->where('code', strtoupper($raw))->orWhere('name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('code', 'like', strtoupper($term)));
        }

        return response()->json(['spins' => $query->limit(500)->get()]);
    }

    public function redeemSpin(Request $request, LandingWheelSpin $landingWheelSpin): JsonResponse
    {
        $redeemed = $request->boolean('redeemed', true);
        abort_if($redeemed && ! $landingWheelSpin->is_win, 422, 'این کد مربوط به یک چرخش پوچ است و تخفیفی ندارد.');
        abort_if($redeemed && $landingWheelSpin->is_expired, 422, 'مهلت استفاده از این جایزه تمام شده و منقضی شده است.');
        $landingWheelSpin->update(['redeemed_at' => $redeemed ? now() : null]);

        return response()->json(['spin' => $landingWheelSpin]);
    }

    // ----------------------------------------------------------------- helpers

    private function present(LandingPage $page, ?Request $request = null): array
    {
        $kind = $this->pageKind($page);

        return [
            ...($kind === FormPages::KIND ? ['my_level' => FormPages::levelOf($request?->user(), $page), 'created_by' => $page->created_by] : []),
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'kind' => $this->pageKind($page),
            'content' => $page->content ?: ($kind === FormPages::KIND ? ['pages' => []] : ['containers' => []]),
            'settings' => $page->settings ?: (object) [],
            'is_active' => $page->is_active,
            'is_suggested' => $page->is_suggested,
            ...\App\Support\PagePasswords::adminFlags($page),
            'updated_at' => $page->updated_at?->toIso8601String(),
            'media_bytes' => (int) LandingMedia::where('landing_page_id', $page->id)->sum('size'),
            'media_limit_bytes' => self::MAX_PAGE_BYTES,
        ];
    }

    /** اطلاعات لازم ویرایشگر: ماژول وقت‌دهی، شمارهٔ مرکز، موقعیت مرکز. */
    private function context(string $kind = LandingPage::KIND_LANDING): array
    {
        return [
            'kind' => $kind,
            'allowed_elements' => $kind === CarePages::KIND ? CarePages::ELEMENTS : ($kind === FormPages::KIND ? ['cover', 'image'] : null),
            'booking_enabled' => $kind === LandingPage::KIND_LANDING && $this->moduleOn('booking'),
            'landings' => $kind === FormPages::KIND ? $this->ofKind(LandingPage::query(), LandingPage::KIND_LANDING)->where('is_active', true)->orderBy('sort_order')->get(['title', 'slug']) : [],
            'clinic_name' => AppSetting::clinicName(),
            'clinic_phone' => (string) AppSetting::getByKey('clinic_phone', ''),
            'clinic_latitude' => (string) AppSetting::getByKey('clinic_latitude', ''),
            'clinic_longitude' => (string) AppSetting::getByKey('clinic_longitude', ''),
            'clinic_address' => (string) AppSetting::getByKey('clinic_address', ''),
            'clinic_instagram_url' => (string) AppSetting::getByKey('clinic_instagram_url', ''),
            'max_bytes' => self::MAX_BYTES,
        ];
    }

    public function quota(string $kind = LandingPage::KIND_LANDING): array
    {
        $used = $this->ofKind(LandingPage::query(), $kind)->count();
        // سقف «هر ۴ صفحه» فقط مال ماژول لندینگ خدمات است؛ صفحه‌های مراقبتی با خرید ماژول مراقبت‌ها محدودیت تعداد ندارند.
        if ($kind === CarePages::KIND || $kind === FormPages::KIND) {
            return ['used' => $used, 'limit' => null, 'units' => null, 'per_unit' => null];
        }
        $override = (int) AppSetting::getByKey('landing_page_limit', 0);
        if ($override > 0) {
            return ['used' => $used, 'limit' => $override, 'units' => null, 'per_unit' => self::PAGES_PER_UNIT];
        }
        if ($this->isLocal()) {
            return ['used' => $used, 'limit' => null, 'units' => null, 'per_unit' => self::PAGES_PER_UNIT];
        }

        $units = 0;
        $tenantId = tenant() ? (string) tenant()->getTenantKey() : null;
        if ($tenantId) {
            // هر خرید یک‌بارهٔ ماژول یک واحد است؛ خرید بعدی ردیف قبلی را «منقضی» علامت می‌زند ولی واحدش باقی می‌ماند.
            $units = CentralModuleSubscription::query()
                ->where('tenant_id', $tenantId)
                ->where('module_key', 'service_landing')
                ->where(fn ($q) => $q
                    ->where(fn ($oneTime) => $oneTime->where('billing_period', 'one_time')->whereNull('expires_at'))
                    ->orWhere(fn ($active) => $active->where('status', CentralModuleSubscription::STATUS_ACTIVE)->where('expires_at', '>=', now())))
                ->count();
        }
        if ($units === 0 && $this->moduleOn('service_landing')) {
            $units = 1; // فعال‌سازی دستی توسط مدیر کل = یک واحد
        }

        return ['used' => $used, 'limit' => $units * self::PAGES_PER_UNIT, 'units' => $units, 'per_unit' => self::PAGES_PER_UNIT];
    }

    private function moduleOn(string $key): bool
    {
        return $this->isLocal() || $this->modules->tenantHasModule(tenant(), $key);
    }

    private function isLocal(): bool
    {
        return app()->environment('local');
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

    /**
     * محتوای ویرایشگر JSON است و در فرانت فقط با متن (نه HTML) رندر می‌شود؛
     * اینجا ساختار و اندازه کنترل و لینک‌های خطرناک (javascript:) حذف می‌شوند.
     */
    private function sanitizeContent(array $content, string $kind = LandingPage::KIND_LANDING): array
    {
        if ($kind === FormPages::KIND) {
            $content = FormPages::sanitizeContent($content);
            $pages = $content['pages'];
            array_walk_recursive($pages, function (&$value, $key) {
                if (is_string($value) && in_array($key, ['href', 'link', 'url', 'src'], true)) {
                    $trimmed = strtolower(preg_replace('/\s+/', '', $value));
                    if (str_starts_with($trimmed, 'javascript:') || str_starts_with($trimmed, 'data:text') || str_starts_with($trimmed, 'vbscript:')) {
                        $value = '';
                    }
                }
            });
            if (strlen((string) json_encode($pages)) > 1_500_000) {
                throw ValidationException::withMessages(['content' => 'حجم محتوای فرم بیش از حد مجاز است.']);
            }

            return ['pages' => $pages];
        }
        $json = json_encode($content, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 1_500_000) {
            throw ValidationException::withMessages(['content' => 'حجم محتوای صفحه بیش از حد مجاز است.']);
        }

        $containers = array_values(array_filter($content['containers'] ?? [], 'is_array'));
        if (count($containers) > 80) {
            throw ValidationException::withMessages(['content' => 'حداکثر ۸۰ کانتینر در هر صفحه مجاز است.']);
        }

        array_walk_recursive($containers, function (&$value, $key) {
            if (is_string($value) && in_array($key, ['href', 'link', 'url', 'src'], true)) {
                $trimmed = strtolower(preg_replace('/\s+/', '', $value));
                if (str_starts_with($trimmed, 'javascript:') || str_starts_with($trimmed, 'data:text') || str_starts_with($trimmed, 'vbscript:')) {
                    $value = '';
                }
            }
        });

        return ['containers' => $kind === CarePages::KIND ? CarePages::filterContent($containers) : $containers];
    }

    private function requestKind(Request $request): string
    {
        return CarePages::kindOf($request->input('kind', $request->query('kind')));
    }

    private function pageKind(LandingPage $page): string
    {
        return CarePages::supported() ? CarePages::kindOf($page->kind) : LandingPage::KIND_LANDING;
    }

    private function ofKind($query, string $kind)
    {
        return CarePages::supported() ? $query->where('kind', $kind) : $query;
    }

    private function logSection(string $kind): string
    {
        return match ($kind) {
            CarePages::KIND => 'مراقبت‌ها',
            FormPages::KIND => 'فرم‌ساز',
            default => 'لندینگ',
        };
    }

    /**
     * لندینگ و مراقبت‌ها دو بخش جدا در دسترسی‌ها هستند؛ صفحهٔ مراقبتی علاوه بر دسترسی، ماژول خریداری‌شده می‌خواهد.
     */
    private function authorizeKind(Request $request, string $kind, string $ability, ?LandingPage $page = null): void
    {
        if ($kind === FormPages::KIND) {
            // فرم‌ها دسترسی جداگانهٔ هر حساب دارند: مشاهده، ویرایش یا سازنده؛ ساخت فرم جدید = forms.manage.
            if (! FormPages::supported() || ! $request->user()?->can('forms.view')) {
                abort(response()->json(['message' => 'دسترسی به فرم‌ساز ندارید.'], 403));
            }
            if ($page === null) {
                if ($ability === 'manage' && ! $request->user()->can('forms.manage')) {
                    abort(response()->json(['message' => 'اجازهٔ ساخت فرم ندارید.'], 403));
                }

                return;
            }
            $needed = match ($ability) { 'manage' => 'edit', 'owner' => 'owner', default => 'view' };
            if (! FormPages::allows(FormPages::levelOf($request->user(), $page), $needed)) {
                abort(response()->json(['message' => $needed === 'view' ? 'دسترسی به این فرم ندارید.' : 'اجازهٔ ویرایش این فرم را ندارید.'], 403));
            }

            return;
        }
        $permission = $kind === CarePages::KIND
            ? ($ability === 'manage' ? 'care.manage' : 'care.view')
            : 'landing.'.$ability;
        if (! $request->user()?->can($permission)) {
            abort(response()->json(['message' => 'دسترسی به این بخش ندارید.'], 403));
        }
        if ($kind === CarePages::KIND && ! CarePages::enabled()) {
            abort(response()->json(['message' => 'ماژول «مراقبت‌ها» برای این مجموعه فعال نیست.', 'code' => 'care_module_disabled'], 403));
        }
    }

    private function sanitizeSettings(array $settings): array
    {
        $allowed = ['bgColor', 'accent', 'floatingCall', 'callPhone', 'font', 'thankYou', 'autosave', 'description', 'motion', 'textColor',
            'bgImage', 'bgOpacity',
            // فرم‌ساز
            'topic', 'audience', 'template', 'inputBg', 'inputBgOpacity', 'inputBorder', 'inputRadius', 'afterSubmit', 'redirectUrl', 'quiz', 'quizReveal', 'scoreValue',
            // محل ارسال: نوبت‌دهی و پیگیری
            'offer'];

        $settings = array_intersect_key($settings, array_flip($allowed));
        if (array_key_exists('offer', $settings)) {
            $settings['offer'] = PageOffers::normalize($settings['offer']);
        }
        if (array_key_exists('scoreValue', $settings)) {
            $settings['scoreValue'] = max(0, min(1_000_000_000, (float) $settings['scoreValue']));
        }

        return $settings;
    }

    /** تنظیم «کجا پیشنهاد ارسال شود» از کارت صفحه، بدون دست زدن به بقیهٔ تنظیمات. */
    public function updateOffer(Request $request, LandingPage $landingPage): JsonResponse
    {
        $kind = $this->pageKind($landingPage);
        $this->authorizeKind($request, $kind, 'manage', $landingPage);
        $data = $request->validate([
            'offer' => ['present', 'array'],
            'score_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000000'],
        ]);
        $settings = $landingPage->settings ?: [];
        $settings['offer'] = PageOffers::normalize($data['offer']);
        if ($kind === FormPages::KIND && array_key_exists('score_value', $data)) {
            $settings['scoreValue'] = (float) ($data['score_value'] ?? 0);
        }
        $landingPage->settings = $settings;
        $landingPage->save();

        return response()->json(['offer' => $settings['offer'], 'score_value' => (float) ($settings['scoreValue'] ?? 0)]);
    }

    /** فایل‌هایی که دیگر در محتوای صفحه استفاده نمی‌شوند پاک می‌شوند تا فضای کلینیک پر نشود. */
    private function cleanupOrphanMedia(LandingPage $page): bool
    {
        $json = json_encode($page->content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $stale = LandingMedia::where('landing_page_id', $page->id)
            ->where('created_at', '<', now()->subHours(6))
            ->get()
            ->filter(fn (LandingMedia $media) => ! str_contains($json, $media->path));

        $removed = false;
        foreach ($stale as $media) {
            $path = $media->path;
            $media->delete();
            if (! LandingMedia::where('path', $path)->exists()) {
                Storage::disk('public')->delete($path);
                $removed = true;
            }
        }

        return $removed;
    }

    private function tenantId(): string
    {
        return tenant() ? (string) tenant()->getTenantKey() : '';
    }

    /** سهمیهٔ فضای همان tenant؛ میان‌افزار هم همین حساب را نگه می‌دارد. */
    private function assertStorageAvailable(int $bytes, string $field): void
    {
        $tenantId = $this->tenantId();
        if ($tenantId === '' || $bytes <= 0) {
            return;
        }

        $summary = $this->storage->summary($tenantId);
        if (! $summary['scanned_at']) {
            $summary = $this->storage->reconcileCurrentTenant();
        }
        if ($summary['used_bytes'] + $bytes > $summary['quota_bytes']) {
            throw ValidationException::withMessages([
                $field => 'فضای ذخیره‌سازی سایت کافی نیست. فایل‌های قدیمی را حذف کنید یا فضای بیشتری درخواست دهید.',
            ]);
        }
    }

    private function reconcileStorage(): void
    {
        if ($this->tenantId() === '') {
            return;
        }
        $this->storage->reconcileCurrentTenant();
    }
}

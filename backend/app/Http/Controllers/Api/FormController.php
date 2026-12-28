<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\FormResponse;
use App\Models\LandingPage;
use App\Models\Patient;
use App\Models\User;
use App\Services\TenantStorageService;
use App\Support\FormPages;
use App\Support\FormPatientLinks;
use App\Support\PagePasswords;
use App\Support\PatientPhoneVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * فرم‌ساز: دسترسی هر حساب، پاسخ‌ها و جمع‌بندی، ارسال عمومی و تکمیل فرم داخلی با حساب کاربری.
 * طراحی و فهرست فرم‌ها از همان LandingPageController (kind=form) می‌گذرد.
 */
class FormController extends Controller
{
    public function __construct(private TenantStorageService $storage)
    {
    }

    // ================================================================ دسترسی

    public function users(Request $request): JsonResponse
    {
        abort_unless(! tenant() || app(\App\Services\ModuleSubscriptionService::class)->tenantHasModule(tenant(), 'forms'), 403);
        abort_unless($request->user()?->can('forms.view'), 403);

        return response()->json([
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'profile_photo_path'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'avatar' => $u->avatar_url])->values(),
        ]);
    }

    public function access(Request $request, LandingPage $landingPage): JsonResponse
    {
        $this->authorizeForm($request, $landingPage, 'view');

        return response()->json([
            'access' => DB::table('landing_page_access')->where('landing_page_id', $landingPage->id)
                ->pluck('level', 'user_id'),
            'owner_id' => $landingPage->created_by,
        ]);
    }

    public function updateAccess(Request $request, LandingPage $landingPage): JsonResponse
    {
        $this->authorizeForm($request, $landingPage, 'owner');
        $data = $request->validate([
            'access' => ['present', 'array'],
            'access.*' => ['nullable', 'in:none,fill,view,edit'],
        ]);

        $valid = User::query()->whereIn('id', array_map('intval', array_keys($data['access'])))->pluck('id')->all();
        DB::transaction(function () use ($landingPage, $data, $valid) {
            foreach ($data['access'] as $userId => $level) {
                $userId = (int) $userId;
                if (! in_array($userId, $valid, true) || $userId === (int) $landingPage->created_by) {
                    continue;
                }
                if (! $level || $level === 'none') {
                    DB::table('landing_page_access')->where('landing_page_id', $landingPage->id)->where('user_id', $userId)->delete();
                    continue;
                }
                DB::table('landing_page_access')->updateOrInsert(
                    ['landing_page_id' => $landingPage->id, 'user_id' => $userId],
                    ['level' => $level, 'updated_at' => now(), 'created_at' => now()]
                );
            }
        });

        return $this->access($request, $landingPage);
    }

    // ================================================================ پاسخ‌ها

    public function responses(Request $request, LandingPage $landingPage): JsonResponse
    {
        $this->authorizeForm($request, $landingPage, 'view');

        $rows = FormResponse::query()->where('landing_page_id', $landingPage->id)
            ->with('user:id,name,profile_photo_path')
            ->orderByDesc('id')->limit(2000)->get();

        return response()->json([
            'responses' => $rows->map(fn (FormResponse $r) => [
                'id' => $r->id,
                'name' => $r->user?->name ?: $r->name,
                'phone' => $r->phone,
                'user_id' => $r->user_id,
                'avatar' => $r->user?->avatar_url,
                'score' => $r->score,
                'max_score' => $r->max_score,
                'answers' => $r->answers ?: (object) [],
                'created_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'questions' => array_map(fn ($q) => [
                'id' => $q['id'],
                'type' => $q['type'],
                'label' => $q['props']['label'] ?? '',
                'mode' => $q['props']['mode'] ?? null,
                'options' => $q['props']['options'] ?? [],
                'max' => $q['props']['max'] ?? null,
                'correct' => $q['props']['correct'] ?? [],
            ], FormPages::questions($landingPage->content ?: [])),
            'quiz' => (bool) ($landingPage->settings['quiz'] ?? false),
            'internal' => FormPages::isInternal($landingPage),
            'can_delete' => FormPages::allows(FormPages::levelOf($request->user(), $landingPage), 'edit'),
        ]);
    }

    public function destroyResponse(Request $request, LandingPage $landingPage, FormResponse $formResponse): JsonResponse
    {
        $this->authorizeForm($request, $landingPage, 'edit');
        abort_unless((int) $formResponse->landing_page_id === (int) $landingPage->id, 404);
        foreach ($formResponse->storedPaths() as $path) {
            Storage::disk('public')->delete($path);
        }
        $formResponse->delete();
        $this->reconcile();

        return response()->json(['ok' => true]);
    }

    /** «فرم‌ها و پاسخ‌ها» در پروندهٔ بیمار؛ فرم‌های داخلی کارکنان اینجا نمی‌آیند. */
    public function patientResponses(Request $request, Patient $patient): JsonResponse
    {
        if (! FormPatientLinks::supported()) {
            return response()->json(['responses' => []]);
        }
        $seesPhone = PatientPhoneVisibility::canView($request);

        return response()->json([
            'responses' => FormPatientLinks::responsesFor($patient)->map(function (FormResponse $r) use ($seesPhone) {
                $answers = collect($r->answers ?: [])->map(function ($answer) use ($seesPhone) {
                    if (! $seesPhone && ($answer['type'] ?? '') === 'phone' && ! empty($answer['value'])) {
                        $answer['value'] = PatientPhoneVisibility::mask($answer['value']);
                    }

                    return $answer;
                });
                // ترتیب سؤال‌ها همان ترتیب فرم؛ سؤالی که بعداً از فرم حذف شده در انتها می‌آید.
                $order = array_flip(array_column(FormPages::questions($r->landingPage?->content ?: []), 'id'));

                return [
                    'id' => $r->id,
                    'form_id' => $r->landing_page_id,
                    'title' => $r->landingPage?->title ?: 'فرم',
                    'name' => $r->name,
                    'phone' => $seesPhone ? $r->phone : PatientPhoneVisibility::mask($r->phone),
                    'score' => $r->score,
                    'max_score' => $r->max_score,
                    // شماره بین چند پرونده مشترک است و هنوز معلوم نیست پاسخ مال کدام است.
                    'shared_phone' => $r->patient_id === null && FormPatientLinks::patientFor($r->phone, $r->name) === null,
                    'answers' => $answers->map(fn ($answer, $id) => ['id' => (string) $id, ...$answer])
                        ->sortBy(fn ($answer) => $order[$answer['id']] ?? PHP_INT_MAX)->values(),
                    'created_at' => $r->created_at?->toIso8601String(),
                ];
            })->values(),
        ]);
    }

    // ================================================================ پر کردن فرم

    /** ارسال فرم عمومی از لینک کوتاه (بدون ورود). */
    public function submitPublic(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActiveForm($slug);
        abort_if(FormPages::isInternal($page), 403, 'این فرم داخلی است؛ ابتدا وارد حساب کاربری شوید.');
        if (PagePasswords::isProtected($page) && ! PagePasswords::isUnlocked($request, $page)) {
            abort(response()->json([
                'message' => 'این صفحه با رمز عبور محافظت شده است.',
                'code' => 'page_locked',
                'locked' => true,
            ], 403));
        }

        return $this->submit($request, $page, null);
    }

    /** فرم داخلی: محتوا فقط برای حساب‌هایی که دسترسی «تکمیل» یا بالاتر دارند. */
    public function showInternal(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActiveForm($slug);
        $user = $request->user();
        abort_unless(FormPages::allows(FormPages::levelOf($user, $page), 'fill'), 403, 'برای تکمیل این فرم دسترسی ندارید.');
        $done = FormResponse::query()->where('landing_page_id', $page->id)->where('user_id', $user->id)->exists();

        return response()->json([
            'page' => [
                'title' => $page->title,
                'slug' => $page->slug,
                'kind' => FormPages::KIND,
                'content' => FormPages::publicContent($page->content ?: ['pages' => []]),
                'settings' => $page->settings ?: (object) [],
            ],
            'user' => ['name' => $user->name],
            'already_submitted' => $done,
        ]);
    }

    public function submitInternal(Request $request, string $slug): JsonResponse
    {
        $page = $this->findActiveForm($slug);
        $user = $request->user();
        abort_unless(FormPages::allows(FormPages::levelOf($user, $page), 'fill'), 403, 'برای تکمیل این فرم دسترسی ندارید.');
        if (FormResponse::query()->where('landing_page_id', $page->id)->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['answers' => 'شما قبلاً این فرم را تکمیل کرده‌اید.']);
        }

        return $this->submit($request, $page, $user);
    }

    private function submit(Request $request, LandingPage $page, ?User $user): JsonResponse
    {
        $raw = json_decode((string) $request->input('answers', '{}'), true);
        $raw = is_array($raw) ? $raw : [];
        $questions = collect(FormPages::visibleQuestions($page->content ?: []))->keyBy('id');

        $stored = [];
        try {
            $files = $this->storeFiles($request, $page, $questions->all(), $raw, $stored);
            $result = FormPages::evaluate($page, $raw, $files);
            $response = FormResponse::create([
                'landing_page_id' => $page->id,
                'user_id' => $user?->id,
                'name' => $user?->name ?: $result['name'],
                ...($user === null && FormPatientLinks::supported() ? [
                    'patient_id' => FormPatientLinks::resolve($page, $result['phone'], $result['name'], (string) $request->input('ref', '')),
                ] : []),
                'phone' => $result['phone'],
                'answers' => $result['answers'],
                'score' => $result['score'],
                'max_score' => $result['max_score'],
                'visitor' => mb_substr((string) $request->input('visitor', ''), 0, 40) ?: null,
            ]);
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('public')->delete($path);
            }
            throw $e;
        }
        if ($stored) {
            $this->reconcile();
        }

        $settings = $page->settings ?: [];
        $payload = [
            'ok' => true,
            'id' => $response->id,
            'after' => ($settings['afterSubmit'] ?? 'message') === 'redirect' && ! empty($settings['redirectUrl']) ? 'redirect' : 'message',
            'redirect_url' => $this->safeUrl((string) ($settings['redirectUrl'] ?? '')),
            'message' => trim((string) ($settings['thankYou'] ?? '')) ?: 'پاسخ شما با موفقیت ثبت شد. از همراهی شما سپاسگزاریم.',
        ];
        if (! empty($settings['quiz']) && ! empty($settings['quizReveal'])) {
            $payload['score'] = $response->score;
            $payload['max_score'] = $response->max_score;
            $payload['review'] = collect($response->answers)->filter(fn ($a) => array_key_exists('is_correct', $a))
                ->map(fn ($a) => ['is_correct' => $a['is_correct'], 'correct' => $a['correct'] ?? []]);
        }

        return response()->json($payload, 201);
    }

    /**
     * فایل‌های پاسخ: آپلود (پسوند و حجم مجاز هر سؤال)، ویس ضبط‌شده و امضا (PNG به‌صورت data URL).
     *
     * @return array<string, array<int, array>>
     */
    private function storeFiles(Request $request, LandingPage $page, array $questions, array $raw, array &$stored): array
    {
        $dir = "forms/{$page->id}/".now()->format('Ym');
        $out = [];
        $bytes = 0;
        $incoming = [];

        foreach ($questions as $id => $q) {
            $type = $q['type'] ?? '';
            $p = is_array($q['props'] ?? null) ? $q['props'] : [];
            if ($type === 'signature') {
                $data = (string) ($raw[$id] ?? '');
                if (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $data, $m)) {
                    $binary = base64_decode($m[1], true);
                    if ($binary !== false && strlen($binary) <= 2 * 1024 * 1024) {
                        $incoming[] = ['id' => $id, 'binary' => $binary, 'ext' => 'png', 'mime' => 'image/png', 'name' => 'signature.png'];
                        $bytes += strlen($binary);
                    }
                }
                continue;
            }
            if (! in_array($type, ['file', 'audio'], true)) {
                continue;
            }
            $files = $request->file("files.{$id}") ?? $request->file("files_{$id}") ?? [];
            $files = array_values(array_filter(is_array($files) ? $files : [$files], fn ($f) => $f instanceof UploadedFile && $f->isValid()));
            if ($files === []) {
                continue;
            }
            $label = trim((string) ($p['label'] ?? '')) ?: 'فایل';
            if ($type === 'audio') {
                $files = array_slice($files, 0, 1);
                $exts = FormPages::FILE_TYPES['audio'];
                $maxMb = 10;
            } else {
                $files = array_slice($files, 0, max(1, min(10, (int) ($p['maxFiles'] ?? 1))));
                $exts = FormPages::allowedExtensions($p);
                $maxMb = max(1, min(FormPages::MAX_FILE_MB, (int) ($p['maxMb'] ?? 5)));
            }
            foreach ($files as $file) {
                $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
                if ($type === 'audio' && $ext === '') {
                    $ext = 'webm';
                }
                if (! in_array($ext, $exts, true) || in_array($ext, ['php', 'phtml', 'html', 'htm', 'js', 'svg'], true)) {
                    throw ValidationException::withMessages(['answers' => "فرمت فایل «{$label}» مجاز نیست."]);
                }
                if ($file->getSize() > $maxMb * 1024 * 1024) {
                    throw ValidationException::withMessages(['answers' => "حجم فایل «{$label}» بیشتر از {$maxMb} مگابایت است."]);
                }
                $bytes += (int) $file->getSize();
                $incoming[] = ['id' => $id, 'file' => $file, 'ext' => $ext, 'mime' => (string) $file->getMimeType(), 'name' => mb_substr($file->getClientOriginalName(), 0, 120)];
            }
        }

        if ($incoming === []) {
            return [];
        }
        $this->assertStorage($bytes);

        foreach ($incoming as $item) {
            $name = Str::random(24).'.'.$item['ext'];
            if (isset($item['binary'])) {
                Storage::disk('public')->put("{$dir}/{$name}", $item['binary']);
                $path = "{$dir}/{$name}";
                $size = strlen($item['binary']);
            } else {
                $path = $item['file']->storeAs($dir, $name, 'public');
                $size = (int) $item['file']->getSize();
            }
            $stored[] = $path;
            $out[$item['id']][] = [
                'path' => $path,
                'url' => Storage::disk('public')->url($path),
                'name' => $item['name'],
                'size' => $size,
                'mime' => $item['mime'],
            ];
        }

        return $out;
    }

    // ================================================================ کمکی

    private function authorizeForm(Request $request, LandingPage $page, string $needed): void
    {
        abort_unless(FormPages::isForm($page), 404);
        abort_unless(! tenant() || app(\App\Services\ModuleSubscriptionService::class)->tenantHasModule(tenant(), 'forms'), 403);
        if (! FormPages::allows(FormPages::levelOf($request->user(), $page), $needed)) {
            abort(response()->json(['message' => 'دسترسی به این فرم ندارید.'], 403));
        }
    }

    private function findActiveForm(string $slug): LandingPage
    {
        $page = LandingPage::where('slug', strtolower($slug))->first();
        abort_unless($page && $page->is_active && FormPages::isForm($page), 404, 'این فرم در دسترس نیست.');

        return $page;
    }

    private function safeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '/')) {
            return str_starts_with($url, '//') ? '' : $url;
        }

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    private function tenantId(): string
    {
        return tenant() ? (string) tenant()->getTenantKey() : '';
    }

    private function assertStorage(int $bytes): void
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
            throw ValidationException::withMessages(['answers' => 'فضای ذخیره‌سازی مرکز پر است؛ فایل ارسال نشد. لطفاً به مرکز اطلاع دهید.']);
        }
    }

    private function reconcile(): void
    {
        if ($this->tenantId() !== '') {
            $this->storage->reconcileCurrentTenant();
        }
    }
}

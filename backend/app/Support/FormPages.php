<?php

namespace App\Support;

use App\Models\LandingPage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * فرم‌ساز روی موتور لندینگ (landing_pages.kind = form): ساختار صفحه‌ها، سؤال‌ها، دسترسی هر حساب و
 * بررسی/امتیازدهی پاسخ‌ها اینجا یک‌جا نگه داشته می‌شود تا کنترلرهای مدیریت و عمومی یکسان رفتار کنند.
 *
 * content = { pages: [ { id, title, nav: {...}, elements: [ { id, type, props } ] } ] }
 */
class FormPages
{
    public const KIND = 'form';

    public const DECOR = ['cover', 'title', 'image', 'divider', 'link'];
    public const QUESTIONS = ['short', 'long', 'choice', 'phone', 'date', 'time', 'rating', 'file', 'audio', 'signature'];

    /** سطح‌های دسترسی هر حساب به یک فرم؛ owner = سازنده یا دارندهٔ forms.all. */
    public const LEVELS = ['fill', 'view', 'edit'];
    private const RANK = ['fill' => 1, 'view' => 2, 'edit' => 3, 'owner' => 4];

    public const FILE_TYPES = [
        'image' => ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'gif'],
        'pdf' => ['pdf'],
        'doc' => ['doc', 'docx', 'xls', 'xlsx', 'txt'],
        'audio' => ['mp3', 'm4a', 'aac', 'ogg', 'wav', 'webm'],
        'video' => ['mp4', 'mov', 'webm'],
    ];
    public const MAX_FILE_MB = 20;
    /** حالت خودکار برای هر سؤال یک صفحه می‌سازد. */
    public const MAX_PAGES = 150;

    public static function supported(): bool
    {
        return Schema::hasTable('form_responses') && Schema::hasColumn('landing_pages', 'kind');
    }

    public static function isForm(?LandingPage $page): bool
    {
        return $page !== null && (string) $page->kind === self::KIND;
    }

    public static function isInternal(LandingPage $page): bool
    {
        return ($page->settings['audience'] ?? 'public') === 'internal';
    }

    // ------------------------------------------------------------------ دسترسی

    public static function levelOf(?User $user, LandingPage $page): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->can('forms.all') || ((int) $page->created_by === (int) $user->id && $user->can('forms.view'))) {
            return 'owner';
        }
        $level = DB::table('landing_page_access')
            ->where('landing_page_id', $page->id)->where('user_id', $user->id)->value('level');
        if (! $level) {
            return null;
        }
        // «مشاهده/ویرایش» فقط برای کسی است که بخش فرم‌ساز را دارد؛ «تکمیل» برای هر حساب انتخاب‌شده.
        if ($level !== 'fill' && ! $user->can('forms.view')) {
            return 'fill';
        }

        return $level;
    }

    public static function allows(?string $level, string $needed): bool
    {
        return $level !== null && (self::RANK[$level] ?? 0) >= (self::RANK[$needed] ?? 99);
    }

    /** شناسهٔ فرم‌هایی که کاربر در فهرست می‌بیند (سازنده، دسترسی داده‌شده یا همه برای forms.all). */
    public static function visibleIds(User $user): ?array
    {
        if ($user->can('forms.all')) {
            return null;
        }

        return LandingPage::query()->where('kind', self::KIND)
            ->where(fn ($q) => $q->where('created_by', $user->id)
                ->orWhereIn('id', DB::table('landing_page_access')->where('user_id', $user->id)->select('landing_page_id')))
            ->pluck('id')->all();
    }

    // ------------------------------------------------------------------ محتوا

    public static function elements(array $content): array
    {
        $out = [];
        foreach (($content['pages'] ?? []) as $page) {
            foreach (($page['elements'] ?? []) as $element) {
                if (is_array($element)) {
                    $out[] = $element;
                }
            }
        }

        return $out;
    }

    public static function questions(array $content): array
    {
        return array_values(array_filter(self::elements($content), fn ($e) => in_array($e['type'] ?? '', self::QUESTIONS, true)));
    }

    /** سؤال‌هایی که مخاطب می‌بیند و باید پاسخ دهد (بدون سؤال‌های پنهان‌شده با آیکن چشم). */
    public static function visibleQuestions(array $content): array
    {
        return array_values(array_filter(self::questions($content), fn ($q) => ! self::isHidden($q)));
    }

    private static function isHidden(array $element): bool
    {
        return ! empty($element['props']['hidden']);
    }

    /**
     * حالت «رفتن خودکار به مرحلهٔ بعد»: هر صفحه یک سؤال؛ همان قاعدهٔ splitPagesForAutoAdvance در formSchema.js.
     */
    public static function splitPages(array $content): array
    {
        $isQuestion = fn ($e) => in_array($e['type'] ?? '', self::QUESTIONS, true);
        $pages = $content['pages'] ?? [];
        $counts = array_map(fn ($p) => count(array_filter($p['elements'] ?? [], $isQuestion)), $pages);
        if ($counts === [] || max($counts) === 0 || (min($counts) === 1 && max($counts) === 1)) {
            return $content;
        }
        $out = [];
        $waiting = [];
        foreach ($pages as $page) {
            $part = 0;
            $bucket = $waiting;
            $waiting = [];
            foreach ($page['elements'] ?? [] as $element) {
                $bucket[] = $element;
                if ($isQuestion($element)) {
                    $out[] = [...$page, 'id' => $part === 0 ? $page['id'] : $page['id'].'-'.$part, 'elements' => $bucket];
                    $bucket = [];
                    $part++;
                }
            }
            if ($bucket === []) {
                continue;
            }
            if ($part === 0) {
                $waiting = $bucket;
            } else {
                array_push($out[count($out) - 1]['elements'], ...$bucket);
            }
        }
        if ($waiting !== []) {
            array_push($out[count($out) - 1]['elements'], ...$waiting);
        }
        // نام‌های پیش‌فرض دوباره شماره می‌خورند؛ نامی که کاربر گذاشته می‌ماند.
        foreach ($out as $i => $page) {
            if (preg_match('/^صفحهٔ [۰-۹]+$/u', (string) ($page['title'] ?? ''))) {
                $out[$i]['title'] = 'صفحهٔ '.strtr((string) ($i + 1), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
            }
        }

        return ['pages' => $out];
    }

    public static function sanitizeContent(array $content): array
    {
        $pages = array_values(array_filter($content['pages'] ?? [], 'is_array'));
        if (count($pages) > self::MAX_PAGES) {
            throw ValidationException::withMessages(['content' => 'حداکثر ۱۵۰ صفحه در هر فرم مجاز است.']);
        }
        $allowed = array_merge(self::DECOR, self::QUESTIONS);
        $total = 0;
        foreach ($pages as $i => $page) {
            $elements = array_values(array_filter(
                is_array($page['elements'] ?? null) ? $page['elements'] : [],
                fn ($e) => is_array($e) && in_array($e['type'] ?? '', $allowed, true) && is_string($e['id'] ?? null)
            ));
            $total += count($elements);
            $pages[$i] = [
                'id' => (string) ($page['id'] ?? ('p'.$i)),
                'title' => mb_substr((string) ($page['title'] ?? ''), 0, 120),
                'nav' => is_array($page['nav'] ?? null) ? $page['nav'] : (object) [],
                'elements' => $elements,
            ];
        }
        if ($total > 400) {
            throw ValidationException::withMessages(['content' => 'حداکثر ۴۰۰ المان در هر فرم مجاز است.']);
        }

        return ['pages' => $pages];
    }

    /** پاسخ درست و امتیاز سؤال‌ها برای پاسخ‌دهنده ارسال نمی‌شود (مگر نمایش نتیجه روشن باشد که بعد از ارسال برمی‌گردد). */
    public static function publicContent(array $content): array
    {
        foreach (($content['pages'] ?? []) as $pi => $page) {
            $content['pages'][$pi]['elements'] = array_values(array_filter($page['elements'] ?? [], fn ($e) => is_array($e) && ! self::isHidden($e)));
            foreach ($content['pages'][$pi]['elements'] as $ei => $element) {
                unset($content['pages'][$pi]['elements'][$ei]['props']['correct'],
                    $content['pages'][$pi]['elements'][$ei]['props']['points'],
                    $content['pages'][$pi]['elements'][$ei]['props']['penalty']);
            }
        }

        return $content;
    }

    // ------------------------------------------------------------------ پاسخ

    /**
     * پاسخ‌های خام را با سؤال‌های فرم تطبیق می‌دهد: الزامی‌ها، گزینه‌های معتبر، شماره و امتیاز آزمون.
     *
     * @param  array<string, mixed>  $raw  شناسهٔ سؤال => مقدار
     * @param  array<string, array>  $files  شناسهٔ سؤال => فهرست فایل‌های ذخیره‌شده [{url,path,name,size,mime}]
     * @return array{answers: array, score: ?float, max_score: ?float, name: ?string, phone: ?string}
     */
    public static function evaluate(LandingPage $page, array $raw, array $files): array
    {
        $quiz = (bool) ($page->settings['quiz'] ?? false);
        $answers = [];
        $score = 0.0;
        $max = 0.0;
        $name = null;
        $phone = null;
        $errors = [];

        foreach (self::visibleQuestions($page->content ?: []) as $q) {
            $id = (string) $q['id'];
            $type = (string) $q['type'];
            $p = is_array($q['props'] ?? null) ? $q['props'] : [];
            $label = trim((string) ($p['label'] ?? '')) ?: 'سؤال بدون عنوان';
            $value = $raw[$id] ?? null;
            $entry = ['type' => $type, 'label' => $label];

            switch ($type) {
                case 'choice':
                    $options = collect($p['options'] ?? [])->filter(fn ($o) => is_array($o) && isset($o['id']));
                    $ids = $options->pluck('id')->map(fn ($v) => (string) $v)->all();
                    $selected = array_values(array_unique(array_filter(array_map('strval', (array) ($value ?? [])), fn ($v) => in_array($v, $ids, true))));
                    if (($p['mode'] ?? 'radio') !== 'checkbox') {
                        $selected = array_slice($selected, 0, 1);
                    }
                    $entry['value'] = $selected;
                    $entry['labels'] = $options->whereIn('id', $selected)->pluck('label')->values()->all();
                    $entry['options'] = $options->map(fn ($o) => ['id' => (string) $o['id'], 'label' => (string) ($o['label'] ?? '')])->values()->all();
                    $empty = $selected === [];
                    if ($quiz) {
                        $correct = array_values(array_map('strval', (array) ($p['correct'] ?? [])));
                        if ($correct !== []) {
                            $points = max(0, (float) ($p['points'] ?? 1));
                            $penalty = max(0, (float) ($p['penalty'] ?? 0));
                            $max += $points;
                            $entry['correct'] = $correct;
                            if ($empty) {
                                $entry['is_correct'] = null;
                                $entry['points'] = 0;
                            } else {
                                $ok = count($correct) === count($selected) && array_diff($correct, $selected) === [];
                                $entry['is_correct'] = $ok;
                                $entry['points'] = $ok ? $points : -$penalty;
                                $score += $entry['points'];
                            }
                        }
                    }
                    break;
                case 'rating':
                    $maxStars = max(1, min(10, (int) ($p['max'] ?? 5)));
                    $n = (int) $value;
                    $entry['value'] = $n >= 1 && $n <= $maxStars ? $n : null;
                    $entry['max'] = $maxStars;
                    $empty = $entry['value'] === null;
                    break;
                case 'phone':
                    $digits = preg_replace('/\D+/', '', strtr((string) $value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
                    $empty = $digits === '';
                    if (! $empty && ! preg_match('/^(0|98)?9\d{9}$/', $digits) && ! preg_match('/^0\d{9,10}$/', $digits)) {
                        $errors[$id] = "شمارهٔ «{$label}» معتبر نیست.";
                    }
                    if (preg_match('/^(?:98)?(9\d{9})$/', $digits, $m)) {
                        $digits = '0'.$m[1];
                    }
                    $entry['value'] = $empty ? null : $digits;
                    if (! $empty && $phone === null) {
                        $phone = $digits;
                    }
                    break;
                case 'file':
                case 'audio':
                case 'signature':
                    $entry['files'] = array_values($files[$id] ?? []);
                    $empty = $entry['files'] === [];
                    break;
                default: // short, long, date, time
                    $text = trim(mb_substr((string) (is_scalar($value) ? $value : ''), 0, $type === 'long' ? 5000 : 500));
                    $entry['value'] = $text === '' ? null : $text;
                    $empty = $text === '';
                    if ($type === 'short' && ! $empty && ! empty($p['isName']) && $name === null) {
                        $name = $text;
                    }
            }

            if ($empty && ! empty($p['required'])) {
                $errors[$id] = "پاسخ «{$label}» الزامی است.";
            }
            $answers[$id] = $entry;
        }

        // اگر فیلد «نام» علامت نخورده، اولین متن کوتاهی که عنوانش «نام» دارد نام پاسخ‌دهنده است.
        if ($name === null) {
            foreach ($answers as $entry) {
                if ($entry['type'] === 'short' && ! empty($entry['value']) && preg_match('/نام(?!\s*(خانوادگی|شهر|دارو|خدمت))/u', $entry['label'])) {
                    $name = $entry['value'];
                    break;
                }
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['answers' => array_values($errors)[0]]);
        }

        return [
            'answers' => $answers,
            'score' => $quiz && $max > 0 ? round($score, 2) : null,
            'max_score' => $quiz && $max > 0 ? round($max, 2) : null,
            'name' => $name,
            'phone' => $phone,
        ];
    }

    /** پسوندهای مجاز یک سؤال فایل بر اساس انواع انتخاب‌شده در ویرایشگر. */
    public static function allowedExtensions(array $props): array
    {
        $types = array_values(array_filter((array) ($props['accept'] ?? ['image', 'pdf']), fn ($t) => isset(self::FILE_TYPES[$t])));
        if ($types === []) {
            $types = ['image', 'pdf'];
        }

        return array_values(array_unique(array_merge(...array_map(fn ($t) => self::FILE_TYPES[$t], $types))));
    }

    // ------------------------------------------------------------------ حقوق و دستمزد

    /**
     * امتیاز آزمون‌های یک حساب در یک ماه شمسی «YYYY-MM» با ارزش هر امتیاز آن فرم (پیش‌فرض ۰).
     * سؤال بی‌پاسخ امتیاز ۰ گرفته و جواب غلط می‌تواند منفی باشد.
     *
     * @return array{total: float, items: array}
     */
    public static function payrollScores(?int $userId, string $month): array
    {
        if (! $userId || ! self::supported() || ! \Illuminate\Support\Facades\Schema::hasTable('form_responses')) {
            return ['total' => 0.0, 'items' => []];
        }
        [$year, $mon] = array_map('intval', explode('-', $month));
        $window = new \App\Reporting\DynamicReports\JalaliMonthWindow;
        $from = $window->toGregorian(sprintf('%04d-%02d-01', $year, $mon));
        $to = $window->toGregorian($mon === 12 ? sprintf('%04d-01-01', $year + 1) : sprintf('%04d-%02d-01', $year, $mon + 1));

        return self::payrollScoresBetween($userId, $from, $to);
    }

    /** همان محاسبه برای بازهٔ میلادی [from, to) — گزارش شخصی کارمند. */
    public static function payrollScoresBetween(?int $userId, string $from, string $to): array
    {
        if (! $userId || ! self::supported() || ! \Illuminate\Support\Facades\Schema::hasTable('form_responses')) {
            return ['total' => 0.0, 'items' => []];
        }

        $items = \App\Models\FormResponse::query()
            ->with('landingPage:id,title,settings')
            ->where('user_id', $userId)
            ->whereNotNull('score')
            ->where('created_at', '>=', $from.' 00:00:00')
            ->where('created_at', '<', $to.' 00:00:00')
            ->orderBy('created_at')
            ->get()
            ->map(function ($response) {
                $settings = $response->landingPage?->settings ?? [];
                $value = (float) ($settings['scoreValue'] ?? 0);
                if (empty($settings['quiz']) || $value <= 0) {
                    return null;
                }

                return [
                    'id' => $response->id,
                    'form_id' => $response->landing_page_id,
                    'title' => $response->landingPage?->title,
                    'score' => (float) $response->score,
                    'max_score' => (float) $response->max_score,
                    'score_value' => $value,
                    'amount' => round((float) $response->score * $value),
                    'created_at' => $response->created_at?->toDateTimeString(),
                ];
            })
            ->filter()->values();

        return ['total' => (float) $items->sum('amount'), 'items' => $items->all()];
    }
}

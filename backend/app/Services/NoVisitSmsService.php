<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Patient;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Support\ActivityLogger;
use App\Support\AppointmentStatuses;
use Carbon\Carbon;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * پیامک خودکار به مشتریانی که از آخرین مراجعه‌شان N روز گذشته است.
 * برای هر مراجعه حداکثر یک پیام؛ با مراجعهٔ تازه شمارش از نو شروع می‌شود.
 */
class NoVisitSmsService
{
    public const SETTING_KEY = 'no_visit_sms';
    public const AUDIENCE_ALL = 'all';
    public const AUDIENCE_NEW = 'new';
    /** سقف هر نوبت اجرا (ساعتی) تا فهرست بزرگ یک‌باره ارسال نشود. */
    public const BATCH_LIMIT = 200;
    private const MAX_CONSECUTIVE_FAILURES = 3;
    private const PLACEHOLDERS = ['{نام}' => '%param1%', '{کلینیک}' => '%param2%'];

    public function __construct(private ShsmsService $sms, private JalaliMonthWindow $dates)
    {
    }

    /** @return array{enabled: bool, days: int, message: string, audience: string, since: ?string, template: string} */
    public function settings(): array
    {
        $stored = json_decode((string) AppSetting::getByKey(self::SETTING_KEY, '{}'), true);
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled' => (bool) ($stored['enabled'] ?? false),
            'days' => max(1, (int) ($stored['days'] ?? 90)),
            'message' => (string) ($stored['message'] ?? ''),
            'audience' => ($stored['audience'] ?? '') === self::AUDIENCE_NEW ? self::AUDIENCE_NEW : self::AUDIENCE_ALL,
            'since' => $stored['since'] ?? null,
            'template' => (string) ($stored['template'] ?? ''),
        ];
    }

    /** @param  array{enabled: bool, days: int, message: ?string, audience: string}  $data */
    public function save(array $data): array
    {
        $before = $this->settings();
        $message = trim(str_replace("\r\n", "\n", (string) ($data['message'] ?? '')));
        $this->ensureValidMessage($message);

        $settings = [
            'enabled' => (bool) $data['enabled'],
            'days' => (int) $data['days'],
            'message' => $message,
            'audience' => $data['audience'],
            'since' => $before['since'],
            'template' => $message === $before['message'] ? $before['template'] : '',
        ];
        if ($settings['enabled']) {
            if ($message === '') {
                throw ValidationException::withMessages(['message' => 'متن پیام را بنویسید.']);
            }
            if ($settings['template'] === '') {
                $settings['template'] = $this->registerTemplate($message);
            }
            if (! $before['enabled'] || $before['days'] !== $settings['days'] || $before['audience'] !== $settings['audience'] || ! $settings['since']) {
                $settings['since'] = now('Asia/Tehran')->toDateString();
            }
        }
        AppSetting::updateOrCreate(['key' => self::SETTING_KEY], ['value' => json_encode($settings, JSON_UNESCAPED_UNICODE)]);

        return $this->settings();
    }

    /** تعداد مشتریانی که همین حالا مشمول پیام هستند. */
    public function dueCount(int $days): int
    {
        return iterator_count($this->due(['days' => $days, 'audience' => self::AUDIENCE_ALL, 'since' => null]));
    }

    public function stats(): array
    {
        $last = DB::table('no_visit_sms_logs')->max('sent_at');

        return ['sent' => DB::table('no_visit_sms_logs')->count(), 'last_sent_at' => $last ? str_replace('-', '/', $this->dates->date(Carbon::parse($last))) : null];
    }

    /** @return array{sent: int, failed: int} */
    public function sendDue(int $limit = self::BATCH_LIMIT): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        $settings = $this->settings();
        if (! $settings['enabled'] || $settings['template'] === '') return $result;

        $clinic = AppSetting::clinicName();
        $failuresInRow = 0;
        foreach ($this->due($settings) as [$patient, $phone, $lastVisit]) {
            if ($result['sent'] >= $limit) break;

            // رزرو اتمیک پیش از ارسال؛ اجرای هم‌زمان یا شمارهٔ مشترک خانواده پیام دوم نمی‌گیرد.
            $reserved = DB::table('no_visit_sms_logs')->insertOrIgnore([
                'patient_id' => $patient->id,
                'recipient' => $phone,
                'last_visit_date' => $lastVisit,
                'sent_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($reserved !== 1) continue;

            $name = trim($patient->first_name.' '.$patient->last_name);
            try {
                $this->sms->sendTemplate($phone, $settings['template'], [$name !== '' ? $name : 'مشتری', $clinic]);
            } catch (Throwable $error) {
                $result['failed']++;
                report($error);
                // اگر درخواست رسیده ولی پاسخ دیر آمده باشد، رزرو می‌ماند تا پیام تکراری نرود.
                if (! ShsmsService::mayHaveBeenDelivered($error)) {
                    DB::table('no_visit_sms_logs')->where('patient_id', $patient->id)->where('last_visit_date', $lastVisit)->delete();
                }
                // خطای پشت‌سرهم یعنی مشکل حساب/اعتبار؛ بقیه در اجرای بعدی امتحان می‌شوند.
                if (++$failuresInRow >= self::MAX_CONSECUTIVE_FAILURES) break;
                continue;
            }
            $failuresInRow = 0;
            $result['sent']++;
            ActivityLogger::manual('sms_sent', 'پیامک', $patient, [], [
                'type' => 'no_visit',
                'recipient' => $phone,
                'patient_name' => $name,
                'last_visit' => $lastVisit,
                'days' => $settings['days'],
            ]);
        }

        return $result;
    }

    /** @return Generator<int, array{Patient, string, string}> */
    private function due(array $settings): Generator
    {
        $today = now('Asia/Tehran');
        $latest = $this->dates->date($today->copy()->subDays($settings['days']));
        $earliest = $settings['audience'] === self::AUDIENCE_NEW && $settings['since']
            ? $this->dates->date(Carbon::parse($settings['since'], 'Asia/Tehran')->subDays($settings['days']))
            : '';
        [$visits, $upcoming] = $this->appointmentIndex($this->dates->date($today));

        $messaged = [];
        foreach (DB::table('no_visit_sms_logs')->select(['patient_id', 'recipient', 'sent_at'])->orderBy('id')->cursor() as $log) {
            $sent = $this->dates->date(Carbon::parse($log->sent_at));
            foreach (['id:'.$log->patient_id, 'p:'.$log->recipient] as $key) $messaged[$key] = max($messaged[$key] ?? '', $sent);
        }

        $seenPhones = [];
        $patients = Patient::query()->whereNotNull('phone')->where('phone', '!=', '')
            ->select(['id', 'first_name', 'last_name', 'phone', 'file_number'])->lazyById(500);
        foreach ($patients as $patient) {
            $phone = FollowupAutomaticSmsService::normalizePhone($patient->phone);
            if (preg_match('/^09\d{9}$/', $phone) !== 1 || isset($seenPhones[$phone])) continue;

            $keys = $this->keys($patient->file_number, $phone);
            $last = '';
            foreach ($keys as $key) {
                if (isset($upcoming[$key])) continue 2;
                $last = max($last, $visits[$key] ?? '');
            }
            if ($last === '' || $last > $latest || $last < $earliest) continue;
            // بعد از این مراجعه قبلاً پیام گرفته است.
            if (max($messaged['id:'.$patient->id] ?? '', $messaged['p:'.$phone] ?? '') > $last) continue;

            $seenPhones[$phone] = true;
            yield [$patient, $phone, $last];
        }
    }

    /**
     * آخرین مراجعهٔ انجام‌شده و نوبت‌های پیشِ‌رو، به تفکیک شماره پرونده و موبایل.
     *
     * @return array{array<string, string>, array<string, true>}
     */
    private function appointmentIndex(string $today): array
    {
        $visits = $upcoming = [];
        $rows = DB::table('appointments')->select(['id', 'month', 'day_num', 'file_number', 'phone', 'status', 'done', 'completed_at'])->orderBy('id')->lazyById(2000);
        foreach ($rows as $row) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $row->month) !== 1 || (int) $row->day_num < 1) continue;
            $keys = $this->keys($row->file_number, FollowupAutomaticSmsService::normalizePhone($row->phone));
            if ($keys === []) continue;

            $date = sprintf('%s-%02d', $row->month, $row->day_num);
            $status = AppointmentStatuses::normalize($row->status);
            $visited = $status === AppointmentStatuses::ARRIVED || $row->completed_at !== null
                || in_array(trim((string) $row->done), ['انجام شد', 'done'], true);

            if ($visited && $date <= $today) {
                foreach ($keys as $key) $visits[$key] = max($visits[$key] ?? '', $date);
            } elseif ($date >= $today && ! in_array($status, [AppointmentStatuses::CANCELLED, AppointmentStatuses::NO_ANSWER, AppointmentStatuses::TRANSFERRED], true)) {
                foreach ($keys as $key) $upcoming[$key] = true;
            }
        }

        return [$visits, $upcoming];
    }

    /** @return list<string> */
    private function keys(mixed $fileNumber, string $phone): array
    {
        $file = trim((string) $fileNumber);

        return array_values(array_filter([$file !== '' ? 'f:'.$file : null, $phone !== '' ? 'p:'.$phone : null]));
    }

    private function ensureValidMessage(string $message): void
    {
        $rest = str_replace(array_keys(self::PLACEHOLDERS), '', $message);
        if (str_contains($rest, '%')) {
            throw ValidationException::withMessages(['message' => 'علامت «%» در متن مجاز نیست؛ از «٪» یا کلمهٔ «درصد» استفاده کنید.']);
        }
        if (preg_match('/[{}]/u', $rest) === 1) {
            throw ValidationException::withMessages(['message' => 'فقط متغیرهای {نام} و {کلینیک} قابل استفاده‌اند.']);
        }
    }

    /**
     * SHSMS فقط قالب تأییدشده می‌فرستد و هر پارامتر حداکثر ۲۰۰ نویسه است؛ پس خودِ متن به‌عنوان قالب ثبت می‌شود.
     * نام قالب از روی متن ساخته می‌شود تا هر تغییر متن، قالب تازه بگیرد.
     */
    private function registerTemplate(string $message): string
    {
        $body = strtr($message, self::PLACEHOLDERS);
        $name = 'clinic_no_visit_'.substr(sha1($body), 0, 12);
        if ($this->sms->isSandbox()) return $name;

        try {
            $response = $this->sms->syncTemplates([['title' => $name, 'body' => $body, 'type' => 1]]);
        } catch (\RuntimeException $error) {
            throw ValidationException::withMessages(['message' => $error->getMessage()]);
        }
        $template = collect($response['data'] ?? [])->firstWhere('title', $name);
        if (! $template) {
            throw ValidationException::withMessages(['message' => 'SHSMS متن پیام را ثبت نکرد. کمی بعد دوباره تلاش کنید.']);
        }
        if (($template['status'] ?? '') === ShsmsTemplateProvisioner::STATUS_REJECTED) {
            throw ValidationException::withMessages(['message' => trim('این متن در SHSMS رد شده است؛ آن را تغییر دهید. '.($template['review_note'] ?? ''))]);
        }

        return $name;
    }
}

<?php

namespace App\Jobs;

use App\Models\AppSetting;
use App\Models\Patient;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use App\Services\FollowupAutomaticSmsService;
use App\Services\ShsmsService;
use App\Support\ActivityLogger;
use App\Support\JalaliBirthday;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendBirthdaySms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function handle(ShsmsService $sms): void
    {
        $legacyEnabled = AppSetting::getByKey('birthday_sms_enabled', '0') === '1';
        $templateEnabled = AppSetting::getByKey(
            'birthday_sms_template_enabled',
            $legacyEnabled ? '1' : '0'
        ) === '1';
        if (! $templateEnabled) return;

        $rawAutomation = AppSetting::getByKey('birthday_sms_automation');
        $automation = is_string($rawAutomation) ? json_decode($rawAutomation, true) : $rawAutomation;
        $automation = array_merge([
            'enabled' => $legacyEnabled,
            'timing' => 'same_day',
            'days_before' => 0,
        ], is_array($automation) ? $automation : []);
        if (! (bool) $automation['enabled']) return;

        $template = trim((string) AppSetting::getByKey('birthday_sms_content', ''));
        if ($template === '') return;

        $today = Carbon::now('Asia/Tehran');
        $daysBefore = $automation['timing'] === 'days_before'
            ? max(1, min(30, (int) $automation['days_before']))
            : 0;
        $birthdayDate = $today->copy()->addDays($daysBefore);
        $dates = new JalaliMonthWindow;
        $birthdayYear = (int) substr($dates->date($birthdayDate), 0, 4);
        $sendDate = str_replace('-', '/', $dates->date($today));
        $clinic = AppSetting::clinicName();

        Patient::query()->whereNotNull('birth_date')->whereNotNull('phone')
            ->where(function ($query) use ($birthdayDate) {
                foreach (JalaliBirthday::candidateMonthDays($birthdayDate) as [$month, $day]) {
                    $query->orWhere(fn ($date) => $date->whereMonth('birth_date', $month)->whereDay('birth_date', $day));
                }
            })
            ->chunkById(100, function ($patients) use ($sms, $template, $birthdayDate, $birthdayYear, $sendDate, $clinic) {
                foreach ($patients as $patient) {
                    if (! JalaliBirthday::fallsOn($patient->birth_date, $birthdayDate)) continue;
                    $phone = FollowupAutomaticSmsService::normalizePhone($patient->phone);
                    if (preg_match('/^09\d{9}$/', $phone) !== 1) continue;
                    // رکوردهای قدیمی با سال میلادی ثبت شده‌اند؛ تبریک همین تولد دوباره فرستاده نشود.
                    if (DB::table('birthday_sms_logs')->where('patient_id', $patient->id)->where('sent_at', '>', now()->subDays(60))->exists()) continue;

                    // ابتدا رکورد همان بیمار/سال شمسی را به‌صورت اتمیک رزرو می‌کنیم.
                    // کلید یکتا اجازه نمی‌دهد اجرای هم‌زمان Scheduler یا Queue پیام را دوبار بفرستد.
                    $reserved = DB::table('birthday_sms_logs')->insertOrIgnore([
                        'patient_id' => $patient->id,
                        'birthday_year' => $birthdayYear,
                        'recipient' => $phone,
                        'sent_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if ($reserved !== 1) continue;
                    $name = trim($patient->first_name.' '.$patient->last_name);
                    try {
                        $sms->sendTemplate($phone, $template, [
                            $name,
                            trim((string) $patient->first_name),
                            (string) ($patient->file_number ?? ''),
                            str_replace('-', '/', (string) JalaliBirthday::jalali($patient->birth_date)),
                            $clinic,
                            $sendDate,
                        ]);
                    } catch (Throwable $e) {
                        report($e);
                        // در خطای واقعی ارسال، رزرو آزاد می‌شود تا اجرای ساعت بعد دوباره تلاش کند.
                        if (! ShsmsService::mayHaveBeenDelivered($e)) {
                            DB::table('birthday_sms_logs')
                                ->where('patient_id', $patient->id)
                                ->where('birthday_year', $birthdayYear)
                                ->delete();
                        }
                        continue;
                    }
                    ActivityLogger::manual('sms_sent', 'پیامک', $patient, [], [
                        'type' => 'birthday',
                        'recipient' => $phone,
                        'patient_name' => $name,
                    ]);
                }
            });
    }
}

<?php

namespace App\Support;

use App\Models\FormResponse;
use App\Models\LandingPage;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * اتصال پاسخ فرم به پروندهٔ همان شخص: شمارهٔ نوشته‌شده در فرم، وگرنه لینک پیامکی که برای همان بیمار فرستاده شده.
 * شمارهٔ مشترک بین چند پرونده فقط با نام یا لینک اختصاصی به یکی از آن‌ها وصل می‌شود، نه با حدس.
 */
class FormPatientLinks
{
    public static function supported(): bool
    {
        return FormPages::supported() && Schema::hasColumn('form_responses', 'patient_id');
    }

    /** نشانهٔ کوتاه لینک پیامکی: شناسهٔ پرونده + امضا، تا کسی با عوض‌کردن عدد به پروندهٔ دیگری نرسد. */
    public static function token(LandingPage $page, Patient $patient): string
    {
        return base_convert((string) $patient->id, 10, 36).'x'.self::signature($page, (int) $patient->id);
    }

    public static function patientFromToken(LandingPage $page, ?string $token): ?Patient
    {
        // گوشی گاهی متن چسبیده به لینک را هم جزو نشانی می‌گیرد؛ فقط ابتدای معتبر خوانده می‌شود.
        if (! preg_match('/^([0-9a-z]{1,12}?)x([0-9a-f]{8})/', (string) $token, $m)) {
            return null;
        }
        $id = (int) base_convert($m[1], 36, 10);

        return $id > 0 && hash_equals(self::signature($page, $id), $m[2]) ? Patient::query()->find($id) : null;
    }

    /** بیمارِ گیرندهٔ پیامک؛ اگر چند پرونده همین شماره را دارند فقط با نام یکسان. */
    public static function patientFor(?string $phone, ?string $name): ?Patient
    {
        $matches = self::patientsWithPhone($phone);
        if ($matches->count() < 2) {
            return $matches->first();
        }
        $wanted = self::nameKey($name);
        $named = $wanted === '' ? collect() : $matches->filter(fn (Patient $p) => self::nameKey("{$p->first_name} {$p->last_name}") === $wanted);

        return $named->count() === 1 ? $named->first() : null;
    }

    public static function resolve(LandingPage $page, ?string $phone, ?string $name, ?string $token): ?int
    {
        $invited = self::patientFromToken($page, $token);
        if (self::phoneKey($phone) === '') {
            return $invited?->id;
        }
        $matches = self::patientsWithPhone($phone);
        // لینک فورواردشده: شمارهٔ نوشته‌شده مهم‌تر از گیرندهٔ اولیهٔ پیامک است.
        if ($invited && $matches->contains('id', $invited->id)) {
            return $invited->id;
        }

        return self::patientFor($phone, $name)?->id;
    }

    /**
     * پاسخ‌های یک پرونده. پاسخ وصل‌نشده با همین شماره هم می‌آید (پرونده بعد از فرم ساخته شده یا شماره مشترک است).
     *
     * @return Collection<int, FormResponse>
     */
    public static function responsesFor(Patient $patient): Collection
    {
        $keys = collect([$patient->phone, $patient->second_phone])->map(fn ($p) => self::phoneKey($p))->filter()->unique()->values();

        return FormResponse::query()->with('landingPage:id,title,kind,content')
            ->whereNull('user_id')
            ->where(function ($query) use ($patient, $keys) {
                $query->where('patient_id', $patient->id);
                if ($keys->isNotEmpty()) {
                    $query->orWhere(fn ($q) => $q->whereNull('patient_id')->whereIn('phone', $keys->flatMap(fn ($k) => ['0'.$k, $k, '98'.$k])));
                }
            })
            ->orderByDesc('id')->limit(200)->get();
    }

    public static function phoneKey(mixed $phone): string
    {
        $digits = preg_replace('/\D+/', '', strtr((string) $phone, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'])) ?? '';

        return preg_replace('/^(?:0098|98|0)(?=\d{10}$)/', '', $digits);
    }

    /** @return Collection<int, Patient> */
    private static function patientsWithPhone(?string $phone): Collection
    {
        $key = self::phoneKey($phone);
        if (strlen($key) < 8) {
            return collect();
        }
        $variants = ['0'.$key, $key, '98'.$key, '+98'.$key];

        return Patient::query()->whereIn('phone', $variants)
            ->when(Schema::hasColumn('patients', 'second_phone'), fn ($q) => $q->orWhereIn('second_phone', $variants))
            ->limit(10)->get();
    }

    private static function nameKey(?string $name): string
    {
        return preg_replace('/[\s\x{200c}]+/u', '', strtr((string) $name, ['ي' => 'ی', 'ك' => 'ک', 'آ' => 'ا'])) ?? '';
    }

    private static function signature(LandingPage $page, int $patientId): string
    {
        return substr(hash_hmac('sha256', (tenant('id') ?? '')."|form|{$page->slug}|{$patientId}", (string) config('app.key')), 0, 8);
    }
}

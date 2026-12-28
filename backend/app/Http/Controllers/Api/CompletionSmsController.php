<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Patient;
use App\Models\Appointment;
use App\Models\PatientFileInvitation;
use App\Models\SatisfactionInvitation;
use App\Services\PatientFileService;
use App\Services\ShsmsService;
use Illuminate\Support\Str;
use App\Support\ActivityLogger;
use App\Support\AppointmentStatuses;
use App\Support\SmsLinkSafety;
use App\Support\SatisfactionIntegration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CompletionSmsController extends Controller
{
    public function __construct(private ShsmsService $sms)
    {
    }

    private function smsTemplates()
    {
        return collect(json_decode((string) AppSetting::getByKey('sms_templates', '[]'), true));
    }

    private function activeTemplate(string $category): string
    {
        $configured = $this->smsTemplates()
            ->first(fn($item) => ($item['category'] ?? '') === $category);

        if ($configured && ! ($configured['active'] ?? true)) {
            throw new \RuntimeException('این پیامک در تنظیمات غیرفعال است.');
        }

        $template = $configured['content'] ?? (string) AppSetting::getByKey('sms_'.$category, '');

        $template = trim((string) $template);
        if ($template === '') {
            throw new \RuntimeException('نام الگوی SHSMS در تنظیمات تعریف نشده است.');
        }

        return $template;
    }

    /** پارامتر خالی (مثلاً پزشک یا نام مجموعه) هم همان‌طور خالی به SHSMS فرستاده می‌شود و ارسال را متوقف نمی‌کند. */
    private function sendTemplateSms(string $recipient, string $template, array $params): void
    {
        $this->sms->sendTemplate($recipient, $template, array_map(fn ($value) => (string) ($value ?? ''), $params));
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'types' => ['required','array','min:1'], 'types.*' => ['in:referral_credit,treatment_care,payment_link,welcome'],
            'patient_phone' => ['required','string','max:30'], 'patient_name' => ['nullable','string','max:255'],
            'referrer_phone' => ['nullable','string','max:30'], 'referral_amount' => ['nullable','numeric','min:0'],
            'payment_link' => ['nullable','string','max:2000'], 'payment_amount' => ['nullable','numeric','min:0'],
            'reference' => ['required','string','max:190'],
            'appointment_id' => ['nullable','integer','exists:appointments,id'],
        ]);
        if (! $this->sms->hasCredentials()) {
            return response()->json(['message'=>'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.'], 422);
        }
        $results = [];
        foreach ($data['types'] as $type) {
            try {
                $recipient = $type === 'referral_credit' ? ($data['referrer_phone'] ?? '') : $data['patient_phone'];
                if (!$recipient) throw new \RuntimeException('شماره موبایل گیرنده وارد نشده است.');
                $referrer = $type === 'referral_credit' ? Patient::where('phone',$recipient)->first() : null;
                if ($type === 'referral_credit' && !$referrer) throw new \RuntimeException('پرونده معرف پیدا نشد.');
                if ($type === 'payment_link' && empty($data['payment_link'])) throw new \RuntimeException('لینک پرداخت ساخته نشده است.');
                $amount = $type === 'payment_link'
                    ? (float) ($data['payment_amount'] ?? 0)
                    : (float) ($data['referral_amount'] ?? 0);
                if ($type === 'referral_credit' && $amount <= 0) throw new \RuntimeException('مبلغ واریز معرف مشخص نشده است.');
                $balance = $referrer ? $referrer->wallet_balance : 0;
                $template = $this->activeTemplate($type);
                $link = $type === 'payment_link'
                    ? (string) ($data['payment_link'] ?? '')
                    : (string) config('services.shsms.treatment_link');
                if ($type === 'treatment_care' && \App\Support\CarePages::enabled()) {
                    $results[$type] = $this->sendCarePages($request, $data);
                    continue;
                }
                if ($type === 'welcome') {
                    if (empty($data['appointment_id'])) throw new \RuntimeException('شناسه نوبت برای ساخت لینک رضایت‌مندی موجود نیست.');
                    $link = $this->satisfactionLink($request, (int) $data['appointment_id']);
                }
                $this->sendTemplateSms($recipient, $template, $this->paramsFor($type, [
                    'name' => $data['patient_name'] ?? '',
                    'amount' => number_format($amount),
                    'balance' => number_format($balance),
                    'link' => $link,
                ]));
                ActivityLogger::manual('sms_sent', 'پیامک', null, [], [
                    'type' => $type,
                    'recipient' => $recipient,
                    'patient_name' => $data['patient_name'] ?? '',
                    'reference' => $data['reference'] ?? null,
                ]);
                $results[$type] = ['success'=>true,'balance'=>$balance,'sent_at'=>now()->format('Y-m-d H:i:s')];
            } catch (\Throwable $e) {
                ActivityLogger::manual('sms_failed', 'پیامک', null, [], [
                    'type' => $type,
                    'recipient' => $type === 'referral_credit' ? ($data['referrer_phone'] ?? '') : ($data['patient_phone'] ?? ''),
                    'patient_name' => $data['patient_name'] ?? '',
                    'reference' => $data['reference'] ?? null,
                    'message' => $e->getMessage(),
                ]);
                $results[$type] = ['success'=>false,'message'=>$e->getMessage()];
            }
        }
        return response()->json(['results'=>$results]);
    }

    /**
     * ماژول «مراقبت‌ها»: برای هر صفحهٔ مراقبتیِ خدمت‌های این نوبت (ستون «مراقبت‌ها» در خدمات) یک پیامک
     * «توصیه‌های بعد از درمان» با لینک همان صفحه ارسال می‌شود.
     */
    private function sendCarePages(Request $request, array $data): array
    {
        try {
            if (empty($data['appointment_id'])) throw new \RuntimeException('شناسه نوبت برای پیدا کردن صفحهٔ مراقبتی موجود نیست.');
            $pages = $this->carePagesForAppointment(Appointment::findOrFail((int) $data['appointment_id']));
            if ($pages->isEmpty()) {
                throw new \RuntimeException('برای خدمات این نوبت صفحهٔ مراقبتی انتخاب نشده است. در «خدمات»، ستون «مراقبت‌ها» را تنظیم کنید.');
            }
            $template = $this->activeTemplate('treatment_care');
            $base = rtrim($this->tenantFrontendUrl($request), '/');
            $links = [];
            foreach ($pages as $page) {
                $link = $base.'/l/'.$page->slug;
                $this->sendTemplateSms($data['patient_phone'], $template, $this->paramsFor('treatment_care', [
                    'name' => $data['patient_name'] ?? '',
                    'link' => $link,
                ]));
                $links[] = $link;
            }
            ActivityLogger::manual('sms_sent', 'پیامک', null, [], [
                'type' => 'treatment_care',
                'recipient' => $data['patient_phone'],
                'patient_name' => $data['patient_name'] ?? '',
                'reference' => $data['reference'] ?? null,
                'care_pages' => $pages->pluck('title')->all(),
                'links' => $links,
            ]);

            return ['success' => true, 'sent_at' => now()->format('Y-m-d H:i:s'), 'pages' => $pages->pluck('title')->all()];
        } catch (\Throwable $e) {
            ActivityLogger::manual('sms_failed', 'پیامک', null, [], [
                'type' => 'treatment_care',
                'recipient' => $data['patient_phone'] ?? '',
                'patient_name' => $data['patient_name'] ?? '',
                'reference' => $data['reference'] ?? null,
                'message' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** صفحه‌های مراقبتی فعالِ خدمت‌های نوبت، بدون تکرار و به ترتیب خدمت‌ها. */
    private function carePagesForAppointment(Appointment $appointment)
    {
        $services = collect(is_array($appointment->services) ? $appointment->services : [])->filter(fn ($s) => is_array($s));
        $ids = $services->pluck('inventory_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $names = $services->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->unique()->values();
        if ($ids->isEmpty() && $names->isEmpty()) return collect();

        $inventories = \App\Models\Inventory::query()
            ->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('name', $names))
            ->whereNotNull('care_page_id')
            ->get(['id', 'name', 'care_page_id']);
        $pageIds = $services->map(function ($service) use ($inventories) {
            $item = ! empty($service['inventory_id'])
                ? $inventories->firstWhere('id', (int) $service['inventory_id'])
                : $inventories->firstWhere('name', trim((string) ($service['name'] ?? '')));

            return $item?->care_page_id;
        })->filter()->unique()->values();
        if ($pageIds->isEmpty()) return collect();

        $pages = \App\Models\LandingPage::query()->whereIn('id', $pageIds)
            ->where('kind', \App\Support\CarePages::KIND)->where('is_active', true)
            ->get(['id', 'title', 'slug'])->keyBy('id');

        return $pageIds->map(fn ($id) => $pages->get($id))->filter()->values();
    }

    public function sendPaymentLink(Request $request)
    {
        $data = $request->validate([
            'patient_phone' => ['required', 'string', 'max:30'],
            'patient_name' => ['nullable', 'string', 'max:255'],
            'payment_link' => ['required', 'string', 'max:2000'],
            'amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $this->sendTemplateSms($data['patient_phone'], $this->activeTemplate('payment_link'), $this->paramsFor('payment_link', [
                'name' => $data['patient_name'] ?? '',
                'link' => $data['payment_link'],
                'amount' => number_format((float) ($data['amount'] ?? 0)),
            ]));
            ActivityLogger::manual('sms_sent', 'پیامک', null, [], [
                'type' => 'payment_link',
                'recipient' => $data['patient_phone'],
                'patient_name' => $data['patient_name'] ?? '',
                'amount' => $data['amount'] ?? 0,
            ]);

            return response()->json([
                'success' => true,
                'sent_at' => now()->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            ActivityLogger::manual('sms_failed', 'پیامک', null, [], [
                'type' => 'payment_link',
                'recipient' => $data['patient_phone'] ?? '',
                'patient_name' => $data['patient_name'] ?? '',
                'message' => $e->getMessage(),
            ]);
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function sendAppointment(Request $request)
    {
        $data = $request->validate([
            'types' => ['required', 'array', 'min:1'], 'types.*' => ['in:appointment,info,cancel'],
            'patient_phone' => ['bail', 'required', 'string', 'regex:/^09\d{9}$/'], 'patient_name' => ['nullable', 'string', 'max:255'],
            'date' => ['nullable', 'string', 'max:50'], 'time' => ['nullable', 'string', 'max:20'],
            'doctors' => ['nullable', 'array', 'max:2'], 'doctors.*' => ['string', 'max:255'],
            'consultant' => ['nullable', 'string', 'max:255'],
            'appointment_id' => ['nullable', 'integer'],
        ], [
            'patient_phone.required' => 'شماره موبایل مراجعه‌کننده وارد نشده است.',
            'patient_phone.regex' => 'شماره موبایل مراجعه‌کننده باید ۱۱ رقم و با ۰۹ شروع شود.',
        ]);
        if (! $this->sms->hasCredentials()) {
            return response()->json(['message'=>'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.'], 422);
        }
        $data = $this->fillAppointmentSmsGaps($data);
        if (in_array('appointment', $data['types'], true) && ! empty($data['appointment_id'])) {
            $appointment = Appointment::query()->find($data['appointment_id']);
            if ($appointment && AppointmentStatuses::isWaitingSlot($appointment->status)) {
                return response()->json([
                    'message' => 'تا وقتی وضعیت نوبت «در انتظار وقت» است، پیامک تأیید وقت‌دهی ارسال نمی‌شود.',
                ], 422);
            }
        }
        // پیامک کنسلی فقط اطلاع‌رسانی است و وضعیت نوبت را عوض نمی‌کند.
        $results = [];
        foreach ($data['types'] as $type) {
            try {
                $this->sendTemplateSms($data['patient_phone'], $this->activeTemplate($type), $this->paramsFor($type, [
                    'name' => $data['patient_name'] ?? '',
                    'date' => $data['date'] ?? '',
                    'time' => $data['time'] ?? '',
                    'doctor' => implode('، ', $data['doctors'] ?? []),
                    'consultant' => $data['consultant'] ?? '',
                    'clinic' => AppSetting::clinicName(),
                    'clinic_address' => (string) AppSetting::getByKey('clinic_address', ''),
                    'clinic_instagram_url' => (string) AppSetting::getByKey('clinic_instagram_url', ''),
                    'clinic_phone' => (string) AppSetting::getByKey('clinic_phone', ''),
                    'clinic_location_url' => (string) AppSetting::getByKey('clinic_location_url', ''),
                ]));
                ActivityLogger::manual('sms_sent', 'پیامک', null, [], [
                    'type' => $type,
                    'recipient' => $data['patient_phone'],
                    'patient_name' => $data['patient_name'] ?? '',
                    'date' => $data['date'] ?? '',
                    'time' => $data['time'] ?? '',
                    'appointment_id' => $data['appointment_id'] ?? null,
                ]);
                $results[$type] = ['success'=>true, 'sent_at'=>now()->format('Y-m-d H:i:s')];
            } catch (\Throwable $e) {
                ActivityLogger::manual('sms_failed', 'پیامک', null, [], [
                    'type' => $type,
                    'recipient' => $data['patient_phone'] ?? '',
                    'patient_name' => $data['patient_name'] ?? '',
                    'message' => $e->getMessage(),
                ]);
                $results[$type] = ['success'=>false, 'message'=>$e->getMessage()];
            }
        }
        return response()->json(['results'=>$results]);
    }

    /** فهرست صفحات لندینگ فعال برای ستون «لندینگ» در پیگیری کمپین. */
    public function landingOptions()
    {
        $pages = \App\Models\LandingPage::query()
            ->where('is_active', true)
            ->when(\App\Support\CarePages::supported(), fn ($q) => $q->where('kind', \App\Models\LandingPage::KIND_LANDING))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get(['id', 'title', 'slug']);

        return response()->json([
            'pages' => $pages->map(fn ($page) => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'is_active' => true,
            ])->values(),
        ]);
    }

    /**
     * لینک کوتاه یک لندینگ، صفحهٔ مراقبتی یا فرم به یک یا چند شماره (ارسال تکی یا گروهی از کارت/ویرایشگر).
     */
    public function sendPageLinks(Request $request, \App\Models\LandingPage $landingPage)
    {
        $kind = \App\Support\CarePages::supported() ? \App\Support\CarePages::kindOf($landingPage->kind) : 'landing';
        $user = $request->user();
        $allowed = match ($kind) {
            \App\Support\FormPages::KIND => \App\Support\FormPages::allows(\App\Support\FormPages::levelOf($user, $landingPage), 'view'),
            \App\Support\CarePages::KIND => $user?->can('care.view'),
            default => $user?->can('landing.view'),
        };
        abort_unless($allowed, 403, 'دسترسی ارسال این صفحه را ندارید.');
        abort_unless($landingPage->is_active, 422, 'این صفحه خاموش است؛ اول روشنش کنید.');

        $data = $request->validate([
            'phones' => ['required', 'array', 'min:1', 'max:500'],
            'phones.*' => ['string', 'max:30'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);
        if (! $this->sms->hasCredentials() && ! $this->sms->isSandbox()) {
            return response()->json(['message' => 'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.'], 422);
        }

        $phones = collect($data['phones'])
            ->map(fn ($p) => preg_replace('/\D+/', '', strtr((string) $p, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'])))
            ->map(fn ($p) => preg_match('/^(?:98|0)?(9\d{9})$/', $p, $m) ? '0'.$m[1] : null)
            ->filter()->unique()->values();
        if ($phones->isEmpty()) {
            return response()->json(['message' => 'هیچ شمارهٔ موبایل معتبری وارد نشده است.'], 422);
        }

        [$sent, $failed, $link] = $this->deliverPageLink($request, $landingPage, $phones->all(), $data['name'] ?? '', $kind);

        return response()->json([
            'sent' => $sent,
            'failed' => $failed,
            'invalid' => count($data['phones']) - $phones->count(),
            'link' => $link,
        ], $sent === 0 ? 422 : 200);
    }

    /** @return array{int, array, string} */
    private function deliverPageLink(Request $request, \App\Models\LandingPage $landingPage, array $phones, string $name, string $kind, array $logExtra = []): array
    {
        $link = rtrim($this->tenantFrontendUrl($request), '/').'/l/'.$landingPage->slug;
        $template = $this->activeTemplate('landing_page');
        $sent = 0;
        $failed = [];
        // لینک فرم نشانهٔ پروندهٔ گیرنده را دارد تا پاسخش، حتی بدون پرسیدن شماره، به پروندهٔ همان شخص وصل شود.
        $personal = $kind === \App\Support\FormPages::KIND && \App\Support\FormPatientLinks::supported();
        foreach ($phones as $phone) {
            try {
                $patient = $personal ? \App\Support\FormPatientLinks::patientFor($phone, $name) : null;
                $this->sendTemplateSms($phone, $template, $this->paramsFor('landing_page', [
                    'name' => $name,
                    'title' => $landingPage->title,
                    'link' => $patient ? $link.'?p='.\App\Support\FormPatientLinks::token($landingPage, $patient) : $link,
                ]));
                $sent++;
            } catch (\Throwable $e) {
                $failed[] = ['phone' => $phone, 'message' => $e->getMessage()];
            }
        }
        ActivityLogger::manual('sms_sent', 'ارسال لینک صفحه', $landingPage, [], [
            'type' => $kind, 'count' => $sent, 'failed' => count($failed), 'link' => $link, ...$logExtra,
        ]);

        return [$sent, $failed, $link];
    }

    public function pageOffers()
    {
        return response()->json(['pages' => \App\Support\PageOffers::active()]);
    }

    /** ارسال لینک فرم/لندینگ از ستون‌های نوبت‌دهی یا پیامک اتوماتیک پیگیری. */
    public function sendPageOffer(Request $request, \App\Models\LandingPage $landingPage)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:120'],
            'appointment_id' => ['nullable', 'integer'],
            'source' => ['nullable', 'string', 'in:status,done,followup'],
        ]);
        $offered = collect(\App\Support\PageOffers::active())->firstWhere('id', $landingPage->id);
        abort_unless($offered, 422, 'این صفحه برای ارسال از نوبت‌دهی/پیگیری تنظیم نشده یا خاموش است.');
        if (! $this->sms->hasCredentials() && ! $this->sms->isSandbox()) {
            return response()->json(['message' => 'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.'], 422);
        }
        $digits = preg_replace('/\D+/', '', strtr($data['phone'], ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']));
        if (! preg_match('/^(?:98|0)?(9\d{9})$/', $digits, $m)) {
            return response()->json(['message' => 'شمارهٔ موبایل معتبر نیست.'], 422);
        }

        [$sent, $failed, $link] = $this->deliverPageLink($request, $landingPage, ['0'.$m[1]], $data['name'] ?? '', $offered['kind'], [
            'source' => $data['source'] ?? null, 'appointment_id' => $data['appointment_id'] ?? null,
        ]);
        if (! $sent) {
            return response()->json(['message' => $failed[0]['message'] ?? 'ارسال پیامک انجام نشد.'], 422);
        }

        return response()->json(['sent' => true, 'link' => $link, 'sent_at' => now()->toDateTimeString()]);
    }

    /** پیامک یک ردیف دارو از نسخهٔ الکترونیک؛ شماره همیشه از پروندهٔ بیمار خوانده می‌شود. */
    public function sendPrescriptionItem(Request $request)
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'drug_name' => ['required', 'string', 'max:255'],
            'dose' => ['nullable', 'string', 'max:255'],
            'quantity' => ['nullable', 'string', 'max:255'],
            'usage_method' => ['nullable', 'string', 'max:255'],
        ], ['drug_name.required' => 'نام دارو را بنویسید.']);
        $patient = Patient::findOrFail($data['patient_id']);
        $phone = \App\Services\FollowupAutomaticSmsService::normalizePhone($patient->phone);
        if (! preg_match('/^09\d{9}$/', (string) $phone)) {
            return response()->json(['message' => 'شمارهٔ موبایل معتبری در پروندهٔ بیمار ثبت نشده است.'], 422);
        }
        if (! $this->sms->hasCredentials() && ! $this->sms->isSandbox()) {
            return response()->json(['message' => 'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.'], 422);
        }
        $configured = $this->smsTemplates()->first(fn ($item) => ($item['category'] ?? '') === 'prescription_item');
        if (trim((string) ($configured['content'] ?? '')) === '' || ! ($configured['active'] ?? true)) {
            return response()->json(['message' => 'الگوی «پیامک دارو» فعال نیست؛ در تنظیمات ← پیامک نام الگو را وارد و روشنش کنید.'], 422);
        }

        $name = trim($patient->first_name.' '.$patient->last_name);
        $log = ['type' => 'prescription_item', 'recipient' => $phone, 'patient_name' => $name, 'drug_name' => trim($data['drug_name'])];
        try {
            $this->sendTemplateSms($phone, $this->activeTemplate('prescription_item'), $this->paramsFor('prescription_item', $data + ['name' => $name]));
        } catch (\Throwable $e) {
            report($e);
            ActivityLogger::manual('sms_failed', 'پیامک', null, [], $log + ['message' => $e->getMessage()]);

            return response()->json(['message' => 'ارسال پیامک انجام نشد؛ دوباره تلاش کنید.'], 422);
        }
        ActivityLogger::manual('sms_sent', 'پیامک', null, [], $log);

        return response()->json(['sent' => true, 'sent_at' => now()->toDateTimeString()]);
    }

    public function sendLanding(Request $request)
    {
        $data = $request->validate([
            'landing_slugs' => ['sometimes', 'array'],
            'landing_slugs.*' => ['string', 'max:32'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:255'],
            'patient_phone' => ['required', 'string', 'max:30'],
            'patient_name' => ['nullable', 'string', 'max:255'],
        ]);
        $slugs = array_values(array_unique(array_filter(array_map(
            fn ($slug) => trim((string) $slug),
            $data['landing_slugs'] ?? []
        ))));
        $tags = array_values(array_unique(array_filter(array_map(
            fn ($tag) => trim((string) $tag),
            $data['tags'] ?? []
        ))));
        if ($slugs === [] && $tags === []) {
            return response()->json(['message' => 'حداقل یک لندینگ یا ناحیه برای ارسال انتخاب کنید.'], 422);
        }
        if (\App\Support\PatientPhoneVisibility::looksMasked($data['patient_phone'])) {
            return response()->json(['message' => 'شمارهٔ این مراجع برای شما مخفی است؛ پیامک فقط توسط مشاور همین ردیف ارسال می‌شود.'], 422);
        }
        if (! $this->sms->hasCredentials() && ! $this->sms->isSandbox()) {
            return response()->json(['message' => 'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.'], 422);
        }

        $results = [];

        // مسیر اصلی: صفحات لندینگ فعال ماژول service_landing با لینک عمومی /l/{slug}
        if ($slugs !== []) {
            $pages = \App\Models\LandingPage::query()
                ->whereIn('slug', $slugs)
                ->where('is_active', true)
                ->get(['id', 'title', 'slug'])
                ->keyBy('slug');
            $base = $this->tenantFrontendUrl($request);
            foreach ($slugs as $slug) {
                try {
                    $page = $pages->get($slug);
                    if (! $page) {
                        throw new \RuntimeException("لندینگ «{$slug}» فعال نیست یا پیدا نشد.");
                    }
                    $link = rtrim($base, '/').'/l/'.$page->slug;
                    $template = $this->activeTemplate('landing_page');
                    $this->sendTemplateSms($data['patient_phone'], $template, $this->paramsFor('landing_page', [
                        'name' => $data['patient_name'] ?? '',
                        'title' => $page->title,
                        'link' => $link,
                    ]));
                    ActivityLogger::manual('sms_sent', 'پیگیری', null, [], [
                        'type' => 'landing_page',
                        'slug' => $slug,
                        'landing_page_id' => $page->id,
                        'recipient' => $data['patient_phone'],
                        'patient_name' => $data['patient_name'] ?? '',
                        'link' => $link,
                    ]);
                    $results[$slug] = ['success' => true, 'sent_at' => now()->format('Y-m-d H:i:s'), 'link' => $link];
                } catch (\Throwable $e) {
                    ActivityLogger::manual('sms_failed', 'پیگیری', null, [], [
                        'type' => 'landing_page',
                        'slug' => $slug,
                        'recipient' => $data['patient_phone'],
                        'patient_name' => $data['patient_name'] ?? '',
                        'message' => $e->getMessage(),
                    ]);
                    $results[$slug] = ['success' => false, 'message' => $e->getMessage()];
                }
            }
        }

        // سازگاری با انتخاب‌های قدیمی مبتنی بر نواحی خدمات
        if ($tags !== []) {
            $definitions = collect(json_decode((string) AppSetting::getByKey('service_tags', '[]'), true))
                ->mapWithKeys(function ($tag) {
                    $name = trim((string) (is_array($tag) ? ($tag['name'] ?? '') : $tag));
                    return $name === '' ? [] : [$name => trim((string) (is_array($tag) ? ($tag['sms_template'] ?? '') : ''))];
                });

            foreach ($tags as $tag) {
                try {
                    $template = $definitions->get($tag, '');
                    if ($template === '') {
                        throw new \RuntimeException("برای ناحیه «{$tag}» نام الگوی پیامک تعریف نشده است.");
                    }

                    $this->sendTemplateSms($data['patient_phone'], $template, [
                        $data['patient_name'] ?? '',
                        AppSetting::clinicName(),
                    ]);
                    ActivityLogger::manual('sms_sent', 'پیگیری', null, [], [
                        'type' => 'landing', 'tag' => $tag, 'recipient' => $data['patient_phone'],
                        'patient_name' => $data['patient_name'] ?? '',
                    ]);
                    $results[$tag] = ['success' => true, 'sent_at' => now()->format('Y-m-d H:i:s')];
                } catch (\Throwable $e) {
                    ActivityLogger::manual('sms_failed', 'پیگیری', null, [], [
                        'type' => 'landing', 'tag' => $tag, 'recipient' => $data['patient_phone'],
                        'patient_name' => $data['patient_name'] ?? '', 'message' => $e->getMessage(),
                    ]);
                    $results[$tag] = ['success' => false, 'message' => $e->getMessage()];
                }
            }
        }

        return response()->json(['results' => $results]);
    }

    public function patientFileLandingLink(Request $request)
    {
        $data = $request->validate([
            'appointment_id' => ['required', 'integer', 'exists:appointments,id'],
        ]);

        $appointment = Appointment::findOrFail((int) $data['appointment_id']);
        $patientFiles = app(PatientFileService::class);
        $phone = $patientFiles->normalizeDigits($appointment->phone ?? '');
        $patient = $this->resolveAppointmentPatient($appointment, $phone, $patientFiles);

        [$invite, $link] = $this->patientFileLink($request, $appointment, $patient);

        return response()->json([
            'token' => $invite->token,
            'link' => $link,
        ]);
    }

    public function sendPatientFileLanding(Request $request)
    {
        $data = $request->validate([
            'appointment_id' => ['required', 'integer', 'exists:appointments,id'],
            'patient_phone' => ['nullable', 'string', 'max:30'],
            'patient_name' => ['nullable', 'string', 'max:255'],
        ]);

        if (\App\Support\PatientPhoneVisibility::looksMasked($data['patient_phone'] ?? '')) {
            return response()->json(['message' => 'ارسال پیامک برای این نقش غیرفعال است.'], 422);
        }

        $appointment = Appointment::findOrFail((int) $data['appointment_id']);
        $patientFiles = app(PatientFileService::class);
        $recipient = $patientFiles->normalizeDigits($data['patient_phone'] ?? '')
            ?: $patientFiles->normalizeDigits($appointment->phone ?? '');

        if (! preg_match('/^09\d{9}$/', $recipient)) {
            return response()->json([
                'message' => 'شماره موبایل مراجعه‌کننده وارد نشده یا معتبر نیست (باید ۱۱ رقم و با ۰۹ شروع شود).',
            ], 422);
        }

        if (! $this->sms->hasCredentials() && ! $this->sms->isSandbox()) {
            return response()->json([
                'message' => 'اتصال SHSMS برای این کلینیک تنظیم نشده است. توکن API را از تنظیمات پیامک وارد کنید.',
            ], 422);
        }

        $patient = $this->resolveAppointmentPatient($appointment, $recipient, $patientFiles);
        $patientName = trim((string) ($data['patient_name'] ?? ''))
            ?: trim((string) ($appointment->lastname ?? ''))
            ?: trim((string) ($patient ? $patient->first_name.' '.$patient->last_name : ''));

        try {
            $template = $this->activeTemplate('patient_file_landing');
            [$invite, $link] = $this->patientFileLink($request, $appointment, $patient);

            $this->sendTemplateSms($recipient, $template, $this->paramsFor('patient_file_landing', [
                'name' => $patientName,
                'link' => $link,
            ]));

            $invite->sent_at = now();
            $invite->save();

            ActivityLogger::manual('sms_sent', 'پیامک', null, [], [
                'type' => 'patient_file_landing',
                'recipient' => $recipient,
                'patient_name' => $patientName,
                'appointment_id' => $appointment->id,
                'token' => $invite->token,
            ]);

            return response()->json([
                'success' => true,
                'sent_at' => $invite->sent_at->format('Y-m-d H:i:s'),
                'token' => $invite->token,
                'link' => $link,
            ]);
        } catch (\Throwable $e) {
            ActivityLogger::manual('sms_failed', 'پیامک', null, [], [
                'type' => 'patient_file_landing',
                'recipient' => $recipient,
                'patient_name' => $patientName,
                'appointment_id' => $appointment->id,
                'message' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * نام مراجع و پزشک اگر از ردیف صفحه خالی رسیده باشد، از خود نوبت ذخیره‌شده (پزشک خدمات) و
     * پروندهٔ بیمار خوانده می‌شود؛ پیامک فقط وقتی متوقف می‌شود که واقعاً جایی ثبت نشده باشد.
     */
    private function fillAppointmentSmsGaps(array $data): array
    {
        $appointment = ! empty($data['appointment_id']) ? Appointment::query()->find($data['appointment_id']) : null;
        if (trim((string) ($data['patient_name'] ?? '')) === '') {
            $patient = Patient::query()
                ->when($appointment?->file_number, fn ($query, $file) => $query->where('file_number', $file))
                ->when(! $appointment?->file_number, fn ($query) => $query->where('phone', $data['patient_phone']))
                ->first();
            $data['patient_name'] = trim((string) ($appointment?->lastname ?? ''))
                ?: trim((string) ($patient ? $patient->first_name.' '.$patient->last_name : ''));
        }
        $doctors = collect($data['doctors'] ?? [])->map(fn ($name) => trim((string) $name))->filter();
        if ($doctors->isEmpty() && $appointment) {
            $doctors = collect(preg_split('/[،,]+/u', (string) $appointment->doctor))
                ->merge(collect($appointment->services ?: [])->map(fn ($service) => is_array($service) ? ($service['doctor'] ?? '') : ''))
                ->map(fn ($name) => trim((string) $name))->filter()->unique()->take(2);
        }
        $data['doctors'] = $doctors->values()->all();

        return $data;
    }

    private function paramsFor(string $type, array $values): array
    {
        return match($type) {
            'appointment' => [$values['name'] ?? '', $values['date'] ?? '', $values['time'] ?? '', $values['doctor'] ?? '', $values['clinic'] ?? ''],
            // Instagram + maps URLs: sanitize slots; pad short names for legacy URL-last SHSMS bodies.
            'info' => [
                SmsLinkSafety::rtlLinkSafeName($values['name'] ?? ''),
                $values['clinic_address'] ?? '',
                SmsLinkSafety::instagramLink($values['clinic_instagram_url'] ?? ''),
                $values['clinic_phone'] ?? '',
                SmsLinkSafety::httpsLink($values['clinic_location_url'] ?? ''),
            ],
            'cancel', 'appointment_reminder' => [$values['name'] ?? '', $values['date'] ?? '', $values['time'] ?? ''],
            'patient_file_landing' => [
                SmsLinkSafety::rtlLinkSafeName($values['name'] ?? ''),
                AppSetting::clinicName(),
                SmsLinkSafety::httpsLink($values['link'] ?? ''),
            ],
            'landing_page' => [
                SmsLinkSafety::rtlLinkSafeName($values['name'] ?? ''),
                $values['title'] ?? AppSetting::clinicName(),
                SmsLinkSafety::httpsLink($values['link'] ?? ''),
            ],
            'welcome' => [
                SmsLinkSafety::rtlLinkSafeName($values['name'] ?? ''),
                AppSetting::clinicName(),
                SmsLinkSafety::httpsLink($values['link'] ?? ''),
            ],
            'prescription_item' => [
                $values['name'] ?? '',
                trim((string) ($values['drug_name'] ?? '')),
                trim((string) ($values['dose'] ?? '')) ?: '-',
                collect([$values['quantity'] ?? '', $values['usage_method'] ?? ''])->map(fn ($v) => trim((string) $v))->filter()->implode('، ') ?: '-',
                AppSetting::clinicName(),
            ],
            'referral_credit' => [$values['name'] ?? '', $values['amount'] ?? '', $values['balance'] ?? ''],
            'treatment_care' => [
                SmsLinkSafety::rtlLinkSafeName($values['name'] ?? ''),
                SmsLinkSafety::httpsLink($values['link'] ?? ''),
            ],
            'payment_link' => [
                SmsLinkSafety::rtlLinkSafeName($values['name'] ?? ''),
                SmsLinkSafety::httpsLink($values['link'] ?? ''),
                $values['amount'] ?? '',
            ],
            default => array_values($values),
        };
    }

    private function satisfactionLink(Request $request, int $appointmentId): string
    {
        $appointment = Appointment::findOrFail($appointmentId);
        $patient = Patient::query()
            ->when($appointment->file_number, fn ($query, $value) => $query->where('file_number', $value))
            ->when(! $appointment->file_number && $appointment->phone, fn ($query) => $query->where('phone', $appointment->phone))
            ->first();
        $invite = SatisfactionInvitation::firstOrNew(['appointment_id'=>$appointment->id]);
        if (! $invite->exists) {
            do { $token = Str::upper(Str::random(12)); } while (SatisfactionInvitation::where('token', $token)->exists());
            $integration = SatisfactionIntegration::settings();
            $form = SatisfactionController::form();
            $form['patient_name'] = trim((string) ($patient ? $patient->first_name.' '.$patient->last_name : $appointment->lastname));
            $form['clinic_name'] = AppSetting::clinicName();
            $form['logo_url'] = (string) AppSetting::getByKey('company_logo', '');
            $invite->fill([
                'token'=>$token, 'patient_id'=>$patient?->id, 'form_snapshot'=>$form,
                'expires_at'=>now()->addDays(30),
                'delivery_mode'=>$integration['enabled'] ? 'external' : 'internal',
                'delivery_url'=>$integration['enabled'] ? $integration['page_url'] : null,
            ]);
        }
        $invite->sent_at = now(); $invite->save();
        if ($invite->delivery_mode === 'external') {
            return $invite->delivery_url.'?satisfaction_token='.rawurlencode($invite->token);
        }

        return $this->tenantFrontendUrl($request).'/r/'.$invite->token;
    }

    /** @return array{0: PatientFileInvitation, 1: string} */
    private function patientFileLink(Request $request, Appointment $appointment, ?Patient $patient): array
    {
        $invite = PatientFileInvitation::firstOrNew(['appointment_id' => $appointment->id]);
        if (! $invite->exists) {
            do {
                $token = Str::upper(Str::random(8));
            } while (PatientFileInvitation::where('token', $token)->exists());

            $invite->fill([
                'token' => $token,
                'patient_id' => $patient?->id,
                'expires_at' => now()->addDays(30),
            ]);
        } else {
            if (! $invite->patient_id && $patient) {
                $invite->patient_id = $patient->id;
            }
            if ($invite->expires_at?->isPast() && ! $invite->submitted_at) {
                $invite->expires_at = now()->addDays(30);
            }
        }
        $invite->save();

        return [$invite, $this->tenantFrontendUrl($request).'/p/'.$invite->token];
    }

    private function resolveAppointmentPatient(Appointment $appointment, string $normalizedPhone, PatientFileService $patientFiles): ?Patient
    {
        $fileNumber = $patientFiles->normalizeDigits($appointment->file_number ?? '');
        if ($fileNumber !== '') {
            $patient = Patient::query()
                ->whereRaw($patientFiles->normalizedDigitColumn('file_number').' = ?', [$fileNumber])
                ->first();
            if ($patient) {
                return $patient;
            }
        }

        if ($normalizedPhone !== '') {
            return Patient::query()
                ->whereRaw($patientFiles->normalizedDigitColumn('phone').' = ?', [$normalizedPhone])
                ->first();
        }

        return null;
    }

    private function tenantFrontendUrl(Request $request): string
    {
        $configuredUrl = (string) config('app.frontend_url', config('app.url'));
        $configuredParts = parse_url($configuredUrl) ?: [];
        $requestHost = strtolower($request->getHost());

        $tenantDomains = tenant()?->domains()
            ->orderBy('id')
            ->pluck('domain')
            ->map(fn ($domain) => trim((string) $domain))
            ->filter()
            ->values() ?? collect();

        $tenantHosts = $tenantDomains->map(function (string $domain): string {
            $host = parse_url(str_contains($domain, '://') ? $domain : 'http://'.$domain, PHP_URL_HOST);

            return strtolower((string) ($host ?: $domain));
        })->filter()->values();

        // Prefer Origin/Referer so local Vite ports (e.g. demo.localhost:5175) survive
        // the API proxy rewriting Host without a port.
        foreach (['Origin', 'Referer'] as $header) {
            $candidate = trim((string) $request->headers->get($header));
            if ($candidate === '') {
                continue;
            }
            $parts = parse_url($candidate) ?: [];
            $host = strtolower((string) ($parts['host'] ?? ''));
            if ($host === '' || empty($parts['scheme'])) {
                continue;
            }
            $matchesTenant = $tenantHosts->contains($host);
            $matchesRequest = $host === $requestHost;
            if (! $matchesTenant && ! $matchesRequest) {
                continue;
            }
            $port = $parts['port'] ?? null;

            return $parts['scheme'].'://'.$host.($port ? ':'.$port : '');
        }

        // FRONTEND_URLS / cors.allowed_origins may list the live local SPA URL with the correct Vite port.
        $allowedFrontends = collect(config('cors.allowed_origins', []))
            ->map(fn ($url) => trim((string) $url))
            ->filter()
            ->values();
        $fromAllowed = $allowedFrontends->first(function (string $url) use ($requestHost, $tenantHosts): bool {
            $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));

            return $host !== '' && ($host === $requestHost || $tenantHosts->contains($host));
        });
        if ($fromAllowed) {
            return rtrim($fromAllowed, '/');
        }

        $tenantDomain = $tenantDomains->first(function (string $domain) use ($requestHost): bool {
            $host = parse_url(str_contains($domain, '://') ? $domain : 'http://'.$domain, PHP_URL_HOST);

            return strtolower((string) $host) === $requestHost;
        }) ?? $tenantDomains->first();

        if (! $tenantDomain) {
            return rtrim($configuredUrl, '/');
        }

        $domainHasScheme = str_contains($tenantDomain, '://');
        $tenantParts = parse_url($domainHasScheme ? $tenantDomain : 'http://'.$tenantDomain) ?: [];
        $scheme = ($domainHasScheme ? ($tenantParts['scheme'] ?? null) : null)
            ?? ($configuredParts['scheme'] ?? $request->getScheme());
        $host = $tenantParts['host'] ?? $tenantDomain;
        $port = $tenantParts['port'] ?? ($configuredParts['port'] ?? null);

        return $scheme.'://'.$host.($port ? ':'.$port : '');
    }
}

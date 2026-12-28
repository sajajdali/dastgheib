<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Support\SmsLinkSafety;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ShsmsService
{
    public function send(string $recipient, string $message): void
    {
        $template = config('shsms.text_template') ?: config('services.shsms.text_template');

        if (! $template) {
            if ($this->isSandbox()) {
                Log::info('SHSMS sandbox text message', [
                    'receptor' => $recipient,
                    'message' => $message,
                ]);

                return;
            }

            throw new \RuntimeException('ارسال پیامک در حال حاضر ممکن نیست.');
        }

        $this->sendTemplate($recipient, $template, [$message]);
    }

    public function sendTemplate(string $recipient, string $template, array $params = []): void
    {
        $query = [
            'receptor' => $recipient,
            'template' => $template,
        ];

        foreach (SmsLinkSafety::sanitizeParams($params) as $parameter) {
            $query['param'][] = $parameter;
        }

        // در محیط آزمایشی هیچ اتصال بیرونی لازم نیست؛ پیام فقط در log ثبت می‌شود.
        if ($this->isSandbox()) {
            Log::info('SHSMS sandbox template message', $query);
            return;
        }

        if (! $this->hasCredentials()) {
            throw new \RuntimeException('ارسال پیامک در حال حاضر ممکن نیست.');
        }

        Http::withToken($this->apiToken())
            ->acceptJson()
            ->get($this->endpoint(), $query)
            ->throw();
    }

    /**
     * قالب‌ها را به‌صورت دسته‌ای در حساب SHSMS همین کلینیک می‌سازد (POST /api/v1/templates/sync).
     * عنوانی که از قبل باشد تغییر نمی‌کند؛ قالب‌های تازه در SHSMS همان لحظه تأییدشده ساخته می‌شوند.
     */
    public function syncTemplates(array $templates): array
    {
        return $this->templatesRequest('post', '/templates/sync', ['templates' => array_values($templates)]);
    }

    /** قالب ردشده را با متن اصلاح‌شده دوباره برای بررسی می‌فرستد (POST /api/v1/templates/resubmit). */
    public function resubmitTemplate(string $title, string $body): array
    {
        return $this->templatesRequest('post', '/templates/resubmit', ['title' => $title, 'body' => $body])['data'] ?? [];
    }

    /** وضعیت قالب‌های حساب (GET /api/v1/templates) با فیلتر عنوان. */
    public function listTemplates(array $titles): array
    {
        if ($titles === []) {
            return [];
        }

        return $this->templatesRequest('get', '/templates', ['titles' => array_values($titles)])['data'] ?? [];
    }

    private function templatesRequest(string $method, string $path, array $payload): array
    {
        if ($this->isSandbox()) {
            throw new \RuntimeException('در حالت آزمایشی پیامک (SMS_SEND_SANDBOX) اتصال به SHSMS غیرفعال است.');
        }
        if (! filled($this->apiToken()) || ! filled($base = $this->apiBase())) {
            throw new \RuntimeException('ابتدا کلید API حساب SHSMS را در تنظیمات پیامک ذخیره کنید.');
        }

        try {
            $response = Http::withToken($this->apiToken())
                ->acceptJson()
                ->timeout(20)
                ->{$method}($base.$path, $payload);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new \RuntimeException('اتصال به SHSMS برقرار نشد. کمی بعد دوباره تلاش کنید.');
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new \RuntimeException('کلید API حساب SHSMS معتبر نیست یا برای این IP مجاز نیست.');
        }
        if ($response->status() === 404) {
            throw new \RuntimeException('نسخهٔ فعلی SHSMS هنوز از تعریف خودکار قالب پشتیبانی نمی‌کند.');
        }
        if (! $response->successful()) {
            // فقط کد وضعیت لاگ می‌شود؛ توکن و بدنهٔ پاسخ در لاگ نمی‌آیند.
            Log::warning('SHSMS templates request failed', ['path' => $path, 'status' => $response->status()]);
            throw new \RuntimeException('SHSMS درخواست قالب‌ها را نپذیرفت (کد '.$response->status().').');
        }

        return (array) $response->json();
    }

    /** آدرس پایهٔ API نسخهٔ ۱؛ اگر SHSMS_API_BASE تنظیم نشده باشد از SHSMS_ENDPOINT ساخته می‌شود. */
    private function apiBase(): ?string
    {
        $configured = config('services.shsms.api_base') ?: config('shsms.api_base');
        if (filled($configured)) {
            return rtrim((string) $configured, '/');
        }

        $endpoint = (string) $this->endpoint();
        $parts = parse_url($endpoint);
        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        $prefix = ($pos = strpos($path, '/api/v1')) !== false ? substr($path, 0, $pos) : '';

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').$prefix.'/api/v1';
    }

    /** درخواست به SHSMS رسیده ولی پاسخ به‌موقع نیامده؛ شاید پیام ارسال شده باشد. */
    public static function mayHaveBeenDelivered(\Throwable $error): bool
    {
        return $error instanceof \Illuminate\Http\Client\ConnectionException
            && str_contains($error->getMessage(), 'Operation timed out');
    }

    /** Each clinic must use the SHSMS account saved in its own tenant settings. */
    public function hasCredentials(): bool
    {
        return filled($this->endpoint()) && filled($this->apiToken());
    }

    private function endpoint(): ?string
    {
        return config('services.shsms.endpoint') ?: config('shsms.endpoint');
    }

    private function apiToken(): ?string
    {
        $encryptedToken = AppSetting::getByKey('shsms_api_token');

        if (filled($encryptedToken)) {
            try {
                return Crypt::decryptString($encryptedToken);
            } catch (DecryptException) {
                Log::warning('The clinic SHSMS token could not be decrypted.');
            }
        }

        return null;
    }

    public function isSandbox(): bool
    {
        return (bool) config('services.shsms.sandbox') || (bool) config('shsms.sandbox');
    }
}

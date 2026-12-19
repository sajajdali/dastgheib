<?php

namespace App\Services;

use App\Support\VoipIntegration;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * مکالمات ضبط‌شدهٔ مرکز تلفن (مثل Issabel).
 * پنل مرکز تماس در رویداد call.ended یا recording.ready نشانی فایل را می‌فرستد؛ فایل از همان سرور
 * تنظیم‌شده خوانده و از مسیر خود برنامه پخش می‌شود، پس نشانی و رمز سرور تلفن به مرورگر نمی‌رسد.
 */
class CallRecordingService
{
    public const EVENT_READY = 'recording.ready';

    /** نمونهٔ تماس‌ها برای نسخهٔ دمو؛ فایل‌ها در public/demo-calls فرانت هستند. */
    private const DEMO = [
        ['file' => 'call-1.mp3', 'days' => 1, 'time' => '10:42', 'direction' => 'inbound', 'agent' => 'مریم احمدی', 'extension' => '101'],
        ['file' => 'call-2.mp3', 'days' => 4, 'time' => '17:15', 'direction' => 'outbound', 'agent' => 'سارا محمدی', 'extension' => '104'],
        ['file' => 'call-3.mp3', 'days' => 12, 'time' => '12:08', 'direction' => 'inbound', 'agent' => null, 'extension' => '102'],
    ];
    private const DEMO_SECONDS = [16, 11, 9];

    public function recordFromEvent(array $event, ?string $phone): void
    {
        $data = $event['data'];
        if (! in_array($event['event'], ['call.ended', self::EVENT_READY], true)) return;
        $url = $data['recordingUrl'] ?? $data['recording_url'] ?? (is_array($data['recording'] ?? null) ? ($data['recording']['url'] ?? null) : ($data['recording'] ?? null));
        $current = DB::table('voip_call_recordings')->where('call_id', $event['callId'])->first();
        // تماس بدون فایل ضبط‌شده ردیف نمی‌سازد.
        if (! $current && (! is_string($url) || trim($url) === '')) return;

        $operator = $data['operator'] ?? null;
        $started = $data['startedAt'] ?? null;
        $ended = $data['endedAt'] ?? null;
        $duration = $data['duration'] ?? $data['talkSeconds'] ?? null;
        if (! is_numeric($duration) && $started && $ended) $duration = Carbon::parse($started)->diffInSeconds(Carbon::parse($ended), true);
        $direction = ($data['direction'] ?? null) ? ($data['direction'] === 'outbound' ? 'outbound' : 'inbound') : null;

        $values = array_filter([
            'phone' => $phone,
            'direction' => $direction,
            'agent' => is_array($operator) ? ($operator['name'] ?? null) : (is_string($operator) ? $operator : null),
            'extension' => $data['extension'] ?? (is_array($operator) ? ($operator['extension'] ?? null) : null),
            'started_at' => $started ? Carbon::parse($started)->utc()->format('Y-m-d H:i:s.v') : null,
            'duration' => is_numeric($duration) ? max(0, (int) round((float) $duration)) : null,
            'audio_url' => is_string($url) && trim($url) !== '' ? mb_substr(trim($url), 0, 1000) : null,
        ], fn ($value) => $value !== null);

        if ($current) {
            DB::table('voip_call_recordings')->where('id', $current->id)->update($values + ['updated_at' => now()]);
        } else {
            DB::table('voip_call_recordings')->insert($values + [
                'call_id' => $event['callId'],
                'started_at' => Carbon::parse($event['occurredAt'])->utc()->format('Y-m-d H:i:s.v'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function isDemo(): bool
    {
        return in_array((string) tenant('id'), (array) config('voip.demo_tenants', ['demo']), true);
    }

    /** @return array<int, array<string, mixed>> */
    public function forPhone(string $phone): array
    {
        $key = substr(FollowupAutomaticSmsService::normalizePhone($phone), -10);
        if (strlen($key) < 7) return [];
        $calls = DB::table('voip_call_recordings')->whereNotNull('audio_url')
            ->whereIn('phone', [$key, '0'.$key, '98'.$key, '+98'.$key])
            ->orderByDesc('started_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn ($call) => [
                'id' => $call->id,
                'phone' => $call->phone,
                'direction' => $call->direction,
                'agent' => $call->agent,
                'extension' => $call->extension,
                'started_at' => $call->started_at ? Carbon::parse($call->started_at, 'UTC')->toIso8601String() : null,
                'duration' => (int) $call->duration,
                'audio' => "/api/followups/recordings/{$call->id}/audio",
            ])->all();

        return $calls === [] && $this->isDemo() ? $this->demoCalls($phone) : $calls;
    }

    public function stream(int $id, ?string $range): Response
    {
        $call = DB::table('voip_call_recordings')->where('id', $id)->first();
        abort_unless($call && $call->audio_url, 404, 'فایل مکالمه پیدا نشد.');
        $url = $this->resolveUrl($call->audio_url);
        abort_unless($url, 422, 'نشانی سرور ضبط مکالمات در «تنظیمات ← ارتباط با VoIP» ثبت نشده یا با نشانی این فایل یکی نیست.');

        $settings = VoipIntegration::recordingServer();
        $client = Http::timeout(60)->connectTimeout(10)->withoutRedirecting()->withOptions(['stream' => true]);
        if ($settings['username'] !== '') $client = $client->withBasicAuth($settings['username'], $settings['password']);
        if ($range && preg_match('/^bytes=\d*-\d*$/', $range)) $client = $client->withHeaders(['Range' => $range]);
        try {
            $upstream = $client->get($url);
        } catch (\Throwable) {
            abort(502, 'سرور تلفن پاسخ نداد.');
        }
        abort_unless($upstream->successful(), $upstream->status() === 404 ? 404 : 502, 'فایل مکالمه از سرور تلفن دریافت نشد.');

        $type = strtolower(trim(explode(';', $upstream->header('Content-Type'))[0]));
        $headers = array_filter([
            // فقط صدا برمی‌گردد؛ پاسخ HTML سرور تلفن (مثلاً صفحهٔ ورود) نباید در دامنهٔ ما اجرا شود.
            'Content-Type' => str_starts_with($type, 'audio/') ? $type : $this->typeFromName($url),
            'Content-Length' => $upstream->header('Content-Length'),
            'Content-Range' => $upstream->header('Content-Range'),
            'Accept-Ranges' => $upstream->header('Accept-Ranges') ?: ($upstream->status() === 206 ? 'bytes' : ''),
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $body = $upstream->toPsrResponse()->getBody();

        return response()->stream(function () use ($body): void {
            while (! $body->eof()) {
                echo $body->read(65536);
                flush();
            }
        }, $upstream->status(), $headers);
    }

    /** نشانی فقط روی همان سروری پذیرفته می‌شود که مدیر در تنظیمات ثبت کرده است. */
    private function resolveUrl(string $audio): ?string
    {
        $base = VoipIntegration::recordingServer()['url'];
        if ($base === '') return null;
        if (! preg_match('#^https?://#i', $audio)) {
            if (str_contains($audio, '..')) return null;

            return rtrim($base, '/').'/'.ltrim($audio, '/');
        }
        $origin = fn (string $url) => [
            strtolower((string) parse_url($url, PHP_URL_SCHEME)), strtolower((string) parse_url($url, PHP_URL_HOST)),
            parse_url($url, PHP_URL_PORT) ?: (str_starts_with(strtolower($url), 'https') ? 443 : 80),
        ];

        return $origin($audio) === $origin($base) ? $audio : null;
    }

    private function typeFromName(string $url): string
    {
        return match (strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))) {
            'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'gsm' => 'audio/x-gsm', default => 'audio/mpeg',
        };
    }

    private function demoCalls(string $phone): array
    {
        return array_map(fn (array $call, int $index) => [
            'id' => 'demo-'.($index + 1),
            'phone' => $phone,
            'direction' => $call['direction'],
            'agent' => $call['agent'],
            'extension' => $call['extension'],
            'started_at' => now()->subDays($call['days'])->setTimeFromTimeString($call['time'])->toIso8601String(),
            'duration' => self::DEMO_SECONDS[$index],
            'audio' => '/demo-calls/'.$call['file'],
        ], self::DEMO, array_keys(self::DEMO));
    }
}

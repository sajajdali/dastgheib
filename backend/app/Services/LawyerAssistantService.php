<?php

namespace App\Services;

use App\Reporting\DynamicReports\JalaliMonthWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** «وکیل‌یار»: گفت‌وگو با وکیل مجموعه، سهمیهٔ ماهانه و درخواست‌های مشاورهٔ تلفنی (دیتابیس مرکزی). */
final class LawyerAssistantService
{
    public const DISK = 'lawyer';

    public const STATUSES = ['pending', 'confirmed', 'scheduled', 'done', 'expired', 'rejected'];

    private const TIMEZONE = 'Asia/Tehran';

    private const DEFAULTS = [
        'intro' => "سلام، به وکیل‌یار خوش آمدید.\nاینجا می‌توانید پرسش‌های حقوقی مرتبط با فعالیت پزشکی، کلینیک، قراردادها، مسئولیت‌های قانونی و شکایات را برای وکیل مجموعه بنویسید و در صورت نیاز عکس مدارک را هم بفرستید.\nپاسخ وکیل در همین صفحه نمایش داده می‌شود.",
        'monthly_quota' => 2,
        'price' => 1400000,
        'duration_minutes' => 30,
        'card_number' => '',
        'card_holder' => '',
        'bank_name' => '',
        'iban' => '',
        'payment_guide' => 'مبلغ مشاوره را به حساب زیر واریز کنید، سپس تصویر فیش را همراه اطلاعات خود بفرستید.',
    ];

    public function __construct(private readonly JalaliMonthWindow $jalali)
    {
    }

    public function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    // ------------------------------------------------------------ settings

    public function settings(): array
    {
        $stored = json_decode((string) $this->db()->table('central_lawyer_settings')->orderBy('id')->value('data'), true);

        return [...self::DEFAULTS, ...array_intersect_key(is_array($stored) ? $stored : [], self::DEFAULTS)];
    }

    public function saveSettings(array $data): array
    {
        $next = [...$this->settings(), ...array_intersect_key($data, self::DEFAULTS)];
        $json = json_encode($next, JSON_UNESCAPED_UNICODE);
        $id = $this->db()->table('central_lawyer_settings')->orderBy('id')->value('id');
        $id
            ? $this->db()->table('central_lawyer_settings')->where('id', $id)->update(['data' => $json, 'updated_at' => now()])
            : $this->db()->table('central_lawyer_settings')->insert(['data' => $json, 'created_at' => now(), 'updated_at' => now()]);

        return $next;
    }

    public function paymentReady(array $settings): bool
    {
        return $settings['card_number'] !== '' || $settings['iban'] !== '';
    }

    // ------------------------------------------------------------ chat

    public function quota(string $tenantId): array
    {
        $limit = (int) $this->settings()['monthly_quota'];
        $used = $this->db()->table('central_lawyer_messages')
            ->where('tenant_id', $tenantId)->where('quota_month', $this->currentMonth())->count();
        $canReply = $this->canReplyFree($tenantId);

        return [
            'limit' => $limit,
            'used' => $used,
            'remaining' => max(0, $limit - $used),
            'free_reply' => $canReply,
            'can_send' => $canReply || $used < $limit,
        ];
    }

    /** @param array<int, UploadedFile> $images */
    public function ask(string $tenantId, ?int $userId, ?string $userName, string $body, array $images): object
    {
        $files = $this->storeImages($images, "messages/{$tenantId}");
        try {
            $id = $this->db()->transaction(function () use ($tenantId, $userId, $userName, $body, $files) {
                // قفل روی ردیف مرکز تا دو ارسال همزمان از سهمیه رد نشوند.
                $this->db()->table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
                $quota = $this->quota($tenantId);
                if (! $quota['can_send']) {
                    throw ValidationException::withMessages(['quota' => 'اعتبار پرسش‌های رایگان شما در این ماه به پایان رسیده است']);
                }

                return $this->insertMessage($tenantId, 'clinic', $userId, $userName, $body, $files,
                    $quota['free_reply'] ? null : $this->currentMonth(), false);
            });
        } catch (\Throwable $exception) {
            Storage::disk(self::DISK)->delete(array_column($files, 'path'));
            throw $exception;
        }

        return $this->message($id);
    }

    /** @param array<int, UploadedFile> $images */
    public function answer(string $tenantId, ?int $adminId, ?string $adminName, string $body, array $images, bool $allowsReply): object
    {
        $files = $this->storeImages($images, "messages/{$tenantId}");
        $id = $this->insertMessage($tenantId, 'lawyer', $adminId, $adminName, $body, $files, null, $allowsReply);

        return $this->message($id);
    }

    public function messages(string $tenantId, int $limit = 300): array
    {
        return $this->db()->table('central_lawyer_messages')->where('tenant_id', $tenantId)
            ->orderByDesc('id')->limit($limit)->get()->reverse()->values()->all();
    }

    public function message(int $id): ?object
    {
        return $this->db()->table('central_lawyer_messages')->find($id);
    }

    public function markRead(string $tenantId, string $sender): void
    {
        $this->db()->table('central_lawyer_messages')->where('tenant_id', $tenantId)
            ->where('sender', $sender)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function messageData(object $message, string $fileBase): array
    {
        $files = json_decode((string) $message->attachments, true) ?: [];

        return [
            'id' => (int) $message->id,
            'sender' => $message->sender,
            'user_name' => $message->user_name,
            'body' => $message->body,
            'images' => array_map(fn (int $index) => "{$fileBase}/messages/{$message->id}/{$index}", array_keys($files)),
            'allows_reply' => (bool) $message->allows_reply,
            'created_at' => $this->iso($message->created_at),
        ];
    }

    // ------------------------------------------------------------ consultations

    public function createConsultation(string $tenantId, ?int $userId, ?string $userName, array $data, UploadedFile $receipt): object
    {
        $settings = $this->settings();
        $path = $this->storeImages([$receipt], "receipts/{$tenantId}")[0]['path'];
        $id = $this->db()->table('central_lawyer_consultations')->insertGetId([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'user_name' => $userName,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'phone' => $data['phone'],
            'subject' => $data['subject'],
            'receipt_path' => $path,
            'price' => $settings['price'],
            'duration_minutes' => $settings['duration_minutes'],
            'status' => 'pending',
            'history' => $this->history([], 'submitted', $userName),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->consultation($id);
    }

    public function consultation(int $id): ?object
    {
        $this->expireOverdue();

        return $this->db()->table('central_lawyer_consultations')->find($id);
    }

    public function consultations(?string $tenantId = null): array
    {
        $this->expireOverdue();

        return $this->db()->table('central_lawyer_consultations')
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderByDesc('id')->limit(500)->get()->all();
    }

    /** اعتبار جلسه تا پایان روز تعیین‌شده است؛ هنگام خواندن بررسی می‌شود تا به کرون وابسته نباشد. */
    public function expireOverdue(): void
    {
        $overdue = $this->db()->table('central_lawyer_consultations')->where('status', 'scheduled')
            ->where('scheduled_at', '<', CarbonImmutable::now(self::TIMEZONE)->startOfDay()->format('Y-m-d H:i:s'))->get();
        foreach ($overdue as $row) {
            $this->db()->table('central_lawyer_consultations')
                ->where('id', $row->id)->where('status', 'scheduled')->where('scheduled_at', $row->scheduled_at)
                ->update([
                    'status' => 'expired',
                    'clinic_unread' => true,
                    'history' => $this->history($row, 'expired', null, ['scheduled_at' => $this->iso($row->scheduled_at)]),
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * تنها راه تغییر وضعیت، تاریخ یا فعال‌سازی مجدد؛ فقط از پنل مرکزی صدا زده می‌شود.
     */
    public function decide(int $id, string $action, ?string $adminName, ?string $scheduledAt, ?string $note): object
    {
        $this->expireOverdue();
        $this->db()->transaction(function () use ($id, $action, $adminName, $scheduledAt, $note) {
            $row = $this->db()->table('central_lawyer_consultations')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);

            $allowed = [
                'confirm_payment' => ['pending', 'rejected'],
                'schedule' => ['confirmed', 'scheduled', 'expired'],
                'done' => ['scheduled', 'expired'],
                'expire' => ['scheduled'],
                'reject' => ['pending', 'confirmed'],
                'note' => self::STATUSES,
            ][$action];
            if (! in_array($row->status, $allowed, true)) {
                throw ValidationException::withMessages(['action' => $action === 'schedule'
                    ? 'ابتدا پرداخت این درخواست را تأیید کنید.'
                    : 'این تغییر در وضعیت فعلی درخواست ممکن نیست.']);
            }

            $payload = ['clinic_unread' => true, 'updated_at' => now()];
            $extra = [];
            if ($note !== null) {
                $payload['admin_note'] = $note === '' ? null : $note;
            }
            switch ($action) {
                case 'confirm_payment':
                    $payload += ['status' => 'confirmed', 'payment_confirmed_at' => now(), 'payment_confirmed_by' => $adminName];
                    break;
                case 'schedule':
                    $date = CarbonImmutable::parse($scheduledAt, self::TIMEZONE);
                    if ($date->isPast()) {
                        throw ValidationException::withMessages(['scheduled_at' => 'زمان مشاوره باید در آینده باشد.']);
                    }
                    $payload += ['status' => 'scheduled', 'scheduled_at' => $date->format('Y-m-d H:i:s')];
                    $extra = ['scheduled_at' => $date->toIso8601String()];
                    $action = match (true) {
                        $row->status === 'expired' => 'reactivated',
                        $row->status === 'scheduled' => 'rescheduled',
                        default => 'scheduled',
                    };
                    break;
                case 'done':
                    $payload['status'] = 'done';
                    break;
                case 'expire':
                    $payload['status'] = 'expired';
                    $action = 'expired';
                    break;
                case 'reject':
                    $payload['status'] = 'rejected';
                    $payload += ['payment_confirmed_at' => null, 'payment_confirmed_by' => null];
                    break;
            }
            $payload['history'] = $this->history($row, $action, $adminName, $extra);
            $this->db()->table('central_lawyer_consultations')->where('id', $id)->update($payload);
        });

        return $this->consultation($id);
    }

    public function consultationData(object $row, string $fileBase): array
    {
        return [
            'id' => (int) $row->id,
            'tenant_id' => $row->tenant_id,
            'user_name' => $row->user_name,
            'first_name' => $row->first_name,
            'last_name' => $row->last_name,
            'phone' => $row->phone,
            'subject' => $row->subject,
            'receipt_url' => "{$fileBase}/receipts/{$row->id}",
            'price' => (int) $row->price,
            'duration_minutes' => (int) $row->duration_minutes,
            'status' => $row->status,
            'payment_confirmed_at' => $this->iso($row->payment_confirmed_at),
            'payment_confirmed_by' => $row->payment_confirmed_by,
            'scheduled_at' => $this->iso($row->scheduled_at),
            'admin_note' => $row->admin_note,
            'history' => json_decode((string) $row->history, true) ?: [],
            'clinic_unread' => (bool) $row->clinic_unread,
            'created_at' => $this->iso($row->created_at),
        ];
    }

    // ------------------------------------------------------------ files

    /** عکس‌ها و فیش‌ها محرمانه‌اند: بیرون از مسیر عمومی، فقط از راه مسیرهای دارای مجوز. */
    public function imageResponse(?string $path): BinaryFileResponse
    {
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        return response()->file(Storage::disk(self::DISK)->path($path), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function attachmentPath(object $message, int $index): ?string
    {
        return (json_decode((string) $message->attachments, true) ?: [])[$index]['path'] ?? null;
    }

    // ------------------------------------------------------------ internals

    private function canReplyFree(string $tenantId): bool
    {
        $last = $this->db()->table('central_lawyer_messages')->where('tenant_id', $tenantId)
            ->orderByDesc('id')->first(['sender', 'allows_reply']);

        return $last && $last->sender === 'lawyer' && (bool) $last->allows_reply;
    }

    private function currentMonth(): string
    {
        return substr($this->jalali->date(CarbonImmutable::now(self::TIMEZONE)), 0, 7);
    }

    /** @param array<int, UploadedFile> $images */
    private function storeImages(array $images, string $directory): array
    {
        return array_map(function (UploadedFile $file) use ($directory) {
            $path = $file->store($directory, self::DISK);
            if (! $path) {
                throw ValidationException::withMessages(['images' => 'ذخیرهٔ عکس انجام نشد؛ دوباره تلاش کنید.']);
            }

            return ['path' => $path];
        }, array_values($images));
    }

    private function insertMessage(string $tenantId, string $sender, ?int $userId, ?string $userName, string $body, array $files, ?string $month, bool $allowsReply): int
    {
        return $this->db()->table('central_lawyer_messages')->insertGetId([
            'tenant_id' => $tenantId,
            'sender' => $sender,
            'user_id' => $userId,
            'user_name' => $userName,
            'body' => $body === '' ? null : $body,
            'attachments' => $files ? json_encode($files) : null,
            'quota_month' => $month,
            'allows_reply' => $allowsReply,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function history(object|array $row, string $event, ?string $by, array $extra = []): string
    {
        $items = is_object($row) ? (json_decode((string) $row->history, true) ?: []) : [];
        $items[] = ['event' => $event, 'by' => $by, 'at' => now()->toIso8601String(), ...$extra];

        return json_encode($items, JSON_UNESCAPED_UNICODE);
    }

    private function iso(?string $value): ?string
    {
        return $value ? CarbonImmutable::parse($value, config('app.timezone'))->toIso8601String() : null;
    }
}

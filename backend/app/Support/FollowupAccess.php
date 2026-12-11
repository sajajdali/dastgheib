<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\User;

/**
 * دسترسی جزئی ماژول پیگیری و کمپین‌ها.
 *
 * ستون‌ها: followups.columns.{key}.view / .edit (کلید مثل config/roles.php).
 * ردیف: افزودن = followups.create، حذف = followups.rows.delete، ویرایش کلی = followups.update.
 * کمپین: ایجاد = followups.campaigns، ویرایش = followups.campaigns.edit،
 * آرشیو = followups.campaigns.archive، حذف = followups.campaigns.delete، مالی = followups.campaign_cost.
 */
class FollowupAccess
{
    /** ستون جدول ⇐ کلیدهای ردیف در ui_payload.rows */
    public const COLUMNS = [
        'full_name' => ['fullName', 'patient_id', 'file_number', 'avatarUrl', 'customer_level'],
        'phone' => ['phone'],
        'history' => [],
        'contact_date' => ['contactDate', 'contactTime'],
        'follow_up_date' => ['followUpDate'],
        'gender' => ['gender'],
        'consultant' => ['consultant', 'consultantAutoSource'],
        'source' => ['source'],
        'subsection' => ['subsectionId', 'subsectionName', 'rootSectionId', 'sectionPathIds', 'sectionPath', 'serviceId', 'serviceName'],
        'status' => ['status'],
        'description' => ['description', 'notes'],
        'reason' => ['reason'],
        'landing_sms' => ['landingSms', 'landingSmsSent'],
        'automatic_sms' => [],
        'appointment' => ['appointmentRegistered', 'appointmentId', 'appointmentDate', 'appointmentTime', 'appointmentPatientName'],
        'interest' => ['interest'],
    ];

    /** کلیدهای متادیتای کمپین که فقط با «ویرایش کمپین» عوض می‌شوند. */
    private const META_KEYS = ['title', 'source', 'sourceName', 'date', 'description', 'banners', 'attachmentData'];
    private const COST_KEYS = ['cost', 'cpl'];

    public static function canViewColumn(?User $user, string $column): bool
    {
        return (bool) $user?->can("followups.columns.{$column}.view");
    }

    public static function canEditColumn(?User $user, string $column): bool
    {
        // ارسال پیامک لندینگ باید بتواند landingSms / landingSmsSent را ذخیره کند
        // حتی اگر فقط followups.sms داشته باشد (بدون followups.update).
        if ($column === 'landing_sms' && $user?->can('followups.sms')) {
            return true;
        }

        return (bool) $user?->can('followups.update') && (bool) $user?->can("followups.columns.{$column}.edit");
    }

    /** پنهان‌کردن ستون‌های بدون «مشاهده» در ردیف‌هایی که به مرورگر می‌روند. */
    public static function hideRows(array $rows, ?User $user): array
    {
        $hidden = collect(self::COLUMNS)->filter(fn ($fields, $column) => $fields !== [] && ! self::canViewColumn($user, $column));
        if ($hidden->isEmpty()) return $rows;

        return array_map(function ($row) use ($hidden) {
            if (! is_array($row)) return $row;
            foreach ($hidden as $fields) {
                foreach ($fields as $field) {
                    if (! array_key_exists($field, $row)) continue;
                    $row[$field] = is_array($row[$field]) ? [] : (is_bool($row[$field]) ? false : '');
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * فیلدهایی که hideRows برای کاربر خالی کرده را از نسخهٔ واقعی سرور به base_rows برمی‌گرداند
     * تا ادغام سه‌طرفه با پایهٔ جعلی خالی، تداخل کاذب نسازد.
     *
     * @param  array<int, mixed>  $rows
     * @param  array<int, mixed>  $serverRows
     * @return array<int, mixed>
     */
    public static function restoreHiddenFields(array $rows, array $serverRows, ?User $user): array
    {
        $hidden = collect(self::COLUMNS)->filter(fn ($fields, $column) => $fields !== [] && ! self::canViewColumn($user, $column));
        if ($hidden->isEmpty()) return $rows;

        $server = collect($serverRows)->filter(fn ($row) => is_array($row) && isset($row['_localId']))
            ->keyBy(fn ($row) => (string) $row['_localId']);

        return array_map(function ($row) use ($hidden, $server) {
            if (! is_array($row)) return $row;
            $id = (string) ($row['_localId'] ?? '');
            $stored = $id !== '' ? $server->get($id) : null;
            if (! is_array($stored)) return $row;
            foreach ($hidden as $fields) {
                foreach ($fields as $field) {
                    if (array_key_exists($field, $stored)) {
                        $row[$field] = $stored[$field];
                    } else {
                        unset($row[$field]);
                    }
                }
            }

            return $row;
        }, $rows);
    }

    public static function hideCampaign(Campaign $campaign, ?User $user): Campaign
    {
        $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
        if (is_array($payload['rows'] ?? null)) {
            $payload['rows'] = self::hideRows($payload['rows'], $user);
        }
        if (! $user?->can('followups.campaign_cost')) {
            foreach (self::COST_KEYS as $key) unset($payload[$key]);
            $campaign->setAttribute('budget', null);
        }
        if (! $user?->can('followups.campaigns.stats')) {
            $campaign->setAttribute('lead_stats', null);
        }
        $campaign->setAttribute('ui_payload', $payload);

        return $campaign;
    }

    /**
     * ردیف‌های ارسالی کاربر را با مجوزهایش تطبیق می‌دهد:
     * ستون غیرقابل‌ویرایش ⇐ مقدار سرور، ردیف جدید بدون «افزودن» ⇐ نادیده، ردیف حذف‌شده بدون «حذف» ⇐ بازگردانده.
     *
     * @param  array|null  $baseRows  نسخه‌ای که کاربر دیده بود (برای تشخیص حذف در حالت ادغام)
     */
    public static function enforceRows(?User $user, array $incoming, array $serverRows, ?array $baseRows = null): array
    {
        $server = collect($serverRows)->filter(fn ($row) => is_array($row) && isset($row['_localId']))
            ->keyBy(fn ($row) => (string) $row['_localId']);
        $locked = collect(self::COLUMNS)->keys()->reject(fn ($column) => self::canEditColumn($user, $column))->values();
        // ردیف تازه با «افزودن ردیف» پر می‌شود، حتی اگر ویرایش کلی جدول بسته باشد (فقط ستون‌های قابل‌ویرایش).
        $lockedForNew = collect(self::COLUMNS)->keys()
            ->reject(fn ($column) => $user?->can('followups.create') && $user->can("followups.columns.{$column}.edit"))->values();
        $result = [];
        $seen = [];

        foreach ($incoming as $row) {
            if (! is_array($row)) continue;
            $id = (string) ($row['_localId'] ?? '');
            $stored = $id !== '' ? $server->get($id) : null;
            if (! $stored && ! $user?->can('followups.create')) continue;
            foreach (($stored ? $locked : $lockedForNew) as $column) {
                foreach (self::COLUMNS[$column] as $field) {
                    if ($stored) {
                        if (array_key_exists($field, $stored)) $row[$field] = $stored[$field];
                        else unset($row[$field]);
                    } elseif ($column !== 'appointment') {
                        unset($row[$field]);
                    }
                }
            }
            $seen[$id] = true;
            $result[] = $row;
        }

        if (! $user?->can('followups.rows.delete')) {
            $base = $baseRows === null ? null : collect($baseRows)->filter(fn ($row) => is_array($row))
                ->map(fn ($row) => (string) ($row['_localId'] ?? ''))->flip();
            foreach ($server as $id => $row) {
                if (isset($seen[$id])) continue;
                if ($base !== null && ! $base->has($id)) continue;
                $result[] = $row;
            }
        }

        return $result;
    }

    /** متادیتا، هزینه و وضعیت آرشیو کمپین فقط با مجوز مربوط تغییر می‌کند. */
    public static function enforceCampaignMeta(?User $user, array $data, ?Campaign $campaign): array
    {
        if (! $campaign) return $data;
        $stored = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
        $payload = is_array($data['ui_payload'] ?? null) ? $data['ui_payload'] : null;

        if (! $user?->can('followups.campaigns.edit')) {
            foreach (['name', 'channel_id', 'starts_on', 'ends_on', 'note'] as $key) {
                if (array_key_exists($key, $data)) $data[$key] = $campaign->getAttribute($key);
            }
            if ($payload !== null) {
                foreach (self::META_KEYS as $key) {
                    if (array_key_exists($key, $stored)) $payload[$key] = $stored[$key];
                    else unset($payload[$key]);
                }
            }
        }
        if (! $user?->can('followups.campaign_cost')) {
            if (array_key_exists('budget', $data)) $data['budget'] = $campaign->budget;
            if ($payload !== null) {
                foreach (self::COST_KEYS as $key) {
                    if (array_key_exists($key, $stored)) $payload[$key] = $stored[$key];
                    else unset($payload[$key]);
                }
            }
        }
        if (! $user?->can('followups.campaigns.archive')) {
            if (array_key_exists('active', $data)) $data['active'] = (bool) $campaign->active;
            if ($payload !== null) {
                if (array_key_exists('campaignStatus', $stored)) $payload['campaignStatus'] = $stored['campaignStatus'];
                else unset($payload['campaignStatus']);
            }
        }
        if ($payload !== null) $data['ui_payload'] = $payload;

        return $data;
    }
}

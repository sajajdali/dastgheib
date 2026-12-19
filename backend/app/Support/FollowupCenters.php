<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\User;
use App\Services\ModuleSubscriptionService;

/** انواع پیگیری در «مراکز» و «عدم پیگیری» و دسترسی هر نقش به آن‌ها. */
class FollowupCenters
{
    public const GENERAL_MARKER = '__system_general_followups__';

    public const TYPES = [
        'campaign' => 'کمپین‌ها',
        'general' => 'پیگیری کلی',
        'waiting' => 'در انتظار وقت',
        'period' => 'دوره پیگیری خدمات',
        'booking' => 'پیگیری نوبت‌ها',
        'landing' => 'پیگیری لندینگ',
    ];

    /** پنج نوعی که در جدول «مراکز» می‌آیند. */
    public const CENTER_TYPES = ['general', 'waiting', 'period', 'booking', 'landing'];

    private const MODULES = ['period' => 'service_followups', 'booking' => 'service_followups', 'landing' => 'service_landing'];

    public const SECTIONS = ['campaigns', 'centers', 'missed'];

    public static function permission(string $type): string
    {
        return $type === 'campaign' ? 'followups.sections.campaigns' : "followups.centers.{$type}";
    }

    /** @return array<int, string> */
    public static function permissionNames(): array
    {
        return [
            ...array_map(fn ($section) => "followups.sections.{$section}", self::SECTIONS),
            ...array_map(fn ($type) => "followups.centers.{$type}", self::CENTER_TYPES),
            'followups.recordings',
        ];
    }

    /**
     * انواعی که این کاربر در یک نما می‌بیند؛ نمای centers بدون کمپین است و missed همهٔ شش منبع را دارد.
     *
     * @return array<int, string>
     */
    public static function visibleTypes(?User $user, string $view): array
    {
        if (! $user?->can("followups.sections.{$view}")) return [];
        $types = match ($view) {
            'campaigns' => ['campaign'],
            'centers' => self::CENTER_TYPES,
            default => array_keys(self::TYPES),
        };

        return array_values(array_filter($types, fn (string $type) => self::canSeeType($user, $type)));
    }

    public static function canSeeType(?User $user, string $type): bool
    {
        if (! $user?->can(self::permission($type))) return false;
        // در «عدم پیگیری» هم ردیف مراکز فقط برای کسی است که به خود مراکز دسترسی دارد.
        if ($type !== 'campaign' && ! $user->can('followups.sections.centers')) return false;
        $module = self::MODULES[$type] ?? null;

        return $module === null || self::moduleOn($module);
    }

    public static function typeOf(?Campaign $campaign, ?string $centerType): string
    {
        if ($centerType) return $centerType;

        return $campaign && $campaign->note === self::GENERAL_MARKER ? 'general' : 'campaign';
    }

    private static function moduleOn(string $module): bool
    {
        // در تست‌ها و دستورهای بدون tenant محدودیتی اعمال نمی‌شود.
        return ! tenant() || app(ModuleSubscriptionService::class)->tenantHasModule(tenant(), $module);
    }
}

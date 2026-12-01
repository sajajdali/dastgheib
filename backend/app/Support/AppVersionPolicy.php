<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * نسخهٔ منتشرشدهٔ فرانت (public/version.json که deploy می‌سازد) و حداقل نسخهٔ لازم از پنل مرکزی.
 *
 * ایمنی: حداقل نسخه هیچ‌وقت بالاتر از نسخهٔ منتشرشده اعمال نمی‌شود و وقتی نسخهٔ منتشرشده معلوم نیست
 * (مثلاً محیط توسعه بدون version.json) هیچ اجباری اعمال نمی‌شود؛ وگرنه همهٔ کاربران قفل می‌شدند.
 */
final class AppVersionPolicy
{
    public const HEADER = 'X-App-Version';

    private static ?array $deployed = null;

    private static bool $deployedLoaded = false;

    public static function isValid(?string $version): bool
    {
        return is_string($version) && preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,6}$/', $version) === 1;
    }

    /** @return array{version: string, buildTime: ?string}|null */
    public static function deployed(): ?array
    {
        if (self::$deployedLoaded) return self::$deployed;
        self::$deployedLoaded = true;
        $path = public_path('version.json');
        $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
        self::$deployed = is_array($data) && self::isValid($data['version'] ?? null)
            ? ['version' => $data['version'], 'buildTime' => is_string($data['buildTime'] ?? null) ? $data['buildTime'] : null]
            : null;

        return self::$deployed;
    }

    public static function flushDeployed(): void
    {
        self::$deployed = null;
        self::$deployedLoaded = false;
    }

    public static function settings(): object
    {
        $row = self::central()->table('central_app_version_settings')->orderBy('id')->first();

        return $row ?: (object) ['id' => null, 'min_version' => null, 'enforce' => false, 'message' => null, 'updated_by' => null, 'updated_at' => null];
    }

    public static function save(array $data): object
    {
        $current = self::settings();
        $payload = [...$data, 'updated_at' => now()];
        if ($current->id) {
            self::central()->table('central_app_version_settings')->where('id', $current->id)->update($payload);
        } else {
            self::central()->table('central_app_version_settings')->insert([...$payload, 'created_at' => now()]);
        }

        return self::settings();
    }

    /** حداقل نسخه‌ای که واقعاً اعمال می‌شود؛ null یعنی اجباری در کار نیست. */
    public static function effectiveMinimum(?object $settings = null): ?string
    {
        $settings ??= self::settings();
        $deployed = self::deployed();
        if (! $settings->enforce || ! self::isValid($settings->min_version) || ! $deployed) return null;

        return version_compare($settings->min_version, $deployed['version'], '>') ? $deployed['version'] : $settings->min_version;
    }

    public static function isOutdated(?string $clientVersion, ?string $minimum): bool
    {
        if ($minimum === null) return false;
        // بیلدهای قبل از این قابلیت هدر نسخه نمی‌فرستند؛ آن‌ها هم قدیمی حساب می‌شوند.
        if (! self::isValid($clientVersion)) return true;

        return version_compare($clientVersion, $minimum, '<');
    }

    public static function publicPayload(): array
    {
        $settings = self::settings();
        $deployed = self::deployed();
        $minimum = self::effectiveMinimum($settings);

        return [
            'latest' => $deployed['version'] ?? null,
            'build_time' => $deployed['buildTime'] ?? null,
            'min_version' => $minimum,
            'enforce' => $minimum !== null,
            'message' => $minimum !== null ? ($settings->message ?: null) : null,
        ];
    }

    private static function central()
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}

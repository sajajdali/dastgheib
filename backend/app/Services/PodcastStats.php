<?php

namespace App\Services;

use App\Models\PodcastEpisode;
use App\Models\PodcastPlay;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/** ثبت و جمع‌بندی شنیدن پادکست؛ همیشه در دیتابیس مرکزی. */
class PodcastStats
{
    /** کسی که این درصد از اپیزود را شنیده «تا آخر» حساب می‌شود (تیتراژ پایانی مهم نیست). */
    public const FINISHED = 90;

    private const NOTHING = '0000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000000';

    /** گزارش‌ها تجمعی‌اند؛ تکرار یا جابه‌جا رسیدنشان عدد را دوبار نمی‌شمارد. */
    public function record(PodcastEpisode $episode, string $session, int $seconds, ?string $heard, ?string $tenantId = null, ?int $userId = null, ?string $userName = null): void
    {
        $owner = ['episode_id' => $episode->id, 'tenant_id' => $tenantId, 'user_id' => $userId];
        $model = new PodcastPlay;
        $model->getConnection()->transaction(function () use ($owner, $session, $seconds, $heard, $userName): void {
            PodcastPlay::query()->insertOrIgnore([
                ...$owner, 'session' => $session, 'user_name' => $userName, 'heard' => self::NOTHING,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $play = PodcastPlay::query()->where($owner)->where('session', $session)->lockForUpdate()->first();
            // شناسهٔ پخشِ شخص دیگر قابل تغییر نیست.
            $play?->update([
                'seconds' => max($play->seconds, $seconds),
                'heard' => $heard ? $this->merge($play->heard, $heard) : $play->heard,
            ]);
        });
    }

    public function overview(?CarbonInterface $since): array
    {
        $names = $this->tenantNames();
        $episodes = [];
        $clinics = [];
        $people = [];
        $seconds = 0;
        $guests = 0;
        $live = PodcastEpisode::query()->orderByDesc('number')->get(['id', 'number', 'title', 'status', 'published_at']);
        foreach ($live as $episode) {
            $episodes[$episode->id] = ['plays' => 0, 'guest_plays' => 0, 'heard' => []];
        }
        foreach ($this->plays($since)->select(['episode_id', 'tenant_id', 'user_id', 'seconds', 'heard'])->toBase()->cursor() as $play) {
            if (! isset($episodes[$play->episode_id])) {
                continue; // اپیزود حذف‌شده
            }
            $episodes[$play->episode_id]['plays']++;
            if ($play->tenant_id === null) {
                $episodes[$play->episode_id]['guest_plays']++;
                $guests++;

                continue;
            }
            $person = $play->tenant_id.'|'.$play->user_id;
            $heard = &$episodes[$play->episode_id]['heard'][$person];
            $heard = $this->merge($heard ?? self::NOTHING, $play->heard);
            unset($heard);
            $people[$person] = true;
            $seconds += $play->seconds;
            $clinics[$play->tenant_id] ??= ['plays' => 0, 'seconds' => 0, 'people' => []];
            $clinics[$play->tenant_id]['plays']++;
            $clinics[$play->tenant_id]['seconds'] += $play->seconds;
            $clinics[$play->tenant_id]['people'][$person] = true;
        }

        return [
            'totals' => ['plays' => array_sum(array_column($episodes, 'plays')), 'listeners' => count($people), 'seconds' => $seconds, 'guest_plays' => $guests],
            // اپیزود پیش‌نویس فقط وقتی می‌آید که قبلاً شنیده شده باشد.
            'episodes' => $live->filter(fn (PodcastEpisode $episode) => $episode->isLive() || $episodes[$episode->id]['plays'])
                ->map(function (PodcastEpisode $episode) use ($episodes): array {
                    $row = $episodes[$episode->id];
                    $percents = array_map($this->percent(...), $row['heard']);

                    return [
                        'id' => $episode->id, 'number' => $episode->number, 'title' => $episode->title,
                        'plays' => $row['plays'], 'guest_plays' => $row['guest_plays'], 'listeners' => count($percents),
                        'average_percent' => $percents ? (int) round(array_sum($percents) / count($percents)) : null,
                        'finished' => count(array_filter($percents, fn (int $percent) => $percent >= self::FINISHED)),
                    ];
                })->sortByDesc('plays')->values()->all(),
            'clinics' => collect($clinics)->map(fn (array $row, string $id) => [
                'id' => $id, 'name' => $names[$id] ?? $id, 'plays' => $row['plays'], 'seconds' => $row['seconds'], 'listeners' => count($row['people']),
            ])->sortByDesc('plays')->values()->all(),
        ];
    }

    /** چه کسانی یک اپیزود را شنیده‌اند؛ تازه‌ترین اول. */
    public function listeners(PodcastEpisode $episode, ?CarbonInterface $since): array
    {
        $names = $this->tenantNames();
        $rows = [];
        foreach ($this->plays($since)->where('episode_id', $episode->id)->whereNotNull('tenant_id')->orderBy('updated_at')->cursor() as $play) {
            $key = $play->tenant_id.'|'.$play->user_id;
            $before = $rows[$key] ?? ['plays' => 0, 'seconds' => 0, 'heard' => self::NOTHING];
            $rows[$key] = [
                'key' => $key,
                'name' => $play->user_name ?: 'بدون نام',
                'clinic' => $names[$play->tenant_id] ?? $play->tenant_id,
                'plays' => $before['plays'] + 1,
                'seconds' => $before['seconds'] + $play->seconds,
                'heard' => $this->merge($before['heard'], $play->heard),
                'last_at' => $play->updated_at->toIso8601String(),
            ];
        }

        return array_map(function (array $row): array {
            $row['percent'] = $this->percent($row['heard']);
            $row['finished'] = $row['percent'] >= self::FINISHED;
            unset($row['heard']);

            return $row;
        }, array_reverse(array_values($rows)));
    }

    private function plays(?CarbonInterface $since): Builder
    {
        return PodcastPlay::query()->when($since, fn (Builder $query) => $query->where('created_at', '>=', $since));
    }

    private function percent(string $heard): int
    {
        return substr_count($heard, '1');
    }

    /** «۰» و «۱» در یک بیت فرق دارند؛ OR رشته‌ای همان اجتماع بخش‌های شنیده‌شده است. */
    private function merge(string $first, string $second): string
    {
        return $first | $second;
    }

    private function tenantNames(): array
    {
        return Tenant::query()->get()->mapWithKeys(fn (Tenant $tenant) => [(string) $tenant->getTenantKey() => $tenant->name ?: (string) $tenant->getTenantKey()])->all();
    }
}

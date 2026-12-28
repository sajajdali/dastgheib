<?php

namespace App\Services;

use App\Models\PodcastBanner;
use App\Models\PodcastEpisode;
use App\Models\PodcastTag;
use App\Reporting\DynamicReports\JalaliMonthWindow;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** خواندن محتوای پادکست؛ مشترک بین برنامهٔ مراکز، بخش مدیریت و صفحه‌های عمومی. */
final class PodcastLibrary
{
    public const DISK = 'podcast';

    private const CONTENT_TYPES = [
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'jpg' => 'image/jpeg',
    ];

    public function __construct(private readonly JalaliMonthWindow $jalali, private readonly PodcastSettings $settings)
    {
    }

    public function search(?string $query, ?int $tagId = null, bool $liveOnly = true): Builder
    {
        $builder = PodcastEpisode::query()->with('tags')
            ->when($liveOnly, fn (Builder $q) => $q->live())
            ->when($tagId, fn (Builder $q) => $q->whereHas('tags', fn (Builder $tag) => $tag->whereKey($tagId)));

        foreach (array_slice(preg_split('/\s+/u', self::normalizeText((string) $query), -1, PREG_SPLIT_NO_EMPTY), 0, 8) as $word) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
            $builder->where(function (Builder $any) use ($word, $like): void {
                foreach (['title', 'summary', 'description'] as $column) {
                    $any->orWhereRaw("{$column} like ? escape '!'", [$like]);
                }
                $any->orWhereHas('tags', fn (Builder $tag) => $tag->whereRaw("name like ? escape '!'", [$like]));
                if (ctype_digit($word) && strlen($word) < 10) {
                    $any->orWhere('number', (int) $word);
                }
            });
        }

        return $builder->orderByDesc('number')->orderByDesc('id');
    }

    public function page(?string $query, ?int $tagId = null, int $perPage = 20, bool $liveOnly = true): LengthAwarePaginator
    {
        return $this->search($query, $tagId, $liveOnly)->paginate($perPage);
    }

    /** اپیزودهای منتشرشده با تگ مشترک؛ هرچه تگ مشترک بیشتر، بالاتر. @return Collection<int, PodcastEpisode> */
    public function related(PodcastEpisode $episode, int $limit = 12): Collection
    {
        $tagIds = $episode->tags->modelKeys();
        if (! $tagIds) {
            return collect();
        }

        return PodcastEpisode::query()->with('tags')->live()->whereKeyNot($episode->getKey())
            ->whereHas('tags', fn (Builder $tag) => $tag->whereKey($tagIds))
            ->withCount(['tags as shared_tags' => fn (Builder $tag) => $tag->whereKey($tagIds)])
            ->orderByDesc('shared_tags')->orderByDesc('published_at')->orderByDesc('id')
            ->limit($limit)->get();
    }

    /** تگ‌هایی که دست‌کم یک اپیزود منتشرشده دارند. @return Collection<int, PodcastTag> */
    public function liveTags(): Collection
    {
        return PodcastTag::query()->withCount(['episodes' => fn (Builder $episode) => $episode->live()])
            ->whereHas('episodes', fn (Builder $episode) => $episode->live())
            ->orderByDesc('episodes_count')->orderBy('name')->get();
    }

    public function currentBanner(): ?PodcastBanner
    {
        return PodcastBanner::query()->showing()->orderByDesc('starts_at')->orderByDesc('id')->first();
    }

    // ------------------------------------------------------------ data

    public function episodeData(PodcastEpisode $episode, string $mediaBase, bool $full = false): array
    {
        $origin = $episode->isLive() ? $this->settings->publicOrigin() : null;

        return [
            'id' => $episode->id,
            'number' => $episode->number,
            'title' => $episode->title,
            'summary' => $episode->summary,
            'duration_seconds' => $episode->duration_seconds,
            'published_at' => $episode->published_at?->toIso8601String(),
            'published_jalali' => $this->jalaliDate($episode),
            'state' => $episode->publicationState(),
            'tags' => $episode->tags->map(fn (PodcastTag $tag) => ['id' => $tag->id, 'name' => $tag->name])->values()->all(),
            'cover_url' => $episode->cover_path ? "{$mediaBase}/episodes/{$episode->id}/cover?v=".$this->version($episode->cover_path) : null,
            ...($full ? [
                'description_html' => $this->descriptionHtml($episode),
                'source_url' => $episode->source_url,
                'audio_url' => $episode->audio_path ? "{$mediaBase}/episodes/{$episode->id}/audio?v=".$this->version($episode->audio_path) : null,
                'public_url' => $origin ? $origin.self::episodePath($episode) : null,
            ] : []),
        ];
    }

    public function bannerData(PodcastBanner $banner, string $mediaBase): array
    {
        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'image_url' => "{$mediaBase}/banners/{$banner->id}/image?v=".$this->version($banner->image_path),
            'episode_id' => $banner->url ? null : $banner->episode_id,
            'url' => $banner->url,
            'ends_at' => $banner->ends_at->toIso8601String(),
        ];
    }

    public function jalaliDate(PodcastEpisode $episode): ?string
    {
        return $episode->published_at
            ? str_replace('-', '/', $this->jalali->date($episode->published_at->copy()->setTimezone('Asia/Tehran')))
            : null;
    }

    /** متن تیم محتوا با نشانه‌گذاری ساده (تیتر، فهرست، پیوند)؛ HTML خام و پیوند ناامن حذف می‌شود. */
    public function descriptionHtml(PodcastEpisode $episode): string
    {
        return Str::markdown((string) $episode->description, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }

    public function file(?string $path): BinaryFileResponse
    {
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        // BinaryFileResponse خودش Range را پاسخ می‌دهد تا جابه‌جایی در صدا بدون دانلود کامل کار کند.
        $response = new BinaryFileResponse(Storage::disk(self::DISK)->path($path));
        $response->headers->set('Content-Type', self::CONTENT_TYPES[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function version(string $path): string
    {
        return substr(md5($path), 0, 8);
    }

    // ------------------------------------------------------------ public urls

    public static function episodePath(PodcastEpisode $episode): string
    {
        return "/podcast/{$episode->id}/".rawurlencode(self::slug($episode->title));
    }

    public static function tagPath(PodcastTag $tag): string
    {
        return "/podcast/tag/{$tag->id}/".rawurlencode(self::slug($tag->name));
    }

    /** نشانی خوانای فارسی؛ شناسه در مسیر جداست، پس تغییر عنوان پیوند قبلی را نمی‌شکند. */
    public static function slug(string $text): string
    {
        $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower(self::normalizeText($text)));

        return trim(mb_substr((string) $slug, 0, 80), '-') ?: 'episode';
    }

    /** یکسان‌سازی حروف عربی، رقم‌ها و نیم‌فاصله برای جست‌وجو و نشانی. */
    public static function normalizeText(string $text): string
    {
        return trim(strtr($text, [
            'ي' => 'ی', 'ك' => 'ک', "\u{200C}" => ' ',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]));
    }
}

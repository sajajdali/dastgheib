<?php

namespace App\Http\Controllers;

use App\Models\PodcastBanner;
use App\Models\PodcastEpisode;
use App\Models\PodcastTag;
use App\Services\PodcastLibrary;
use App\Services\PodcastSettings;
use App\Services\PodcastStats;
use App\Services\PodcastUploads;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * مدیریت محتوای پادکست. همین کنترلر هم از پنل مرکزی و هم از «مرکز تولید محتوا» (فعلاً دمو) صدا زده می‌شود
 * و همیشه روی دیتابیس مرکزی می‌نویسد؛ تنظیمات انتشار فقط در مسیرهای مرکزی ثبت شده است.
 */
class PodcastManageController extends Controller
{
    private const MEDIA = '/central-api/podcast/media';

    public function __construct(
        private readonly PodcastLibrary $library,
        private readonly PodcastSettings $settings,
        private readonly PodcastUploads $uploads,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $page = $this->library->page($data['q'] ?? null, null, 30, false);

        return response()->json([
            'episodes' => collect($page->items())->map(fn (PodcastEpisode $episode) => $this->episodeData($episode)),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'next_number' => (int) PodcastEpisode::query()->max('number') + 1,
            'tags' => $this->tagList(),
            'banners' => PodcastBanner::query()->with('episode')->orderByDesc('starts_at')->orderByDesc('id')->limit(50)->get()
                ->map(fn (PodcastBanner $banner) => $this->bannerData($banner)),
            // انتخاب مقصد بنر نباید به صفحهٔ باز فهرست محدود باشد.
            'episode_options' => PodcastEpisode::query()->orderByDesc('number')->get(['id', 'number', 'title']),
        ]);
    }

    // ------------------------------------------------------------ stats

    public function stats(Request $request, PodcastStats $stats): JsonResponse
    {
        return response()->json($stats->overview($this->since($request)));
    }

    public function listeners(Request $request, int $episode, PodcastStats $stats): JsonResponse
    {
        return response()->json(['listeners' => $stats->listeners(PodcastEpisode::query()->findOrFail($episode), $this->since($request))]);
    }

    private function since(Request $request): ?CarbonImmutable
    {
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:3650']])['days'] ?? 0);

        // «۷ روز اخیر» یعنی امروز و شش روز پیش از آن.
        return $days ? CarbonImmutable::now()->startOfDay()->subDays($days - 1) : null;
    }

    // ------------------------------------------------------------ episodes

    public function storeEpisode(Request $request): JsonResponse
    {
        return $this->saveEpisode($request, new PodcastEpisode(['created_by' => $request->user('central')?->name ?? $request->user()?->name]), 201);
    }

    public function updateEpisode(Request $request, int $episode): JsonResponse
    {
        return $this->saveEpisode($request, PodcastEpisode::query()->findOrFail($episode), 200);
    }

    private function saveEpisode(Request $request, PodcastEpisode $episode, int $status): JsonResponse
    {
        $connection = $episode->getConnectionName();
        $request->merge(['tag_ids' => array_values(array_filter((array) $request->input('tag_ids', [])))]);
        $data = $request->validate([
            'number' => ['required', 'integer', 'min:1', 'max:999999',
                Rule::unique("{$connection}.central_podcast_episodes", 'number')->ignore($episode->id)->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:60000'],
            'source_url' => ['nullable', 'string', 'max:2000', 'url:http,https'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'status' => ['required', 'in:draft,published'],
            'published_at' => ['nullable', 'required_if:status,published', 'date_format:Y-m-d H:i'],
            'tag_ids' => ['array', 'max:20'],
            'tag_ids.*' => ['integer', Rule::exists("{$connection}.central_podcast_tags", 'id')],
            'audio_token' => ['nullable', 'string', 'max:60'],
            'cover' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], [
            'number.unique' => 'اپیزود دیگری با این شماره ثبت شده است.',
            'number.required' => 'شمارهٔ اپیزود را وارد کنید.',
            'title.required' => 'عنوان اپیزود را وارد کنید.',
            'summary.required' => 'موضوع یا توضیح کوتاه را وارد کنید.',
            'summary.max' => 'توضیح کوتاه حداکثر ۳۰۰ نویسه است.',
            'source_url.url' => 'لینک منبع باید با http:// یا https:// شروع شود و معتبر باشد.',
            'source_url.max' => 'لینک منبع بیش از حد طولانی است.',
            'published_at.required_if' => 'تاریخ انتشار را انتخاب کنید.',
            'published_at.date_format' => 'تاریخ انتشار معتبر نیست.',
            'cover.mimes' => 'کاور باید JPG، PNG یا WebP باشد.',
            'cover.max' => 'حجم کاور حداکثر ۸ مگابایت است.',
        ]);

        if ($data['status'] === 'published') {
            $missing = array_filter([
                'audio_token' => ($data['audio_token'] ?? null) || $episode->audio_path ? null : 'برای انتشار، فایل صوتی را بارگذاری کنید.',
                'cover' => $request->hasFile('cover') || $episode->cover_path ? null : 'برای انتشار، تصویر کاور را انتخاب کنید.',
                'tag_ids' => $data['tag_ids'] ? null : 'برای انتشار، دست‌کم یک تگ انتخاب کنید.',
                'duration_seconds' => ($data['duration_seconds'] ?? 0) > 0 ? null : 'مدت فایل صوتی را وارد کنید.',
            ]);
            if ($missing) {
                throw ValidationException::withMessages($missing);
            }
        }

        $files = [];
        if ($request->hasFile('cover')) {
            $files['cover_path'] = $this->uploads->storeCover($request->file('cover'));
        }
        if ($data['audio_token'] ?? null) {
            $files = [...$files, ...$this->uploads->claimAudio($data['audio_token'])];
        }

        // فایل قبلی عمداً روی دیسک می‌ماند تا جایگزینی اشتباه برگشت‌پذیر باشد.
        $episode->fill([
            'number' => $data['number'],
            'title' => $this->cleanText($data['title']),
            'summary' => $this->cleanText($data['summary']),
            'description' => $this->cleanText($data['description'] ?? ''),
            'source_url' => $data['source_url'] ?? null,
            'duration_seconds' => (int) ($data['duration_seconds'] ?? 0),
            'status' => $data['status'],
            'published_at' => ($data['published_at'] ?? null) ? $this->tehranTime($data['published_at']) : null,
            ...$files,
        ]);
        $episode->getConnection()->transaction(function () use ($episode, $data): void {
            $episode->save();
            $episode->tags()->sync($data['tag_ids']);
        });

        return response()->json(['message' => 'اپیزود ذخیره شد.', 'episode' => $this->episodeData($episode->load('tags'))], $status);
    }

    /** بایگانی نرم؛ ردیف و فایل‌ها پاک نمی‌شوند. */
    public function destroyEpisode(int $episode): JsonResponse
    {
        PodcastEpisode::query()->findOrFail($episode)->delete();

        return response()->json(['message' => 'اپیزود از فهرست حذف شد.']);
    }

    public function uploadAudio(Request $request): JsonResponse
    {
        $data = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'extension' => ['required', Rule::in(PodcastUploads::audioExtensions())],
            'offset' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:1', 'max:'.PodcastUploads::MAX_AUDIO_BYTES],
            'chunk' => ['required', 'file', 'max:8192'],
        ], [
            'extension.in' => 'فایل صوتی باید MP3، M4A، AAC، OGG یا WAV باشد.',
            'total.max' => 'حجم فایل صوتی حداکثر ۴۰۰ مگابایت است.',
        ]);

        return response()->json($this->uploads->appendAudio(strtolower($data['upload_id']), $data['extension'],
            (int) $data['offset'], (int) $data['total'], $request->file('chunk')));
    }

    // ------------------------------------------------------------ tags

    public function storeTag(Request $request): JsonResponse
    {
        return $this->saveTag($request, new PodcastTag, 201);
    }

    public function updateTag(Request $request, int $tag): JsonResponse
    {
        return $this->saveTag($request, PodcastTag::query()->findOrFail($tag), 200);
    }

    private function saveTag(Request $request, PodcastTag $tag, int $status): JsonResponse
    {
        $request->merge(['name' => $this->cleanText((string) $request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique("{$tag->getConnectionName()}.central_podcast_tags", 'name')->ignore($tag->id)],
        ], ['name.required' => 'نام تگ را بنویسید.', 'name.unique' => 'این تگ قبلاً ثبت شده است.']);
        $tag->fill($data)->save();

        return response()->json(['message' => 'تگ ذخیره شد.', 'tag' => ['id' => $tag->id, 'name' => $tag->name], 'tags' => $this->tagList()], $status);
    }

    public function destroyTag(int $tag): JsonResponse
    {
        $row = PodcastTag::query()->withCount('episodes')->findOrFail($tag);
        if ($row->episodes_count) {
            throw ValidationException::withMessages(['tag' => 'این تگ روی اپیزودها استفاده شده است؛ اول از آن‌ها برش دارید.']);
        }
        $row->delete();

        return response()->json(['message' => 'تگ حذف شد.', 'tags' => $this->tagList()]);
    }

    // ------------------------------------------------------------ banners

    public function storeBanner(Request $request): JsonResponse
    {
        return $this->saveBanner($request, new PodcastBanner, 201);
    }

    public function updateBanner(Request $request, int $banner): JsonResponse
    {
        return $this->saveBanner($request, PodcastBanner::query()->findOrFail($banner), 200);
    }

    private function saveBanner(Request $request, PodcastBanner $banner, int $status): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'image' => [$banner->exists ? 'nullable' : 'required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'target' => ['required', 'in:episode,url'],
            'episode_id' => ['nullable', 'required_if:target,episode', 'integer',
                Rule::exists("{$banner->getConnectionName()}.central_podcast_episodes", 'id')->whereNull('deleted_at')],
            'url' => ['nullable', 'required_if:target,url', 'url:http,https', 'max:1000'],
            'enabled' => ['required', 'boolean'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'duration_hours' => ['required', 'integer', 'min:1', 'max:8760'],
        ], [
            'title.required' => 'عنوان بنر را بنویسید.',
            'image.required' => 'تصویر بنر را انتخاب کنید.',
            'image.mimes' => 'تصویر بنر باید JPG، PNG یا WebP باشد.',
            'image.max' => 'حجم تصویر بنر حداکثر ۵ مگابایت است.',
            'episode_id.required_if' => 'اپیزود مقصد را انتخاب کنید.',
            'url.required_if' => 'نشانی مقصد را وارد کنید.',
            'url.url' => 'نشانی مقصد باید با http یا https شروع شود.',
            'starts_at.*' => 'زمان شروع نمایش را انتخاب کنید.',
            'duration_hours.*' => 'مدت نمایش باید بین ۱ ساعت و ۳۶۵ روز باشد.',
        ]);

        $startsAt = $this->tehranTime($data['starts_at']);
        $banner->fill([
            'title' => $this->cleanText($data['title']),
            'episode_id' => $data['target'] === 'episode' ? $data['episode_id'] : null,
            'url' => $data['target'] === 'url' ? $data['url'] : null,
            'enabled' => (bool) $data['enabled'],
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addHours((int) $data['duration_hours']),
            ...($request->hasFile('image') ? ['image_path' => $this->uploads->storeBanner($request->file('image'))] : []),
        ])->save();

        return response()->json(['message' => 'بنر ذخیره شد.', 'banner' => $this->bannerData($banner->load('episode'))], $status);
    }

    public function destroyBanner(int $banner): JsonResponse
    {
        PodcastBanner::query()->findOrFail($banner)->delete();

        return response()->json(['message' => 'بنر حذف شد.']);
    }

    // ------------------------------------------------------------ media & settings

    public function media(int $episode, string $kind): BinaryFileResponse
    {
        return $this->library->file(PodcastEpisode::query()->findOrFail($episode)->{"{$kind}_path"});
    }

    public function bannerImage(int $banner): BinaryFileResponse
    {
        return $this->library->file(PodcastBanner::query()->findOrFail($banner)->image_path);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['settings' => $this->settings->all(), 'tenants' => $this->settings->tenants()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $request->merge(['public_origin' => rtrim(trim((string) $request->input('public_origin')), '/')]);
        $data = $request->validate([
            'audience' => ['required', 'in:selected,all'],
            'tenant_ids' => ['present', 'array'],
            'tenant_ids.*' => ['string', 'max:120'],
            'public_enabled' => ['required', 'boolean'],
            'public_origin' => ['nullable', 'required_if_accepted:public_enabled', 'regex:~^https?://[a-z0-9.-]+(:\d{1,5})?$~i'],
            'series_title' => ['required', 'string', 'max:120'],
            'series_description' => ['required', 'string', 'max:500'],
            'publisher_name' => ['nullable', 'string', 'max:120'],
            'cta_title' => ['nullable', 'string', 'max:120'],
            'cta_text' => ['nullable', 'string', 'max:500'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'cta_url' => ['nullable', 'url:http,https', 'max:500'],
        ], [
            'public_origin.required_if_accepted' => 'برای انتشار عمومی، دامنهٔ مجموعه را وارد کنید.',
            'public_origin.regex' => 'دامنه را کامل و بدون مسیر بنویسید؛ مثل https://example.ir',
            'cta_url.url' => 'پیوند معرفی نرم‌افزار باید با http یا https شروع شود.',
            'series_title.required' => 'نام پادکست را وارد کنید.',
            'series_description.required' => 'معرفی پادکست را وارد کنید.',
        ]);
        $data = array_map(fn ($value) => $value ?? '', $data);
        $data['public_enabled'] = (bool) $data['public_enabled'];
        $data['public_origin'] = strtolower($data['public_origin']);

        return response()->json(['message' => 'تنظیمات پادکست ذخیره شد.', 'settings' => $this->settings->save($data)]);
    }

    // ------------------------------------------------------------ helpers

    private function episodeData(PodcastEpisode $episode): array
    {
        return [
            ...$this->library->episodeData($episode, self::MEDIA, true),
            'description' => $episode->description,
            'status' => $episode->status,
            'published_input' => $episode->published_at?->copy()->setTimezone('Asia/Tehran')->format('Y-m-d H:i'),
            'audio_size' => $episode->audio_size,
        ];
    }

    private function bannerData(PodcastBanner $banner): array
    {
        return [
            ...$this->library->bannerData($banner, self::MEDIA),
            'enabled' => $banner->enabled,
            'state' => $banner->displayState(),
            'target_label' => $banner->url ?: ($banner->episode ? "اپیزود {$banner->episode->number}: {$banner->episode->title}" : 'مقصد حذف شده'),
            'starts_at' => $banner->starts_at->toIso8601String(),
            'starts_input' => $banner->starts_at->copy()->setTimezone('Asia/Tehran')->format('Y-m-d H:i'),
            'duration_hours' => (int) round($banner->starts_at->diffInHours($banner->ends_at)),
        ];
    }

    private function tagList(): array
    {
        return PodcastTag::query()->withCount('episodes')->orderBy('name')->get()
            ->map(fn (PodcastTag $tag) => ['id' => $tag->id, 'name' => $tag->name, 'episodes_count' => $tag->episodes_count])->all();
    }

    private function tehranTime(string $value): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $value, 'Asia/Tehran')->startOfMinute()->setTimezone(config('app.timezone'));
    }

    /** حروف عربی صفحه‌کلیدهای قدیمی یکدست می‌شود تا جست‌وجو همه را پیدا کند. */
    private function cleanText(string $text): string
    {
        return trim(strtr($text, ['ي' => 'ی', 'ك' => 'ک']));
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PodcastBanner;
use App\Models\PodcastEpisode;
use App\Services\PodcastLibrary;
use App\Services\PodcastStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** «پادکست پزشکی» برای کاربران مراکز: فقط اپیزودهای منتشرشده. */
class PodcastController extends Controller
{
    private const MEDIA = '/api/podcast/media';

    public function __construct(private readonly PodcastLibrary $library)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tag' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $page = $this->library->page($data['q'] ?? null, $data['tag'] ?? null);

        return response()->json([
            'episodes' => collect($page->items())->map(fn (PodcastEpisode $episode) => $this->library->episodeData($episode, self::MEDIA)),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'tags' => $this->library->liveTags()->map(fn ($tag) => ['id' => $tag->id, 'name' => $tag->name]),
        ]);
    }

    public function show(int $episode): JsonResponse
    {
        $row = PodcastEpisode::query()->with('tags')->live()->findOrFail($episode);

        return response()->json([
            'episode' => $this->library->episodeData($row, self::MEDIA, true),
            'related' => $this->library->related($row)->map(fn (PodcastEpisode $item) => $this->library->episodeData($item, self::MEDIA)),
        ]);
    }

    /** پخش‌کننده هنگام شنیدن چند بار صدا می‌زند؛ عددها از ابتدای همان پخش و تجمعی‌اند. */
    public function listen(Request $request, int $episode, PodcastStats $stats): Response
    {
        $data = $request->validate([
            'session' => ['required', 'uuid'],
            'seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'heard' => ['required', 'string', 'regex:/^[01]{100}$/'],
        ]);
        $user = $request->user();
        $stats->record(PodcastEpisode::query()->live()->findOrFail($episode), $data['session'], (int) $data['seconds'], $data['heard'],
            (string) tenant()->getTenantKey(), (int) $user->id, mb_substr((string) $user->name, 0, 255));

        return response()->noContent();
    }

    public function banner(): JsonResponse
    {
        $banner = $this->library->currentBanner();

        return response()->json([
            'banner' => $banner ? $this->library->bannerData($banner, self::MEDIA) : null,
            // ساعت دستگاه کاربر ممکن است غلط باشد؛ زمان باقی‌مانده را سرور می‌گوید.
            'seconds_left' => $banner ? max(0, (int) ceil(now()->diffInSeconds($banner->ends_at))) : null,
        ]);
    }

    public function media(int $episode, string $kind): BinaryFileResponse
    {
        return $this->library->file(PodcastEpisode::query()->live()->findOrFail($episode)->{"{$kind}_path"});
    }

    public function bannerImage(int $banner): BinaryFileResponse
    {
        return $this->library->file(PodcastBanner::query()->showing()->findOrFail($banner)->image_path);
    }
}

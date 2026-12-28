<?php

namespace App\Http\Controllers;

use App\Models\PodcastEpisode;
use App\Models\PodcastTag;
use App\Services\PodcastLibrary;
use App\Services\PodcastSettings;
use App\Services\PodcastStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** صفحه‌های عمومی پادکست روی دامنهٔ مجموعه. تا روشن شدن «انتشار عمومی» در پنل مرکزی همه ۴۰۴ هستند. */
class PodcastPublicController extends Controller
{
    public function __construct(private readonly PodcastLibrary $library, private readonly PodcastSettings $settings)
    {
    }

    public function index(Request $request): Response|RedirectResponse
    {
        return $this->listing($request, null);
    }

    public function tag(Request $request, int $tag, ?string $slug = null): Response|RedirectResponse
    {
        $row = PodcastTag::query()->whereHas('episodes', fn ($episode) => $episode->live())->findOrFail($tag);

        return $this->listing($request, $row, $slug);
    }

    private function listing(Request $request, ?PodcastTag $tag, ?string $slug = null): Response|RedirectResponse
    {
        $origin = $this->origin();
        $path = $tag ? PodcastLibrary::tagPath($tag) : '/podcast';
        $query = trim(mb_substr((string) $request->string('q'), 0, 100));
        $pageNumber = max(1, $request->integer('page', 1));
        $parameters = array_filter(['q' => $query, 'page' => $pageNumber > 1 ? $pageNumber : null]);
        if ($redirect = $this->canonicalRedirect($request, $origin, $path, $tag ? PodcastLibrary::slug($tag->name) : null, $slug, $parameters)) {
            return $redirect;
        }

        $page = $this->library->page($query, $tag?->id);
        abort_if($pageNumber > $page->lastPage(), 404);
        $settings = $this->settings->all();
        $canonical = $origin.$path.($pageNumber > 1 ? "?page={$pageNumber}" : '');
        $heading = $tag ? "پادکست‌های {$tag->name}" : $settings['series_title'];
        $suffix = $pageNumber > 1 ? '، صفحهٔ '.$pageNumber : '';
        $description = $tag
            ? "اپیزودهای {$settings['series_title']} دربارهٔ {$tag->name}: ".$page->getCollection()->take(4)->pluck('title')->implode('، ')
            : $settings['series_description'];
        $cover = $page->getCollection()->first(fn (PodcastEpisode $episode) => (bool) $episode->cover_path);

        return $this->page('podcast.index', [
            'settings' => $settings,
            'origin' => $origin,
            'title' => $heading.$suffix.($tag ? ' | '.$settings['series_title'] : ''),
            'heading' => $heading,
            'description' => Str::limit($description, 200),
            'canonical' => $canonical,
            // نتیجهٔ جست‌وجوی داخلی صفحهٔ مستقلی برای موتور جست‌وجو نیست.
            'robots' => $query !== '' ? 'noindex, follow' : 'index, follow, max-image-preview:large',
            'ogType' => 'website',
            'image' => $cover ? $this->coverUrl($origin, $cover) : null,
            'schema' => $this->listingSchema($settings, $origin, $canonical, $heading, $description, $tag, $page->getCollection()),
            'episodes' => $page->getCollection(),
            'tags' => $this->library->liveTags(),
            'activeTag' => $tag,
            'query' => $query,
            'page' => $page,
            'pageUrl' => fn (int $number) => $origin.$path.(($queryString = http_build_query(array_filter(['q' => $query, 'page' => $number > 1 ? $number : null]))) ? "?{$queryString}" : ''),
        ]);
    }

    public function show(Request $request, int $episode, ?string $slug = null): Response|RedirectResponse
    {
        $origin = $this->origin();
        $row = PodcastEpisode::query()->with('tags')->live()->findOrFail($episode);
        $path = PodcastLibrary::episodePath($row);
        if ($redirect = $this->canonicalRedirect($request, $origin, $path, PodcastLibrary::slug($row->title), $slug)) {
            return $redirect;
        }
        $settings = $this->settings->all();
        $audioUrl = $this->audioUrl($origin, $row);

        return $this->page('podcast.show', [
            'settings' => $settings,
            'origin' => $origin,
            'title' => "{$row->title} | {$settings['series_title']}، اپیزود {$row->number}",
            'description' => $row->summary,
            'canonical' => $origin.$path,
            'robots' => 'index, follow, max-image-preview:large',
            'ogType' => 'article',
            'image' => $row->cover_path ? $this->coverUrl($origin, $row) : null,
            'audioUrl' => $audioUrl,
            'schema' => $this->episodeSchema($settings, $origin, $row, $audioUrl),
            'episode' => $row,
            'descriptionHtml' => $this->library->descriptionHtml($row),
            'related' => $this->library->related($row),
        ]);
    }

    public function sitemap(Request $request): Response|RedirectResponse
    {
        $origin = $this->origin();
        if ($redirect = $this->canonicalRedirect($request, $origin, '/podcast-sitemap.xml')) {
            return $redirect;
        }
        $episodes = PodcastEpisode::query()->live()->orderByDesc('published_at')->limit(45000)->get();
        // تاریخ آخرین تغییر واقعی؛ اپیزود زمان‌بندی‌شده از لحظهٔ انتشار تازه است.
        $modified = fn (PodcastEpisode $episode) => $episode->updated_at->max($episode->published_at);
        $urls = [['loc' => $origin.'/podcast', 'lastmod' => $episodes->map($modified)->max()]];
        foreach ($this->library->liveTags() as $tag) {
            $urls[] = ['loc' => $origin.PodcastLibrary::tagPath($tag), 'lastmod' => null];
        }
        foreach ($episodes as $episode) {
            $urls[] = ['loc' => $origin.PodcastLibrary::episodePath($episode), 'lastmod' => $modified($episode)];
        }

        return response()->view('podcast.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=utf-8')->header('Cache-Control', 'public, max-age=900');
    }

    public function cover(int $episode): BinaryFileResponse
    {
        return $this->media($episode, 'cover_path');
    }

    public function audio(int $episode, string $extension): BinaryFileResponse
    {
        return $this->media($episode, 'audio_path');
    }

    /** شنوندهٔ صفحهٔ عمومی ورود ندارد؛ فقط یک پخش بی‌نام شمرده می‌شود. */
    public function listen(Request $request, int $episode, PodcastStats $stats): Response
    {
        $this->origin();
        $data = $request->validate(['session' => ['required', 'uuid']]);
        $stats->record(PodcastEpisode::query()->live()->findOrFail($episode), $data['session'], 0, null);

        return response()->noContent();
    }

    // ------------------------------------------------------------ helpers

    private function media(int $episode, string $column): BinaryFileResponse
    {
        $this->origin();
        $response = $this->library->file(PodcastEpisode::query()->live()->findOrFail($episode)->{$column});
        $response->setPublic()->setMaxAge(86400);

        return $response;
    }

    private function origin(): string
    {
        return $this->settings->publicOrigin() ?? abort(404);
    }

    /** هر اپیزود فقط یک نشانی دارد؛ دامنهٔ دیگر یا عنوان قدیمی با ۳۰۱ به همان می‌رسد. */
    private function canonicalRedirect(Request $request, string $origin, string $path, ?string $expectedSlug = null, ?string $slug = null, array $parameters = []): ?RedirectResponse
    {
        $host = preg_replace('~^https?://~', '', $origin);
        if (strtolower($request->getHttpHost()) === $host && ($expectedSlug === null || $slug === $expectedSlug)) {
            return null;
        }

        return redirect()->away($origin.$path.($parameters ? '?'.http_build_query($parameters) : ''), 301);
    }

    private function page(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'public, max-age=300');
    }

    private function coverUrl(string $origin, PodcastEpisode $episode): string
    {
        return "{$origin}/podcast/media/{$episode->id}/cover?v=".substr(md5($episode->cover_path), 0, 8);
    }

    private function audioUrl(string $origin, PodcastEpisode $episode): string
    {
        return "{$origin}/podcast/media/{$episode->id}/audio.".pathinfo((string) $episode->audio_path, PATHINFO_EXTENSION).'?v='.substr(md5((string) $episode->audio_path), 0, 8);
    }

    private function seriesSchema(array $settings, string $origin): array
    {
        return array_filter([
            '@type' => 'PodcastSeries',
            '@id' => $origin.'/podcast#series',
            'name' => $settings['series_title'],
            'description' => $settings['series_description'],
            'url' => $origin.'/podcast',
            'inLanguage' => 'fa-IR',
            'publisher' => $settings['publisher_name'] !== '' ? ['@type' => 'Organization', 'name' => $settings['publisher_name'], 'url' => $origin.'/'] : null,
        ]);
    }

    private function listingSchema(array $settings, string $origin, string $canonical, string $heading, string $description, ?PodcastTag $tag, $episodes): array
    {
        $graph = [$this->seriesSchema($settings, $origin), [
            '@type' => 'CollectionPage',
            '@id' => $canonical,
            'url' => $canonical,
            'name' => $heading,
            'description' => $description,
            'inLanguage' => 'fa-IR',
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => $episodes->values()->map(fn (PodcastEpisode $episode, int $index) => [
                    '@type' => 'ListItem', 'position' => $index + 1, 'name' => $episode->title, 'url' => $origin.PodcastLibrary::episodePath($episode),
                ])->all(),
            ],
        ]];
        if ($tag) {
            $graph[] = $this->breadcrumb([[$settings['series_title'], $origin.'/podcast'], [$tag->name, $origin.PodcastLibrary::tagPath($tag)]]);
        }

        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    private function episodeSchema(array $settings, string $origin, PodcastEpisode $episode, string $audioUrl): array
    {
        $url = $origin.PodcastLibrary::episodePath($episode);
        $duration = 'PT'.$episode->duration_seconds.'S';
        $image = $episode->cover_path ? $this->coverUrl($origin, $episode) : null;

        return ['@context' => 'https://schema.org', '@graph' => [
            array_filter([
                '@type' => 'PodcastEpisode',
                '@id' => $url,
                'url' => $url,
                'mainEntityOfPage' => $url,
                'name' => $episode->title,
                'episodeNumber' => $episode->number,
                'description' => $episode->summary,
                'image' => $image,
                'datePublished' => $episode->published_at->toIso8601String(),
                'dateModified' => $episode->updated_at->max($episode->published_at)->toIso8601String(),
                'duration' => $duration,
                'inLanguage' => 'fa-IR',
                'keywords' => $episode->tags->pluck('name')->implode('، '),
                'partOfSeries' => $this->seriesSchema($settings, $origin),
                'associatedMedia' => [
                    '@type' => 'AudioObject',
                    'name' => $episode->title,
                    'contentUrl' => $audioUrl,
                    'encodingFormat' => 'audio/'.(['mp3' => 'mpeg', 'm4a' => 'mp4'][pathinfo((string) $episode->audio_path, PATHINFO_EXTENSION)] ?? pathinfo((string) $episode->audio_path, PATHINFO_EXTENSION)),
                    'duration' => $duration,
                    'uploadDate' => $episode->published_at->toIso8601String(),
                ],
            ]),
            $this->breadcrumb([[$settings['series_title'], $origin.'/podcast'], [$episode->title, $url]]),
        ]];
    }

    private function breadcrumb(array $items): array
    {
        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn (array $item, int $index) => [
            '@type' => 'ListItem', 'position' => $index + 1, 'name' => $item[0], 'item' => $item[1],
        ], $items, array_keys($items))];
    }
}

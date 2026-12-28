<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCentralAdmin;
use App\Http\Middleware\EnsureTenantModuleEnabled;
use App\Models\PodcastBanner;
use App\Models\PodcastEpisode;
use App\Models\PodcastTag;
use App\Models\Tenant;
use App\Services\ModuleSubscriptionService;
use App\Services\PodcastLibrary;
use App\Services\PodcastSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PodcastTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'http://localhost/central-api/podcast';

    private const SITE = 'https://brand.test';

    private PodcastLibrary $library;

    private PodcastSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(PodcastLibrary::DISK);
        $this->withoutMiddleware(EnsureCentralAdmin::class);
        foreach (['demo', 'clinic-a'] as $id) {
            DB::table('tenants')->insert(['id' => $id, 'data' => json_encode(['name' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        }
        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00', 'Asia/Tehran'));
        $this->library = app(PodcastLibrary::class);
        $this->settings = app(PodcastSettings::class);
        $this->settings->save(['audience' => 'selected', 'tenant_ids' => ['demo']]);
    }

    protected function tearDown(): void
    {
        tenancy()->tenant = null;
        tenancy()->initialized = false;
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------ access

    public function test_module_is_only_open_for_demo_until_it_is_opened_for_everyone(): void
    {
        $modules = app(ModuleSubscriptionService::class);
        $this->assertContains('medical_podcast', $modules->enabledModuleIds('demo'));
        $this->assertNotContains('medical_podcast', $modules->enabledModuleIds('clinic-a'));
        $this->assertSame(200, $this->moduleGate('demo'));
        $this->assertSame(403, $this->moduleGate('clinic-a'));

        $this->settings->save(['audience' => 'all']);
        $this->assertSame(200, $this->moduleGate('clinic-a'));
        $this->assertContains('medical_podcast', $modules->enabledModuleIds('clinic-a'));
    }

    public function test_module_key_saved_on_a_clinic_does_not_open_the_module(): void
    {
        $tenant = Tenant::find('clinic-a');
        $tenant->module_ids = ['medical_podcast'];
        $tenant->saveQuietly();

        $this->assertSame(403, $this->moduleGate('clinic-a'));
        $this->assertNotContains('medical_podcast', app(ModuleSubscriptionService::class)->enabledModuleIds('clinic-a'));
    }

    public function test_clinics_have_no_route_to_change_shared_content(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => preg_match('~(^|/)podcast(/|$)~', $route->uri()));
        // «شنیده شد» تنها چیزی است که مرکز یا بازدیدکننده می‌فرستد و محتوا را عوض نمی‌کند.
        $writes = $routes->reject(fn ($route) => in_array('GET', $route->methods(), true) || str_ends_with($route->uri(), '/listen'));
        $this->assertNotEmpty($writes);
        $this->assertSame([], $writes->reject(fn ($route) => str_starts_with($route->uri(), 'central-api/podcast'))->map->uri()->values()->all());
        $this->assertSame([], $routes->filter(fn ($route) => str_contains($route->uri(), 'manage'))->map->uri()->values()->all());
    }

    public function test_login_payload_survives_missing_podcast_table(): void
    {
        DB::statement('drop table central_podcast_settings');
        $this->assertFalse($this->settings->enabledFor('demo'));
    }

    // ------------------------------------------------------------ publication, tags, related

    public function test_only_episodes_whose_time_has_come_are_listed(): void
    {
        $this->episode(1);
        $this->episode(2, ['status' => 'draft']);
        $scheduled = $this->episode(3, ['published_at' => '2026-12-29 09:00:00']);

        $this->assertSame([1], $this->numbers());
        $this->assertSame('scheduled', $scheduled->publicationState());

        Carbon::setTestNow(Carbon::parse('2026-12-29 09:00:00', 'Asia/Tehran'));
        $this->assertSame([3, 1], $this->numbers());
    }

    public function test_search_and_tag_filter(): void
    {
        $skin = PodcastTag::firstWhere('name', 'پوست و زیبایی');
        $heart = PodcastTag::firstWhere('name', 'قلب و عروق');
        $this->episode(10, ['title' => 'بوتاکس ایمن'], [$skin]);
        $this->episode(11, ['title' => 'فشار خون', 'summary' => "پیش‌گیری 100% ممکن نیست"], [$heart]);
        $this->episode(12, ['title' => 'مراقبت پس از لیزر'], [$skin, $heart]);

        $this->assertSame([12, 10], $this->numbers(null, $skin->id));
        $this->assertSame([10], $this->numbers('بوتاكس'));
        $this->assertSame([12, 11], $this->numbers('قلب'));
        $this->assertSame([11], $this->numbers('پیش گیری'));
        $this->assertSame([11], $this->numbers('۱۱'));
        $this->assertSame([11], $this->numbers('%'));
        $this->assertSame([], $this->numbers('لیزر دندان'));
    }

    public function test_related_episodes_share_tags_and_are_published(): void
    {
        [$skin, $heart, $food] = array_map(fn ($name) => PodcastTag::firstWhere('name', $name), ['پوست و زیبایی', 'قلب و عروق', 'تغذیه']);
        $episode = $this->episode(1, [], [$skin, $food]);
        $this->episode(2, ['published_at' => '2026-12-27 10:00:00'], [$skin]);
        $this->episode(3, ['published_at' => '2026-12-01 10:00:00'], [$skin, $food]);
        $this->episode(4, [], [$heart]);
        $this->episode(5, ['status' => 'draft'], [$skin]);
        $this->episode(6, ['published_at' => '2027-01-01 10:00:00'], [$skin]);

        $this->assertSame([3, 2], $this->library->related($episode)->pluck('number')->all());
        $this->assertCount(0, $this->library->related($this->episode(7)));
        $this->assertSame(['پوست و زیبایی', 'تغذیه', 'قلب و عروق'], $this->library->liveTags()->pluck('name')->all());
    }

    // ------------------------------------------------------------ management

    public function test_publishing_needs_audio_cover_tag_and_duration(): void
    {
        $form = ['number' => 7, 'title' => 'آکنه', 'summary' => 'درمان', 'status' => 'published', 'published_at' => '2026-12-28 10:00'];
        $this->postJson(self::API.'/episodes', $form)->assertStatus(422)
            ->assertJsonValidationErrors(['audio_token', 'cover', 'tag_ids', 'duration_seconds']);
        // پیش‌نویس بدون فایل هم ذخیره می‌شود.
        $id = $this->postJson(self::API.'/episodes', [...$form, 'status' => 'draft'])->assertCreated()->json('episode.id');

        $tag = PodcastTag::firstWhere('name', 'پوست و زیبایی');
        $this->post(self::API."/episodes/{$id}", [
            ...$form, 'tag_ids' => [$tag->id], 'duration_seconds' => 125,
            'audio_token' => $this->uploadAudio(), 'cover' => UploadedFile::fake()->image('cover.png', 900, 600),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('episode.state', 'published')
            ->assertJsonPath('episode.published_jalali', '1405/10/07')->assertJsonPath('episode.tags.0.name', 'پوست و زیبایی');

        $episode = PodcastEpisode::find($id);
        $disk = Storage::disk(PodcastLibrary::DISK);
        $disk->assertExists([$episode->audio_path, $episode->cover_path]);
        [$width, $height] = getimagesize($disk->path($episode->cover_path));
        $this->assertSame([600, 600], [$width, $height]);
        $this->assertSame([], $disk->files('uploads'));

        $this->postJson(self::API.'/episodes', [...$form, 'status' => 'draft'])->assertJsonValidationErrors('number');
    }

    public function test_deleting_an_episode_keeps_its_row_and_files(): void
    {
        Storage::disk(PodcastLibrary::DISK)->put('audio/a.mp3', 'x');
        $episode = $this->episode(1);
        $this->deleteJson(self::API."/episodes/{$episode->id}")->assertOk();
        $this->assertSame([], $this->numbers());
        $this->assertSoftDeleted($episode);
        Storage::disk(PodcastLibrary::DISK)->assertExists('audio/a.mp3');
    }

    public function test_upload_rejects_non_audio_and_missing_chunks(): void
    {
        $send = fn (string $id, int $offset, int $total, string $body) => $this->post(self::API.'/audio-uploads', [
            'upload_id' => $id, 'extension' => 'mp3', 'offset' => $offset, 'total' => $total,
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $body),
        ], ['Accept' => 'application/json']);

        $send((string) Str::uuid(), 0, 20, '<?php echo 1; ?>    ')->assertStatus(422)->assertJsonValidationErrors('audio');
        $send((string) Str::uuid(), 5, 20, 'abc')->assertStatus(422)->assertJsonValidationErrors('chunk');
        $this->postJson(self::API.'/episodes', ['number' => 1, 'title' => 'الف', 'summary' => 'ب', 'status' => 'draft', 'audio_token' => '../../../.env'])
            ->assertStatus(422)->assertJsonValidationErrors('audio_token');
    }

    public function test_tag_in_use_cannot_be_deleted(): void
    {
        $id = $this->postJson(self::API.'/tags', ['name' => 'ارتوپدی'])->assertCreated()->json('tag.id');
        $this->postJson(self::API.'/tags', ['name' => 'ارتوپدی'])->assertStatus(422);
        $episode = $this->episode(1, [], [PodcastTag::find($id)]);
        $this->deleteJson(self::API."/tags/{$id}")->assertStatus(422);
        $episode->tags()->detach();
        $this->deleteJson(self::API."/tags/{$id}")->assertOk();
    }

    // ------------------------------------------------------------ banner

    public function test_banner_disappears_exactly_when_its_time_ends(): void
    {
        $episode = $this->episode(1);
        $this->post(self::API.'/banners', [
            'title' => 'اپیزود تازه', 'target' => 'episode', 'episode_id' => $episode->id, 'enabled' => '1',
            'starts_at' => '2026-12-28 13:00', 'duration_hours' => 48, 'image' => UploadedFile::fake()->image('b.jpg', 1200, 200),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('banner.state', 'scheduled');
        $this->assertNull($this->library->currentBanner());

        Carbon::setTestNow(Carbon::parse('2026-12-28 13:00:00', 'Asia/Tehran'));
        $this->assertSame($episode->id, $this->library->bannerData($this->library->currentBanner(), '/m')['episode_id']);
        Carbon::setTestNow(Carbon::parse('2026-12-30 12:59:59', 'Asia/Tehran'));
        $this->assertNotNull($this->library->currentBanner());
        Carbon::setTestNow(Carbon::parse('2026-12-30 13:00:00', 'Asia/Tehran'));
        $this->assertNull($this->library->currentBanner());
        $this->assertSame('ended', PodcastBanner::first()->displayState());
    }

    public function test_banner_needs_a_wide_image_a_safe_link_and_a_live_episode(): void
    {
        $form = ['title' => 'تبلیغ', 'target' => 'url', 'url' => 'https://example.com/a', 'enabled' => '1', 'starts_at' => '2026-12-28 11:00', 'duration_hours' => 24];
        $post = fn (array $data) => $this->post(self::API.'/banners', $data, ['Accept' => 'application/json']);
        $post([...$form, 'image' => UploadedFile::fake()->image('b.jpg', 400, 400)])->assertJsonValidationErrors('image');
        $image = UploadedFile::fake()->image('b.jpg', 1200, 200);
        $post([...$form, 'image' => $image, 'url' => 'javascript:alert(1)'])->assertJsonValidationErrors('url');

        $draft = $this->episode(1, ['status' => 'draft']);
        $post([...$form, 'image' => $image, 'target' => 'episode', 'episode_id' => $draft->id])->assertJsonPath('banner.state', 'waiting');
        $this->assertNull($this->library->currentBanner());
        $post([...$form, 'image' => $image])->assertCreated();
        $this->assertSame('https://example.com/a', $this->library->currentBanner()->url);
    }

    // ------------------------------------------------------------ public pages

    public function test_public_pages_stay_closed_until_they_are_enabled(): void
    {
        $episode = $this->episode(1);
        foreach (['/podcast', '/podcast-sitemap.xml', "/podcast/{$episode->id}", "/podcast/media/{$episode->id}/cover"] as $path) {
            $this->get(self::SITE.$path)->assertNotFound();
        }
        $this->putJson(self::API.'/settings', [...$this->settings->all(), 'public_enabled' => true])->assertJsonValidationErrors('public_origin');
    }

    public function test_public_episode_page_is_complete_without_javascript(): void
    {
        $this->publish();
        $skin = PodcastTag::firstWhere('name', 'پوست و زیبایی');
        $episode = $this->episode(12, ['title' => 'بوتاکس </script> ایمن', 'description' => "## نکته‌ها\n\nمتن <script>alert(1)</script> [بد](javascript:x)", 'duration_seconds' => 3725], [$skin]);
        $this->episode(13, ['title' => 'فیلر لب'], [$skin]);
        $url = self::SITE.PodcastLibrary::episodePath($episode);

        $response = $this->get($url)->assertOk()->assertHeaderMissing('Set-Cookie');
        $html = $response->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
        $this->assertStringContainsString('<h2>نکته‌ها</h2>', $html);
        $this->assertStringContainsString('فیلر لب', $html);
        $this->assertStringContainsString('1:02:05', $html);
        $this->assertStringContainsString('property="og:image" content="'.self::SITE.'/podcast/media/', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('javascript:', $html);

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match);
        $schema = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'][0];
        $this->assertSame('PodcastEpisode', $schema['@type']);
        $this->assertSame('PT3725S', $schema['duration']);
        $this->assertSame($url, $schema['url']);
    }

    /** پایگاه مرکزی جدول cache ندارد؛ محدودکننده یا کش پیش‌فرض این صفحه‌ها را با خطای ۵۰۰ می‌بندد. */
    public function test_public_pages_do_not_need_a_cache_table(): void
    {
        $this->publish();
        config(['cache.default' => 'database', 'cache.stores.database.table' => 'missing_cache_table']);
        $this->app->forgetInstance('cache');
        $this->app->forgetInstance('cache.store');
        $this->app->forgetInstance(\Illuminate\Cache\RateLimiter::class);
        $this->get(self::SITE.'/podcast')->assertOk();
        $this->get(self::SITE.'/podcast-sitemap.xml')->assertOk();
    }

    public function test_public_urls_have_one_canonical_address(): void
    {
        $this->publish();
        $episode = $this->episode(1, ['title' => 'عنوان تازه']);
        $url = self::SITE.PodcastLibrary::episodePath($episode);
        $this->get(self::SITE."/podcast/{$episode->id}")->assertRedirect($url)->assertStatus(301);
        $this->get(self::SITE."/podcast/{$episode->id}/old-title")->assertRedirect($url);
        $this->get('http://demo.localhost/podcast?q=a')->assertRedirect(self::SITE.'/podcast?q=a');
        $this->get(self::SITE.'/podcast?q=x')->assertOk()->assertSee('noindex, follow', false);
        $this->get(self::SITE.'/podcast?page=9')->assertNotFound();
    }

    public function test_sitemap_lists_only_published_episodes(): void
    {
        $this->publish();
        $live = $this->episode(1, [], [PodcastTag::firstWhere('name', 'تغذیه')]);
        $draft = $this->episode(2, ['status' => 'draft']);
        $xml = simplexml_load_string($this->get(self::SITE.'/podcast-sitemap.xml')->assertOk()->getContent());
        $locations = array_map(fn ($url) => (string) $url->loc, iterator_to_array($xml->url, false));
        $this->assertCount(3, $locations);
        $this->assertContains(self::SITE.PodcastLibrary::episodePath($live), $locations);
        $this->get(self::SITE."/podcast/{$draft->id}")->assertNotFound();
    }

    public function test_audio_supports_seeking(): void
    {
        $this->publish();
        Storage::disk(PodcastLibrary::DISK)->put('audio/a.mp3', '0123456789');
        $episode = $this->episode(1);
        $response = $this->get(self::SITE."/podcast/media/{$episode->id}/audio.mp3", ['Range' => 'bytes=4-6']);
        $response->assertStatus(206)->assertHeader('Content-Range', 'bytes 4-6/10')->assertHeader('Content-Type', 'audio/mpeg');
    }

    public function test_episode_source_link_is_optional_validated_and_shown_on_the_episode_page(): void
    {
        $this->settings->save(['public_origin' => self::SITE, 'public_enabled' => true]);
        $form = ['number' => 40, 'title' => 'منبع‌دار', 'summary' => 'کوتاه', 'status' => 'draft'];
        $post = fn (string $url) => $this->post(self::API.'/episodes', [...$form, 'source_url' => $url], ['Accept' => 'application/json']);
        $post('javascript:alert(1)')->assertJsonValidationErrors('source_url');
        $post('https://example.com/a?b=1&c=2')->assertCreated()->assertJsonPath('episode.source_url', 'https://example.com/a?b=1&c=2');
        $this->post(self::API.'/episodes', [...$form, 'number' => 41, 'source_url' => ''], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('episode.source_url', null);

        $view = fn (array $data, int $number) => $this->get(self::SITE.PodcastLibrary::episodePath($this->episode($number, $data)))->assertOk()->getContent();
        $this->assertStringContainsString('<a href="https://example.com/x" target="_blank" rel="noopener">مشاهدهٔ منبع</a>', $view(['source_url' => 'https://example.com/x'], 42));
        $this->assertStringNotContainsString('مشاهدهٔ منبع', $view([], 43));
    }

    // ------------------------------------------------------------ listening stats

    public function test_listening_is_counted_once_per_play_and_merged_per_person(): void
    {
        $episode = $this->episode(1);
        $silent = $this->episode(2);
        $first = (string) Str::uuid();
        $second = (string) Str::uuid();
        $this->listen($episode, $first, 10, 0, 30);
        $this->listen($episode, $first, 40, 0, 60);
        $this->listen($episode, $first, 20, 0, 30); // گزارش قدیمی که دیر رسیده
        $this->listen($episode, $second, 30, 50, 95);
        $this->listen($episode, (string) Str::uuid(), 5, 0, 10, 'clinic-a', 1, 'نفر دوم');

        $stats = $this->getJson(self::API.'/stats?days=7')->assertOk()->json();
        $this->assertSame(['plays' => 3, 'listeners' => 2, 'seconds' => 75, 'guest_plays' => 0], $stats['totals']);
        $this->assertSame([$episode->id, $silent->id], array_column($stats['episodes'], 'id'));
        $this->assertSame([3, 2, 53, 1], [$stats['episodes'][0]['plays'], $stats['episodes'][0]['listeners'], $stats['episodes'][0]['average_percent'], $stats['episodes'][0]['finished']]);
        $this->assertNull($stats['episodes'][1]['average_percent']);
        $this->assertSame([['demo', 2, 1], ['clinic-a', 1, 1]], array_map(fn ($row) => [$row['name'], $row['plays'], $row['listeners']], $stats['clinics']));

        $listeners = collect($this->getJson(self::API."/stats/{$episode->id}")->assertOk()->json('listeners'))->keyBy('name');
        $this->assertSame(['demo', 2, 70, 95, true], [$listeners['نفر اول']['clinic'], $listeners['نفر اول']['plays'], $listeners['نفر اول']['seconds'], $listeners['نفر اول']['percent'], $listeners['نفر اول']['finished']]);
        $this->assertFalse($listeners['نفر دوم']['finished']);

        Carbon::setTestNow(now()->addDays(8));
        $this->assertSame(0, $this->getJson(self::API.'/stats?days=7')->json('totals.plays'));
        $this->assertSame(3, $this->getJson(self::API.'/stats')->json('totals.plays'));
    }

    public function test_another_person_cannot_change_a_play(): void
    {
        $episode = $this->episode(1);
        $session = (string) Str::uuid();
        $this->listen($episode, $session, 10, 0, 10);
        $this->listen($episode, $session, 60, 0, 100, 'clinic-a', 9, 'دیگری');

        $this->assertSame([['نفر اول', 10]], DB::table('central_podcast_plays')->get()->map(fn ($row) => [$row->user_name, (int) $row->seconds])->all());
    }

    public function test_public_page_only_counts_anonymous_plays(): void
    {
        $episode = $this->episode(1);
        $session = (string) Str::uuid();
        $this->postJson(self::SITE."/podcast/{$episode->id}/listen", ['session' => $session])->assertNotFound();
        $this->publish();
        $this->postJson(self::SITE."/podcast/{$episode->id}/listen", ['session' => $session])->assertNoContent();
        $this->postJson(self::SITE."/podcast/{$episode->id}/listen", ['session' => $session])->assertNoContent();

        $stats = $this->getJson(self::API.'/stats')->json();
        $this->assertSame(['plays' => 1, 'listeners' => 0, 'seconds' => 0, 'guest_plays' => 1], $stats['totals']);
        $this->assertSame([], $this->getJson(self::API."/stats/{$episode->id}")->json('listeners'));
    }

    // ------------------------------------------------------------ helpers

    private function listen(PodcastEpisode $episode, string $session, int $seconds, int $from, int $to, string $tenant = 'demo', int $user = 1, string $name = 'نفر اول'): void
    {
        $heard = str_repeat('0', $from).str_repeat('1', $to - $from).str_repeat('0', 100 - $to);
        app(\App\Services\PodcastStats::class)->record($episode, $session, $seconds, $heard, $tenant, $user, $name);
    }

    private function episode(int $number, array $data = [], array $tags = []): PodcastEpisode
    {
        $episode = PodcastEpisode::create([
            'number' => $number, 'title' => "اپیزود آزمایشی {$number}", 'summary' => 'توضیح کوتاه', 'status' => 'published',
            'published_at' => '2026-12-28 10:00:00', 'duration_seconds' => 60, 'audio_path' => 'audio/a.mp3', 'cover_path' => 'covers/a.jpg', ...$data,
        ]);
        $episode->tags()->sync(array_map(fn (PodcastTag $tag) => $tag->id, $tags));

        return $episode->load('tags');
    }

    /** @return array<int, int> */
    private function numbers(?string $query = null, ?int $tag = null): array
    {
        return $this->library->search($query, $tag)->pluck('number')->all();
    }

    private function publish(): void
    {
        $this->settings->save(['public_enabled' => true, 'public_origin' => self::SITE]);
    }

    private function uploadAudio(): string
    {
        $body = "\xFF\xFB\x90\x00".str_repeat("\x00", 4000);
        $id = (string) Str::uuid();
        $token = null;
        foreach (str_split($body, 1500) as $index => $chunk) {
            $token = $this->post(self::API.'/audio-uploads', [
                'upload_id' => $id, 'extension' => 'mp3', 'offset' => $index * 1500, 'total' => strlen($body),
                'chunk' => UploadedFile::fake()->createWithContent('chunk', $chunk),
            ], ['Accept' => 'application/json'])->assertOk()->json('token');
        }

        return $token;
    }

    private function moduleGate(string $tenantId): int
    {
        return app(EnsureTenantModuleEnabled::class)->handle($this->tenantRequest($tenantId), fn () => response()->json([]), 'medical_podcast')->getStatusCode();
    }

    private function tenantRequest(string $tenantId): Request
    {
        tenancy()->tenant = Tenant::find($tenantId);
        tenancy()->initialized = true;

        return Request::create('/api/podcast/episodes');
    }
}

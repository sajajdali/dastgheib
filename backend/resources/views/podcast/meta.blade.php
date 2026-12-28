@php
    $jalali = app(\App\Services\PodcastLibrary::class)->jalaliDate($episode);
    $seconds = $episode->duration_seconds;
    $clock = $seconds >= 3600 ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60) : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
@endphp
<div class="meta">
    <span><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><bdi>{{ $clock }}</bdi></span>
    @if ($episode->tags->isNotEmpty())
        <span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><path d="M7.5 7.5h.01"/></svg>{{ $episode->tags->pluck('name')->implode('، ') }}</span>
    @endif
    <time datetime="{{ $episode->published_at->toIso8601String() }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg>{{ $jalali }}</time>
</div>

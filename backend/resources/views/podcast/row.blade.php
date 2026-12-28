<li class="row">
    @if ($episode->cover_path)
        <img src="{{ $origin }}/podcast/media/{{ $episode->id }}/cover?v={{ substr(md5($episode->cover_path), 0, 8) }}" alt="کاور {{ $episode->title }}" width="112" height="112" loading="lazy">
    @else
        <span class="blank"></span>
    @endif
    <div>
        <{{ $level }}><a href="{{ $origin }}{{ \App\Services\PodcastLibrary::episodePath($episode) }}"><span class="num"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M10 8.5v7l6-3.5z" fill="currentColor"/></svg>اپیزود {{ $episode->number }}:</span> {{ $episode->title }}</a></{{ $level }}>
        <p class="sum">{{ $episode->summary }}</p>
        @include('podcast.meta')
    </div>
</li>

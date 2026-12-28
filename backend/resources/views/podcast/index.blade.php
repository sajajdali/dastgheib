@extends('podcast.layout')

@section('content')
    @if ($activeTag)
        <nav class="crumb" aria-label="مسیر"><a href="{{ $origin }}/podcast">{{ $settings['series_title'] }}</a> / {{ $activeTag->name }}</nav>
    @endif
    <h1>{{ $heading }}</h1>
    @unless ($activeTag)<p class="lead">{{ $settings['series_description'] }}</p>@endunless

    <form class="search" role="search" method="get" action="{{ $origin }}/podcast">
        <input type="search" name="q" value="{{ $query }}" maxlength="100" placeholder="جست‌وجوی موضوع پزشکی…" aria-label="جست‌وجو در پادکست‌ها">
        <button type="submit">جست‌وجو</button>
    </form>
    @if ($tags->isNotEmpty())
        <ul class="tags">
            <li><a href="{{ $origin }}/podcast" @if (! $activeTag) aria-current="page" @endif>همه</a></li>
            @foreach ($tags as $tag)
                <li><a href="{{ $origin }}{{ \App\Services\PodcastLibrary::tagPath($tag) }}" @if ($activeTag?->id === $tag->id) aria-current="page" @endif>{{ $tag->name }}</a></li>
            @endforeach
        </ul>
    @endif

    <ul class="rows">
        @forelse ($episodes as $episode)
            @include('podcast.row', ['level' => 'h2'])
        @empty
            <li>{{ $query !== '' ? 'اپیزودی با این جست‌وجو پیدا نشد.' : 'هنوز اپیزودی منتشر نشده است.' }}</li>
        @endforelse
    </ul>
    @if ($page->lastPage() > 1)
        <nav class="pager" aria-label="صفحه‌ها">
            <span>@if ($page->currentPage() > 1)<a rel="prev" href="{{ $pageUrl($page->currentPage() - 1) }}">اپیزودهای تازه‌تر</a>@endif</span>
            <span>@if ($page->hasMorePages())<a rel="next" href="{{ $pageUrl($page->currentPage() + 1) }}">اپیزودهای قدیمی‌تر</a>@endif</span>
        </nav>
    @endif
@endsection

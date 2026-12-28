@extends('podcast.layout')

@section('meta')
    <meta property="og:audio" content="{{ $audioUrl }}">
    <meta property="article:published_time" content="{{ $episode->published_at->toIso8601String() }}">
    @foreach ($episode->tags as $tag)
        <meta property="article:tag" content="{{ $tag->name }}">
    @endforeach
@endsection

@section('content')
    <nav class="crumb" aria-label="مسیر"><a href="{{ $origin }}/podcast">{{ $settings['series_title'] }}</a> / اپیزود {{ $episode->number }}</nav>
    <article>
        <div class="hero">
            @if ($image)<img src="{{ $image }}" alt="کاور {{ $episode->title }}" width="230" height="230">@endif
            <div>
                <p class="num">اپیزود {{ $episode->number }}</p>
                <h1>{{ $episode->title }}</h1>
                <p class="sum">{{ $episode->summary }}</p>
                @include('podcast.meta')
            </div>
        </div>
        <audio controls preload="metadata" src="{{ $audioUrl }}">مرورگر شما پخش صدا را پشتیبانی نمی‌کند؛ <a href="{{ $audioUrl }}">فایل صوتی</a> را دریافت کنید.</audio>
        {{-- شمارش پخش بدون کوکی و بدون مشخصات شنونده: پنج ثانیه پس از شروع واقعی صدا --}}
        <script>
            (function () {
                var audio = document.querySelector('audio'), last = null, heard = 0, sent = false;
                audio.addEventListener('timeupdate', function () {
                    var step = last === null ? 0 : audio.currentTime - last;
                    last = audio.currentTime;
                    if (audio.paused || step <= 0 || step > 5) return;
                    heard += step;
                    if (sent || heard < 5 || !window.crypto || !crypto.randomUUID) return;
                    sent = true;
                    fetch('{{ $origin }}/podcast/{{ $episode->id }}/listen', { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ session: crypto.randomUUID() }) }).catch(function () {});
                });
            })();
        </script>
        @if (trim($descriptionHtml) !== '')<div class="text">{!! $descriptionHtml !!}</div>@endif
        @if ($episode->source_url)<p class="source"><a href="{{ $episode->source_url }}" target="_blank" rel="noopener">مشاهدهٔ منبع</a></p>@endif
        <ul class="tags">
            @foreach ($episode->tags as $tag)
                <li><a rel="tag" href="{{ $origin }}{{ \App\Services\PodcastLibrary::tagPath($tag) }}">{{ $tag->name }}</a></li>
            @endforeach
        </ul>
    </article>
    @if ($related->isNotEmpty())
        <section>
            <h2 class="related">اپیزودهای مرتبط</h2>
            <ul class="rows">
                @foreach ($related as $item)
                    @include('podcast.row', ['episode' => $item, 'level' => 'h3'])
                @endforeach
            </ul>
        </section>
    @endif
@endsection

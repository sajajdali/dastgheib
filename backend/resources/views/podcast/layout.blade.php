<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:locale" content="fa_IR">
    <meta property="og:site_name" content="{{ $settings['publisher_name'] ?: $settings['series_title'] }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    @if ($image)
        <meta property="og:image" content="{{ $image }}">
        <meta property="og:image:type" content="image/jpeg">
    @endif
    @yield('meta')
    <meta name="twitter:card" content="summary">
    <link rel="sitemap" type="application/xml" href="{{ $origin }}/podcast-sitemap.xml">
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <style>
        @font-face{font-family:Vazir;src:url(/site-fonts/Vazir-Medium-FD.woff2) format("woff2");font-weight:400;font-display:swap}
        @font-face{font-family:Vazir;src:url(/site-fonts/Vazir-Bold-FD.woff2) format("woff2");font-weight:700;font-display:swap}
        :root{color-scheme:light dark;--bg:#fff;--soft:#f3f3f1;--line:#e3e3df;--ink:#17153b;--sub:#37338a;--muted:#5d5c58;--accent:#c24e12;--on:#fff}
        @media (prefers-color-scheme:dark){:root{--bg:#14151a;--soft:#1f2128;--line:#30333c;--ink:#ecedf1;--sub:#b9b7f5;--muted:#a4a7b0;--accent:#ff9a5c;--on:#14151a}}
        *{box-sizing:border-box}
        body{margin:0;background:var(--bg);color:var(--ink);font-family:Vazir,Tahoma,sans-serif;font-size:16px;line-height:1.9}
        a{color:inherit;text-decoration:none}
        a:focus-visible,button:focus-visible,input:focus-visible{outline:2px solid var(--accent);outline-offset:3px;border-radius:6px}
        .wrap{width:min(860px,100%);margin:0 auto;padding:0 20px}
        .top{border-bottom:1px solid var(--line)}
        .top .wrap{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:68px}
        .top strong{font-size:18px}
        .top small{color:var(--muted);font-size:13px}
        main.wrap{padding:30px 20px 50px}
        h1{margin:0 0 6px;font-size:clamp(24px,5vw,34px);line-height:1.5}
        .lead{margin:0 0 22px;color:var(--muted);max-width:65ch}
        .search{display:flex;gap:8px;margin-bottom:16px}
        .search input{flex:1;min-width:0;height:50px;padding:0 18px;border:1px solid transparent;border-radius:10px;background:var(--soft);color:var(--ink);font:inherit}
        .search button,.cta a{display:inline-flex;align-items:center;height:50px;padding:0 22px;border:0;border-radius:10px;background:var(--accent);color:var(--on);font:inherit;font-weight:700;cursor:pointer;white-space:nowrap}
        .tags{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 30px;padding:0;list-style:none}
        .tags a{display:block;padding:5px 15px;border:1px solid var(--line);border-radius:99px;color:var(--muted);font-size:14px}
        .tags a[aria-current]{border-color:var(--ink);background:var(--ink);color:var(--bg)}
        .rows{margin:0;padding:0;list-style:none}
        .row{position:relative;display:grid;grid-template-columns:112px minmax(0,1fr);gap:20px;margin-bottom:34px}
        .row img,.row .blank{display:block;width:112px;height:112px;border-radius:10px;object-fit:cover;background:var(--soft)}
        .row h2,.row h3{margin:0;font-size:19px;line-height:1.6}
        .row h2 a::after,.row h3 a::after{content:"";position:absolute;inset:0}
        .num{color:var(--accent)}
        .num svg{width:23px;vertical-align:-6px;margin-inline-end:6px}
        .sum{margin:3px 0 5px;padding-inline-start:12px;border-inline-start:2px solid var(--sub);color:var(--sub);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .meta{display:flex;flex-wrap:wrap;gap:3px 22px;color:var(--muted);font-size:14px}
        .meta span,.meta time,.meta a{display:inline-flex;align-items:center;gap:7px}
        .meta svg{width:17px;flex:none}
        svg{fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
        .pager{display:flex;justify-content:space-between;gap:12px;color:var(--accent);font-weight:700}
        .crumb{margin:0 0 20px;color:var(--muted);font-size:14px}
        .crumb a{text-decoration:underline;text-underline-offset:5px}
        .hero{display:grid;grid-template-columns:230px minmax(0,1fr);gap:28px;align-items:center;margin-bottom:24px}
        .hero img{width:100%;aspect-ratio:1;border-radius:14px;object-fit:cover}
        .hero .num{margin:0;font-weight:700}
        .hero .sum{white-space:normal;margin-bottom:12px}
        audio{display:block;width:100%;margin:0 0 34px}
        .text{max-width:70ch;margin-bottom:44px;overflow-wrap:anywhere}
        .source{margin:0 0 32px}.source a{color:var(--sub);text-decoration:underline;text-underline-offset:5px}
        .text a{color:var(--sub);text-decoration:underline}
        .text h1,.text h2,.text h3{margin:1.5em 0 .4em;font-size:20px;line-height:1.6}
        .cta{display:flex;align-items:center;justify-content:space-between;gap:20px;margin:10px 0 44px;padding:22px 24px;border-radius:14px;background:var(--soft)}
        .cta h2{margin:0;font-size:18px}.cta p{margin:0;color:var(--muted)}
        .related{margin:0 0 20px;font-size:22px}
        @media(max-width:600px){
            .row{grid-template-columns:84px minmax(0,1fr);gap:14px;margin-bottom:28px}
            .row img,.row .blank{width:84px;height:84px}
            .row h2,.row h3{font-size:16.5px}.sum{font-size:14.5px}.meta{font-size:13px;gap:2px 14px}
            .hero{grid-template-columns:1fr}.hero img{max-width:230px}
            .cta{align-items:stretch;flex-direction:column}.cta a{justify-content:center}
            .top small{display:none}
        }
    </style>
</head>
<body>
<div class="top"><div class="wrap">
    <a href="{{ $origin }}/podcast"><strong>{{ $settings['series_title'] }}</strong></a>
    @if ($settings['publisher_name'])<small>{{ $settings['publisher_name'] }}</small>@endif
</div></div>
<main class="wrap">
    @yield('content')
    @if ($settings['cta_url'] && $settings['cta_title'])
        <aside class="cta">
            <div><h2>{{ $settings['cta_title'] }}</h2><p>{{ $settings['cta_text'] }}</p></div>
            <a href="{{ $settings['cta_url'] }}">{{ $settings['cta_label'] ?: 'اطلاعات بیشتر' }}</a>
        </aside>
    @endif
</main>
</body>
</html>

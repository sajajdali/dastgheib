<?php

use App\Http\Controllers\PodcastManageController;
use Illuminate\Support\Facades\Route;

// مسیرهای مشترک مدیریت محتوای پادکست؛ هم زیر /central-api/podcast و هم زیر /api/podcast/manage.
Route::controller(PodcastManageController::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/episodes', 'storeEpisode');
    Route::post('/episodes/{episode}', 'updateEpisode')->whereNumber('episode');
    Route::delete('/episodes/{episode}', 'destroyEpisode')->whereNumber('episode');
    Route::post('/audio-uploads', 'uploadAudio');
    Route::post('/tags', 'storeTag');
    Route::patch('/tags/{tag}', 'updateTag')->whereNumber('tag');
    Route::delete('/tags/{tag}', 'destroyTag')->whereNumber('tag');
    Route::post('/banners', 'storeBanner');
    Route::post('/banners/{banner}', 'updateBanner')->whereNumber('banner');
    Route::delete('/banners/{banner}', 'destroyBanner')->whereNumber('banner');
    Route::get('/media/episodes/{episode}/{kind}', 'media')->whereNumber('episode')->whereIn('kind', ['audio', 'cover']);
    Route::get('/media/banners/{banner}/image', 'bannerImage')->whereNumber('banner');
});

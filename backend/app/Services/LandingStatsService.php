<?php

namespace App\Services;

use App\Models\LandingEvent;
use App\Models\LandingLead;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** شاخص‌های آمار لندینگ؛ منبع مشترک گزارش هر صفحه و داشبورد مقایسهٔ لندینگ‌ها. */
class LandingStatsService
{
    /**
     * @param  array<int, int>  $pageIds
     * @return array<int, array<string, int|float>> شاخص‌ها به تفکیک شناسهٔ صفحه
     */
    public function metrics(array $pageIds, CarbonInterface $from, ?CarbonInterface $to = null): array
    {
        $inRange = fn ($query) => $query->whereIn('landing_page_id', $pageIds)
            ->where('created_at', '>=', $from)
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to));

        $events = $inRange(LandingEvent::query())
            ->select('landing_page_id', 'type', DB::raw('count(*) as total'), DB::raw('count(distinct visitor) as uniq'))
            ->groupBy('landing_page_id', 'type')->get()->groupBy('landing_page_id');
        // هر شخص یک‌بار در نرخ تبدیل
        $leads = $inRange(LandingLead::query())
            ->select('landing_page_id', DB::raw('count(*) as total'), DB::raw('count(distinct phone) as people'))
            ->groupBy('landing_page_id')->get()->keyBy('landing_page_id');

        $result = [];
        foreach ($pageIds as $id) {
            $counts = ($events[$id] ?? collect())->keyBy('type');
            $metric = fn (string $type, string $field = 'total') => (int) ($counts[$type]->{$field} ?? 0);
            $visitors = $metric('view', 'uniq');
            $people = (int) ($leads[$id]->people ?? 0);
            $result[$id] = [
                'views' => $metric('view'),
                'visitors' => $visitors,
                'leads' => (int) ($leads[$id]->total ?? 0),
                'conversion' => $visitors > 0 ? min(100, round($people * 100 / $visitors, 1)) : 0,
                'video_plays' => $metric('video_play'),
                'audio_plays' => $metric('audio_play'),
                'button_clicks' => $metric('button_click'),
                'call_clicks' => $metric('call_click'),
                'social_clicks' => $metric('social_click'),
                'location_clicks' => $metric('location_click'),
                'wheel_spins' => $metric('wheel_spin'),
            ];
        }

        return $result;
    }
}

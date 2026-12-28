<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BeautyAnnotation;
use App\Models\Campaign;
use App\Models\Inventory;
use App\Models\Ticket;
use App\Services\CampaignLeadSync;
use App\Support\FollowupLeadPhoneVisibility;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * دادهٔ صفحهٔ «سرنخ‌ها» (iframe صفحهٔ اول).
 * leads.view_all ⇒ همهٔ موارد؛ فقط leads.view ⇒ موارد مربوط به مسئولیت همین کاربر:
 * پیگیری‌هایی که مشاورشان خود اوست، تیکت‌هایی که مسئولش است، برنامه‌های زیبایاری که خودش ثبت کرده
 * و هشدار انبار فقط برای کسی که موجودی انبار را ویرایش می‌کند.
 */
class LeadsFeedController extends Controller
{
    public function __invoke(Request $request, CampaignLeadSync $sync): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->can('leads.view'), 403);
        $all = $user->can('leads.view_all');
        $names = FollowupLeadPhoneVisibility::namesForUser($user);
        $mine = fn ($name) => in_array(FollowupLeadPhoneVisibility::normalizeName($name), $names, true);

        Campaign::query()->orderBy('id')->chunkById(50, function ($campaigns) use ($sync): void {
            foreach ($campaigns as $campaign) $sync->ensureSyncedFromPayload($campaign);
        });
        $alerts = $sync->alerts(now(), 300, includeGeneral: true);
        $visible = FollowupLeadPhoneVisibility::visibleConsultants($request);
        $scopeRows = fn (array $rows) => array_values(array_filter(
            FollowupLeadPhoneVisibility::maskRows($rows, $visible),
            fn ($row) => $all || $mine($row['consultant'] ?? ''),
        ));

        $tickets = Ticket::query()->whereIn('status', ['active', 'expired'])->orderBy('date')->get()
            ->filter(fn (Ticket $ticket) => $all || collect($ticket->owners ?: [$ticket->owner])->contains($mine))
            ->map(fn (Ticket $ticket) => $ticket->only(['id', 'subject', 'date', 'status']))
            ->values();

        $lowStock = ($all ? $user->can('inventory.stock.view') : $user->can('inventory.stock.edit'))
            ? Inventory::query()->where(fn ($q) => $q->whereNull('active')->orWhere('active', true))
                ->get(['id', 'name', 'stock', 'min_stock'])->values()
            : collect();

        $beauty = $user->can('beauty.view')
            ? BeautyAnnotation::query()
                ->where('status', 'pending')
                ->whereNotNull('annotation_date')
                ->whereDate('annotation_date', '<', Carbon::today()->toDateString())
                ->when(! $all, fn ($q) => $q->where('created_by', $user->id))
                ->with('patient:id,first_name,last_name')
                ->orderBy('annotation_date')
                ->limit(200)
                ->get(['id', 'patient_id', 'annotation_date', 'area', 'problem'])
                ->map(fn (BeautyAnnotation $item) => [
                    'id' => $item->id,
                    'date' => (string) $item->annotation_date,
                    'area' => $item->area,
                    'problem' => $item->problem,
                    'patient' => trim(($item->patient?->first_name ?? '').' '.($item->patient?->last_name ?? '')),
                ])->values()
            : collect();

        return response()->json([
            'scope' => $all ? 'all' : 'own',
            // بدون ماژول پیگیری، سرنخی از کمپین‌ها هم روی صفحهٔ اول نمی‌آید.
            'followups' => app(\App\Support\ModulePermissionGate::class)->allows('followups.view')
                ? ['today' => $scopeRows($alerts['today']), 'missed' => $scopeRows($alerts['missed'])]
                : ['today' => [], 'missed' => []],
            'tickets' => $tickets,
            'inventory' => $lowStock,
            'beauty' => $beauty,
        ]);
    }
}

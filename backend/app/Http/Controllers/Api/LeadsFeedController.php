<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\BeautyAnnotation;
use App\Models\Campaign;
use App\Models\Inventory;
use App\Models\Patient;
use App\Models\SatisfactionResponse;
use App\Models\Ticket;
use App\Services\CampaignLeadSync;
use App\Support\FollowupLeadPhoneVisibility;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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
        $alerts = $sync->alerts(now(), 300, includeGeneral: true, openOnly: true);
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
                ->where('track_stock', true)->get(['id', 'name', 'stock', 'min_stock'])->values()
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
                    'patient_id' => $item->patient_id,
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
            'satisfaction' => $this->satisfaction($user, $all, $mine),
            // دکمهٔ «مشاهده» فقط برای بخشی نشان داده می‌شود که کاربر می‌تواند بازش کند.
            'can_open' => [
                'followup' => $user->can('followups.view') && $user->can('followups.table.view'),
                'ticket' => $user->can('tickets.view'),
                'inventory' => $user->can('inventory.view'),
                'beauty' => $user->can('beauty.view'),
                'satisfaction' => $user->can('patients.view') && $user->can('patients.open'),
            ],
        ]);
    }

    /** پاسخ‌های هفت روز اخیر نظرسنجی رضایت‌مندی؛ اعلان سبز «… رضایت خود را اعلام کرد». */
    private function satisfaction($user, bool $all, callable $mine): Collection
    {
        // این مجوز به ماژول رضایت‌مندی وصل است؛ بدون ماژول هم رد می‌شود.
        if (! $user->can('patients.profile.satisfaction')) return collect();

        $responses = SatisfactionResponse::query()
            ->with(['patient:id,first_name,last_name,gender', 'appointment:id,lastname,gender,phone,file_number,consultant'])
            ->withAvg('answers', 'score')
            ->where('created_at', '>=', now()->subDays(7)->startOfDay())
            ->latest('id')->limit(100)->get()
            ->filter(fn (SatisfactionResponse $response) => $all || $mine($response->appointment?->consultant ?? ''));

        return $responses->map(function (SatisfactionResponse $response) {
            $appointment = $response->appointment;
            $patient = $response->patient ?? $this->patientOf($appointment);
            $gender = trim((string) ($patient?->gender ?: $appointment?->gender));
            $average = $response->answers_avg_score;

            return [
                'id' => $response->id,
                'patient_id' => $patient?->id,
                'name' => trim(($patient?->first_name ?? '').' '.($patient?->last_name ?? '')) ?: trim((string) $appointment?->lastname),
                'title' => match (true) {
                    in_array($gender, ['خانم', 'زن', 'female', 'Female'], true) => 'خانم',
                    in_array($gender, ['آقا', 'مرد', 'male', 'Male'], true) => 'آقای',
                    default => '',
                },
                'date' => (string) $response->answered_on,
                'average' => $average === null ? null : round((float) $average, 1),
            ];
        })->values();
    }

    private function patientOf(?Appointment $appointment): ?Patient
    {
        $file = trim((string) $appointment?->file_number);
        if ($file !== '') return Patient::query()->where('file_number', $file)->first();
        $phone = trim((string) $appointment?->phone);
        if ($phone === '') return null;
        // تلفن مشترک چند پرونده حدس زده نمی‌شود.
        $matches = Patient::query()->where('phone', $phone)->limit(2)->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}

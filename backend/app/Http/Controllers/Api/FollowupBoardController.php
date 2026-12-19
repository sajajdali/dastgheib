<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Services\CallRecordingService;
use App\Services\CampaignLeadSync;
use App\Services\FollowupAutomaticSmsService;
use App\Services\FollowupBoard;
use App\Services\FollowupCenterSync;
use App\Support\CampaignFollowupNotes;
use App\Support\FollowupAccess;
use App\Support\FollowupCenters;
use App\Support\FollowupLeadPhoneVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** جدول‌های «مراکز» و «عدم پیگیری»: فهرست، ذخیره، شمارنده، خروجی، تقسیم و مکالمات ضبط‌شده. */
class FollowupBoardController extends Controller
{
    private const EXPORT_LIMIT = 10000;

    private const FILTERS = [
        'q', 'gender', 'consultant', 'source', 'status', 'interest', 'reason', 'subsection',
        'contact_date_from', 'contact_date_to', 'follow_up_date_from', 'follow_up_date_to', 'due_today',
    ];

    public function __construct(
        private readonly FollowupBoard $board,
        private readonly FollowupCenterSync $centers,
        private readonly CampaignLeadSync $leads,
    ) {}

    public function counts(Request $request)
    {
        $this->centers->pull();

        return response()->json(['badges' => $this->board->badges($request->user())]);
    }

    public function index(Request $request, string $view)
    {
        $types = $this->types($request, $view);
        $this->centers->pull(force: ! $request->boolean('export') && (int) $request->input('page', 1) === 1);
        $query = $this->board->sort(
            $this->board->query($view, $this->selected($request, $types), $this->filters($request)),
            $request->input('sort'), $request->input('direction'),
        );

        if ($request->boolean('export')) {
            abort_unless($request->user()->can('followups.export'), 403, 'اجازهٔ خروجی اکسل را ندارید.');

            return response()->json(['data' => $this->present($request, $query->limit(self::EXPORT_LIMIT)->get())]);
        }

        $perPage = max(1, min(CampaignLeadSync::MAX_PER_PAGE, (int) $request->input('per_page', CampaignLeadSync::DEFAULT_PER_PAGE)));
        $page = $query->paginate($perPage, ['*'], 'page', max(1, (int) $request->input('page', 1)));
        $leads = collect($page->items());

        return response()->json([
            'data' => $this->present($request, $leads),
            'meta' => [
                'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'last_page' => $page->lastPage(), 'has_more' => $page->hasMorePages(),
            ],
            'types' => $types,
            'type_counts' => $this->board->typeCounts($view, $types),
            'due_today' => $this->board->query($view, $types, ['due_today' => true])->count(),
            'badges' => $this->board->badges($request->user()),
            'automatic_sms' => (object) $this->automaticSms($leads),
        ]);
    }

    /** همان ذخیرهٔ جزئی کمپین، ولی هر ردیف به کمپین خودش می‌رود و نتیجه به منبعش برمی‌گردد. */
    public function sync(Request $request, string $view)
    {
        $types = $this->types($request, $view);
        $request->validate([
            'upserts' => ['nullable', 'array', 'max:2000'],
            'upserts.*._localId' => ['required', 'string', 'max:90'],
            'base_rows' => ['nullable', 'array'],
            'deletes' => ['nullable', 'array'],
            'deletes.*' => ['string', 'max:90'],
        ]);
        $user = $request->user();
        $general = $this->centers->generalCampaign();
        $grouped = [];
        foreach (['upserts' => 'upserts', 'base_rows' => 'base'] as $input => $target) {
            foreach ((array) $request->input($input, []) as $row) {
                if (! is_array($row)) continue;
                [$campaignId, $localId] = FollowupBoard::parseId((string) ($row['_localId'] ?? ''));
                $grouped[$campaignId ?? $general->id][$target][] = ['_localId' => $localId] + FollowupBoard::strip($row);
            }
        }
        foreach ((array) $request->input('deletes', []) as $id) {
            [$campaignId, $localId] = FollowupBoard::parseId((string) $id);
            $grouped[$campaignId ?? $general->id]['deletes'][] = $localId;
        }

        $saved = collect();
        $deleted = [];
        $conflicts = [];
        foreach ($grouped as $campaignId => $batch) {
            $campaign = (int) $campaignId === (int) $general->id ? $general : Campaign::query()->find($campaignId);
            if (! $campaign) continue;
            $ids = collect($batch['upserts'] ?? [])->pluck('_localId')->merge($batch['deletes'] ?? [])->unique()->values();
            $stored = CampaignLead::withCenters()->where('campaign_id', $campaign->id)->whereIn('local_id', $ids)->get()->keyBy('local_id');
            // ردیفی که نوعش برای این کاربر باز نیست نه ویرایش می‌شود و نه حذف.
            $allowed = fn (string $id) => ! $stored->has($id)
                ? $campaign->id === $general->id && $view === 'centers' && in_array('general', $types, true)
                : in_array(FollowupCenters::typeOf($campaign, $stored[$id]->center_type), $types, true);
            $serverRows = $stored->map(fn (CampaignLead $lead) => $this->leads->rowFromLead($lead))->values()->all();
            $upserts = collect($batch['upserts'] ?? [])->filter(fn ($row) => $allowed($row['_localId']))->values()->all();
            $base = $batch['base'] ?? [];

            $upserts = FollowupLeadPhoneVisibility::restoreMaskedPhones($upserts, $serverRows);
            $base = FollowupAccess::restoreHiddenFields(FollowupLeadPhoneVisibility::restoreMaskedPhones($base, $serverRows), $serverRows, $user);
            $sent = collect($upserts)->pluck('_localId')->all();
            $upserts = collect(FollowupAccess::enforceRows($user, $upserts, $serverRows, $base !== [] ? $base : $upserts))
                ->filter(fn ($row) => in_array($row['_localId'] ?? '', $sent, true))->values()->all();

            $deletes = $user->can('followups.rows.delete') ? array_values(array_filter($batch['deletes'] ?? [], $allowed)) : [];
            // ردیف وصل‌شده به نوبت/خدمت/لندینگ پاک نمی‌شود (دوباره ساخته می‌شد)، فقط از جدول کنار می‌رود.
            $linked = array_filter($deletes, fn ($id) => $stored->get($id)?->center_type);
            if ($linked !== []) {
                CampaignLead::withCenters()->where('campaign_id', $campaign->id)->whereIn('local_id', $linked)
                    ->update(['closed_at' => now(), 'closed_reason' => 'deleted']);
            }

            $before = $stored->map(fn (CampaignLead $lead) => $lead->only(['follow_up_date', 'appointment_registered', 'status', 'consultant']));
            $result = $this->leads->applyBatch($campaign, CampaignFollowupNotes::normalizePayloadRows($upserts),
                array_values(array_diff($deletes, $linked)), CampaignFollowupNotes::normalizePayloadRows($base));

            $fresh = CampaignLead::withCenters()->where('campaign_id', $campaign->id)
                ->whereIn('local_id', collect($result['upserted'])->pluck('_localId'))->get();
            foreach ($fresh as $lead) {
                if ($before->has($lead->local_id)) $this->centers->push($lead, $before[$lead->local_id], $user->id);
            }
            $saved = $saved->merge($fresh);
            $type = FollowupCenters::typeOf($campaign, null);
            foreach ($deletes as $id) $deleted[] = FollowupBoard::publicId($campaign->id, $id, $type);
            foreach ($result['conflicts'] as $conflict) {
                $conflicts[] = ['row_id' => FollowupBoard::publicId($campaign->id, $conflict['row_id'], $type), 'fields' => $conflict['fields']];
            }
        }

        return response()->json([
            'upserted' => $this->present($request, $saved),
            'deleted' => $deleted,
            'conflicts' => $conflicts,
            'type_counts' => $this->board->typeCounts($view, $types),
            'due_today' => $this->board->query($view, $types, ['due_today' => true])->count(),
            'badges' => $this->board->badges($user),
        ]);
    }

    /** تقسیم ردیف‌های بدون مشاور (با فیلترهای فعلی) بین مشاوران انتخاب‌شده. */
    public function distribute(Request $request, string $view)
    {
        $types = $this->types($request, $view);
        $leads = $this->board->sort($this->board->query($view, $this->selected($request, $types), $this->filters($request)))
            ->where(fn ($query) => $query->whereNull('consultant')->orWhere('consultant', ''))->limit(2000)->get();
        $count = $this->centers->distribute($leads);
        abort_if($count === 0 && $leads->isNotEmpty(), 422, 'ابتدا مشاوران تقسیم خودکار را انتخاب کنید.');

        return response()->json(['assigned' => $count]);
    }

    /** نوبتی که از ستون «نوبت‌دهی» ثبت شد؛ ردیف شاید در صفحهٔ فعلی مرورگر بارگذاری نشده باشد. */
    public function booked(Request $request)
    {
        $data = $request->validate([
            'campaign_id' => ['nullable', 'integer'],
            'row_id' => ['required', 'string', 'max:90'],
            'appointment_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date'],
            'time' => ['nullable', 'string', 'max:16'],
            'patient_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $lead = $this->lead($request, $data['row_id'], $data['campaign_id'] ?? null);
        $campaign = $lead->campaign;
        $before = $lead->only(['follow_up_date', 'appointment_registered', 'status', 'consultant']);
        $row = $this->leads->rowFromLead($lead);
        $row = array_merge($row, [
            'appointmentRegistered' => true,
            'appointmentId' => $data['appointment_id'] ?? null,
            'appointmentDate' => $data['date'] ?? '',
            'appointmentTime' => $data['time'] ?? '',
            'appointmentPatientName' => ($data['patient_name'] ?? '') ?: $row['fullName'],
            'fullName' => $row['fullName'] ?: ($data['patient_name'] ?? ''),
            'phone' => $row['phone'] ?: ($data['phone'] ?? ''),
            'interest' => 'ok',
            'status' => $row['status'] ?: 'پاسخ داد',
        ]);
        $this->leads->applyBatch($campaign, [$row]);
        $this->centers->push($lead->refresh(), $before, $request->user()->id);

        return response()->json(['ok' => true]);
    }

    /** همهٔ پیگیری‌های همین شماره در کمپین‌ها و مراکز؛ فقط نوع‌هایی که کاربر می‌بیند. */
    public function history(Request $request)
    {
        $data = $request->validate(['row_id' => ['required', 'string', 'max:90'], 'campaign_id' => ['nullable', 'integer']]);
        $current = $this->lead($request, $data['row_id'], $data['campaign_id'] ?? null);
        $leads = CampaignLead::withCenters()->with('campaign')->whereIn('id', $this->board->historyIds(collect([$current]))[$current->id])->orderByDesc('contact_date')->orderByDesc('id')->limit(200)->get()
            ->filter(fn (CampaignLead $lead) => $lead->campaign && FollowupCenters::canSeeType($request->user(), FollowupCenters::typeOf($lead->campaign, $lead->center_type)));
        $rows = collect($this->present($request, $leads))->map(fn ($row) => $row + [
            'rowId' => $row['_localId'], 'campaignId' => $row['_campaignId'], 'isCurrent' => $row['_localId'] === $data['row_id'],
        ]);

        return response()->json(['rows' => $rows->values()]);
    }

    public function recordings(Request $request, CallRecordingService $recordings)
    {
        $data = $request->validate(['row_id' => ['required', 'string', 'max:90'], 'campaign_id' => ['nullable', 'integer']]);
        $lead = $this->lead($request, $data['row_id'], $data['campaign_id'] ?? null);
        $calls = $recordings->forPhone((string) $lead->phone);
        $visible = FollowupLeadPhoneVisibility::visibleConsultants($request);
        $calls = FollowupLeadPhoneVisibility::maskRows(
            array_map(fn ($call) => $call + ['consultant' => $lead->consultant], $calls), $visible);

        return response()->json(['calls' => $calls, 'demo' => $recordings->isDemo()]);
    }

    public function recordingAudio(Request $request, int $recording, CallRecordingService $recordings)
    {
        return $recordings->stream($recording, $request->header('Range'));
    }

    // ----------

    private function lead(Request $request, string $publicId, ?int $campaignId): CampaignLead
    {
        [$parsed, $localId] = FollowupBoard::parseId($publicId);
        $campaignId = $parsed ?? $campaignId ?? $this->centers->generalCampaign()->id;
        $lead = CampaignLead::withCenters()->with('campaign')->where('campaign_id', $campaignId)->where('local_id', $localId)->firstOrFail();
        abort_unless(FollowupCenters::canSeeType($request->user(), FollowupCenters::typeOf($lead->campaign, $lead->center_type)), 403);

        return $lead;
    }

    /** @return array<int, string> */
    private function types(Request $request, string $view): array
    {
        abort_unless($request->user()?->can('followups.table.view'), 403, 'اجازهٔ مشاهدهٔ جدول پیگیری را ندارید.');
        abort_unless($request->user()->can("followups.sections.{$view}"), 403, 'به این بخش پیگیری دسترسی ندارید.');

        return FollowupCenters::visibleTypes($request->user(), $view);
    }

    private function selected(Request $request, array $types): array
    {
        $type = (string) $request->input('type', '');

        return $type === '' || $type === 'all' ? $types : array_values(array_intersect($types, [$type]));
    }

    private function filters(Request $request): array
    {
        $filters = $request->only(self::FILTERS);
        $filters['due_today'] = $request->boolean('due_today');

        return $filters;
    }

    private function present(Request $request, iterable $leads): array
    {
        $rows = $this->board->rows($leads);
        $rows = FollowupLeadPhoneVisibility::maskRows($rows, FollowupLeadPhoneVisibility::visibleConsultants($request));
        $rows = FollowupAccess::hideRows($rows, $request->user());
        if (! FollowupAccess::canViewColumn($request->user(), 'description')) {
            $rows = array_map(fn ($row) => ['centerDetails' => [], 'centerSummary' => '', 'centerPhotos' => []] + $row, $rows);
        }

        return array_values($rows);
    }

    private function automaticSms(Collection $leads): array
    {
        if ($leads->isEmpty() || ! Schema::hasTable('followup_automatic_sms')) return [];
        $service = app(FollowupAutomaticSmsService::class);
        $out = [];
        foreach ($leads->groupBy('campaign_id') as $campaignId => $group) {
            $rows = $service->forCampaign((int) $campaignId);
            if ($rows === []) continue;
            $campaign = $group->first()->campaign;
            foreach ($group as $lead) {
                if (! isset($rows[$lead->local_id])) continue;
                $out[FollowupBoard::publicId($campaignId, $lead->local_id, FollowupCenters::typeOf($campaign, $lead->center_type))] = $rows[$lead->local_id];
            }
        }

        return $out;
    }
}

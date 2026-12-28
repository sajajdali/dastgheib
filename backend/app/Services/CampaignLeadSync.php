<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\CampaignLead;
use App\Support\CampaignFollowupNotes;
use App\Support\FollowupCenters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * نگه‌داری سرنخ‌های پیگیری در جدول ایندکس‌شده و صفحه‌بندی/آمار سبک برای API.
 */
class CampaignLeadSync
{
    public const DEFAULT_PER_PAGE = 50;

    public const MAX_PER_PAGE = 200;

    /**
     * @param  array<int, mixed>  $rows
     */
    public function replaceAll(Campaign $campaign, array $rows): void
    {
        $validRows = array_values(array_filter($rows, 'is_array'));
        $total = count($validRows);
        $prepared = [];
        foreach ($validRows as $index => $row) {
            $normalized = app(FollowupSectionTree::class)->enrichLeadRow(CampaignFollowupNotes::normalizeRow($row));
            $localId = trim((string) ($normalized['_localId'] ?? ''));
            if ($localId === '') {
                $localId = 'srv-'.Str::uuid()->toString();
                $normalized['_localId'] = $localId;
            }

            // ردیف ۰ بالای جدول است؛ پس بزرگ‌ترین sort_order را می‌گیرد تا با مرتب‌سازی نزولی در صدر صفحهٔ ۱ بماند.
            $sortOrder = max(0, $total - 1 - $index);
            $prepared[] = $this->attributesFromRow($campaign->getKey(), $normalized, $sortOrder);
        }

        DB::transaction(function () use ($campaign, $prepared): void {
            CampaignLead::query()->where('campaign_id', $campaign->getKey())->delete();
            foreach (array_chunk($prepared, 200) as $chunk) {
                CampaignLead::query()->insert(array_map(function (array $row): array {
                    if (is_array($row['payload'] ?? null)) {
                        $row['payload'] = json_encode($row['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    }
                    foreach (['created_at', 'updated_at'] as $stamp) {
                        if (isset($row[$stamp]) && ! is_string($row[$stamp])) {
                            $row[$stamp] = (string) $row[$stamp];
                        }
                    }

                    return $row;
                }, $chunk));
            }
            $this->mirrorLeadsIntoPayload($campaign);
        });
    }

    /**
     * به‌روزرسانی/درج چند ردیف بدون پاک کردن بقیه؛ برای ذخیرهٔ صفحه‌ای فرانت.
     * در صورت ارسال base_rows، ادغام سه‌طرفهٔ فیلدبه‌فیلد انجام می‌شود و ردیف خالی هرگز دادهٔ معتبر را پاک نمی‌کند.
     *
     * @param  array<int, array>  $upserts
     * @param  array<int, string>  $deleteLocalIds
     * @param  array<int, array>  $baseRows
     * @return array{rows: array<int, array>, upserted: array<int, array>, conflicts: array<int, array{row_id: string, fields: array<int, string>}>, stats: array<string, int|float>}
     */
    public function applyBatch(Campaign $campaign, array $upserts, array $deleteLocalIds = [], array $baseRows = []): array
    {
        $deleteLocalIds = array_values(array_filter(array_map(
            fn ($id) => trim((string) $id),
            $deleteLocalIds
        )));

        $tree = app(FollowupSectionTree::class);
        $merger = app(CampaignRowMerger::class);

        $baseById = [];
        foreach ($baseRows as $baseRow) {
            if (! is_array($baseRow)) {
                continue;
            }
            $baseId = trim((string) ($baseRow['_localId'] ?? ''));
            if ($baseId === '') {
                continue;
            }
            $baseById[$baseId] = $tree->enrichLeadRow(CampaignFollowupNotes::normalizeRow($baseRow));
        }

        $savedByLocalId = [];
        $conflicts = [];

        DB::transaction(function () use ($campaign, $upserts, $deleteLocalIds, $baseById, $tree, $merger, &$savedByLocalId, &$conflicts): void {
            Campaign::query()->lockForUpdate()->find($campaign->getKey());

            if ($deleteLocalIds !== []) {
                CampaignLead::query()
                    ->where('campaign_id', $campaign->getKey())
                    ->whereIn('local_id', $deleteLocalIds)
                    ->delete();
            }

            $preparedUpserts = [];
            foreach ($upserts as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $normalized = $tree->enrichLeadRow(CampaignFollowupNotes::normalizeRow($row));
                $localId = trim((string) ($normalized['_localId'] ?? ''));
                if ($localId === '') {
                    $localId = 'srv-'.Str::uuid()->toString();
                    $normalized['_localId'] = $localId;
                }
                $preparedUpserts[] = ['local_id' => $localId, 'row' => $normalized];
            }

            $localIds = array_values(array_unique(array_map(fn ($item) => $item['local_id'], $preparedUpserts)));
            $existingByLocalId = $localIds === []
                ? collect()
                : CampaignLead::withCenters()
                    ->where('campaign_id', $campaign->getKey())
                    ->whereIn('local_id', $localIds)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('local_id');

            $maxSortRaw = CampaignLead::query()
                ->where('campaign_id', $campaign->getKey())
                ->max('sort_order');
            $maxSort = $maxSortRaw === null ? -1 : (int) $maxSortRaw;

            $newEntries = [];
            $updateEntries = [];
            foreach ($preparedUpserts as $entry) {
                $localId = $entry['local_id'];
                if ($existingByLocalId->has($localId)) {
                    $updateEntries[] = $entry;
                } else {
                    $newEntries[] = $entry;
                }
            }

            // ردیف‌های جدیدِ بالای جدول باید بزرگ‌ترین sort_order را بگیرند تا بعد از بارگذاری مجدد در صدر صفحهٔ ۱ بمانند.
            $newSortByLocalId = [];
            foreach (array_reverse($newEntries) as $entry) {
                $localId = $entry['local_id'];
                $normalized = $entry['row'];
                if (! $this->isMeaningful($normalized)) {
                    continue;
                }
                if (isset($baseById[$localId]) && $merger->same($normalized, $baseById[$localId])) {
                    continue;
                }
                $maxSort++;
                $newSortByLocalId[$localId] = $maxSort;
            }

            foreach ($preparedUpserts as $entry) {
                $localId = $entry['local_id'];
                $normalized = $entry['row'];
                /** @var CampaignLead|null $existing */
                $existing = $existingByLocalId->get($localId);

                if ($existing) {
                    $theirRow = $this->rowFromLead($existing);

                    // محافظت در برابر پاک‌شدن دادهٔ معتبر با ردیف خالی یا تب قدیمی
                    if ($existing->meaningful && ! $this->isMeaningful($normalized)) {
                        $savedByLocalId[$localId] = $theirRow;
                        continue;
                    }

                    $toSave = $normalized;
                    if (isset($baseById[$localId])) {
                        [$merged, $conflictFields] = $merger->mergeRow($baseById[$localId], $theirRow, $normalized);
                        $merged['_localId'] = $localId;
                        $merged = $tree->enrichLeadRow(CampaignFollowupNotes::normalizeRow($merged));
                        if ($conflictFields !== []) {
                            $conflicts[] = ['row_id' => $localId, 'fields' => $conflictFields];
                        }
                        if ($existing->meaningful && ! $this->isMeaningful($merged)) {
                            $savedByLocalId[$localId] = $theirRow;
                            continue;
                        }
                        $toSave = $merged;
                    }

                    $attrs = $this->attributesFromRow($campaign->getKey(), $toSave, (int) $existing->sort_order);
                    unset($attrs['created_at']);
                    $existing->fill($attrs)->save();
                    $savedByLocalId[$localId] = $this->rowFromLead($existing);
                } else {
                    if (! array_key_exists($localId, $newSortByLocalId)) {
                        continue;
                    }
                    $attrs = $this->attributesFromRow($campaign->getKey(), $normalized, (int) $newSortByLocalId[$localId]);
                    $created = CampaignLead::query()->create($attrs);
                    $existingByLocalId->put($localId, $created);
                    $savedByLocalId[$localId] = $this->rowFromLead($created);
                }
            }

            $this->mirrorLeadsIntoPayload($campaign);
        });

        $campaign->refresh();

        return [
            'rows' => $this->rowsForCampaign($campaign->getKey()),
            'upserted' => array_values($savedByLocalId),
            'conflicts' => $conflicts,
            'stats' => $this->statsForCampaign($campaign->getKey()),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(Campaign $campaign, array $filters = [], int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);

        $paginator = $this->filteredQuery($campaign->getKey(), $filters)
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->setCollection(
            $paginator->getCollection()->map(fn (CampaignLead $lead) => $this->rowFromLead($lead))
        );

        return $paginator;
    }

    /**
     * شماره صفحهٔ حاوی یک سرنخ خاص با فیلترها و ترتیب فعلی صفحه‌بندی.
     *
     * @param  array<string, mixed>  $filters
     */
    public function pageForLocalId(Campaign $campaign, string $localId, array $filters = [], int $perPage = self::DEFAULT_PER_PAGE): ?int
    {
        $localId = trim($localId);
        if ($localId === '') {
            return null;
        }

        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $target = $this->filteredQuery($campaign->getKey(), $filters)
            ->where('local_id', $localId)
            ->first(['id', 'sort_order']);

        if (! $target) {
            return null;
        }

        $beforeCount = $this->filteredQuery($campaign->getKey(), $filters)
            ->where(function (Builder $query) use ($target): void {
                $query->where('sort_order', '>', $target->sort_order)
                    ->orWhere(function (Builder $tie) use ($target): void {
                        $tie->where('sort_order', '=', $target->sort_order)
                            ->where('id', '>', $target->id);
                    });
            })
            ->count();

        return intdiv($beforeCount, $perPage) + 1;
    }

    /**
     * جست‌وجوی صفحه‌بندی‌شدهٔ سرنخ‌ها در همهٔ کمپین‌ها (فیلتر مشتری‌ها).
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateCustomers(array $filters = [], int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): LengthAwarePaginator
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);

        $campaignMeta = Campaign::query()
            ->get(['id', 'name', 'note', 'ui_payload'])
            ->keyBy('id');
        $allowed = isset($filters['types'])
            ? $campaignMeta->filter(fn (Campaign $campaign) => in_array(FollowupCenters::typeOf($campaign, null), $filters['types'], true))->keys()
            : null;

        $paginator = $this->filteredQuery(null, $filters)
            ->when($allowed !== null, fn (Builder $query) => $query->whereIn('campaign_id', $allowed))
            ->orderByDesc('contact_date')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->setCollection(
            $paginator->getCollection()->map(function (CampaignLead $lead) use ($campaignMeta) {
                $row = $this->rowFromLead($lead);
                $campaign = $campaignMeta->get($lead->campaign_id);
                $payload = is_array($campaign?->ui_payload) ? $campaign->ui_payload : [];
                $row['campaignTitle'] = trim((string) ($payload['title'] ?? $campaign?->name ?? ''));
                $row['_reportCampaignId'] = $lead->campaign_id;

                return $row;
            })
        );

        return $paginator;
    }

    /**
     * @return array<string, int|float>
     */
    public function statsForCampaign(int|string $campaignId): array
    {
        $base = CampaignLead::query()
            ->where('campaign_id', $campaignId)
            ->where('meaningful', true);

        $total = (clone $base)->count();
        $answered = (clone $base)->where('status', 'پاسخ داد')->count();
        $noAnswer = (clone $base)->where('status', 'پاسخ نداد')->count();
        $uncalled = (clone $base)->where(function (Builder $q): void {
            $q->whereNull('status')->orWhere('status', '');
        })->count();
        $interest1 = (clone $base)->where('interest', '1')->count();
        $interest2 = (clone $base)->where('interest', '2')->count();
        $interest3 = (clone $base)->where('interest', '3')->count();
        $appointment = (clone $base)->where('interest', 'ok')->count();
        $workDone = (clone $base)->where('appointment_done', true)->count();
        $today = $this->todayQuery($campaignId)->count();
        $missed = $this->missedQuery($campaignId)->count();

        $scoreRows = (clone $base)
            ->where(function (Builder $q): void {
                $q->whereNotNull('status')->where('status', '!=', '')
                    ->orWhere(function (Builder $inner): void {
                        $inner->whereNotNull('interest')->where('interest', '!=', '');
                    });
            })
            ->get(['status', 'interest']);

        $score = 0;
        if ($scoreRows->isNotEmpty()) {
            $sum = 0;
            foreach ($scoreRows as $row) {
                $sum += $this->rowScore((string) $row->status, (string) $row->interest);
            }
            $score = (int) max(0, min(100, round($sum / $scoreRows->count())));
        }

        return [
            'total' => $total,
            'answered' => $answered,
            'no_answer' => $noAnswer,
            'uncalled' => $uncalled,
            'interest_1' => $interest1,
            'interest_2' => $interest2,
            'interest_3' => $interest3,
            'appointment' => $appointment,
            'work_done' => $workDone,
            'today' => $today,
            'missed' => $missed,
            'score' => $score,
        ];
    }

    /**
     * @return array<int, array<string, int|float>>
     */
    public function statsByCampaignIds(array $campaignIds): array
    {
        $out = [];
        foreach ($campaignIds as $id) {
            $out[(string) $id] = $this->statsForCampaign($id);
        }

        return $out;
    }

    /**
     * @return array{today: array<int, array>, missed: array<int, array>}
     */
    public function alerts(Carbon|string|null $today = null, int $limit = 200, bool $includeGeneral = false, bool $openOnly = false): array
    {
        $today = $this->normalizeDate($today ?? now());
        $campaignMeta = Campaign::query()
            ->get(['id', 'name', 'active', 'ui_payload', 'note'])
            // «پیگیری کلی» در بخش مراکز دیده می‌شود، نه در هشدار کمپین‌ها.
            ->reject(fn (Campaign $campaign) => ! $includeGeneral && $campaign->note === FollowupCenters::GENERAL_MARKER)
            ->keyBy('id');

        $todayItems = [];
        foreach (
            CampaignLead::query()
                ->whereIn('campaign_id', $campaignMeta->keys())
                ->where('meaningful', true)
                ->where('follow_up_date', $today)
                ->where('appointment_registered', false)
                ->where(function (Builder $q): void {
                    $q->whereNull('status')
                        ->orWhereNotIn('status', ['پاسخ داد', 'اشتباه']);
                })
                ->orderBy('campaign_id')
                ->orderByDesc('sort_order')
                ->orderByDesc('id')
                ->limit($limit)
                ->get() as $lead
        ) {
            $campaign = $campaignMeta->get($lead->campaign_id);
            if (! $campaign || ! $this->isActiveCampaign($campaign)) {
                continue;
            }
            $todayItems[] = $this->alertItem($lead, $campaign);
        }

        $missedItems = [];
        foreach (
            CampaignLead::query()
                ->whereIn('campaign_id', $campaignMeta->keys())
                ->where('meaningful', true)
                ->whereNotNull('follow_up_date')
                ->where('follow_up_date', '!=', '')
                ->where('follow_up_date', '<', $today)
                ->where('appointment_registered', false)
                // پیگیریِ پاسخ‌گرفته، اشتباه یا بسته‌شده «انجام‌نشده» نیست و سرنخ نمی‌شود.
                ->when($openOnly, fn (Builder $q) => $q->whereNull('closed_at')->where(fn (Builder $inner) => $inner
                    ->whereNull('status')->orWhereNotIn('status', ['پاسخ داد', 'اشتباه'])))
                ->orderBy('follow_up_date')
                ->orderBy('campaign_id')
                ->limit($limit)
                ->get() as $lead
        ) {
            $campaign = $campaignMeta->get($lead->campaign_id);
            if (! $campaign || ! $this->isActiveCampaign($campaign)) {
                continue;
            }
            $missedItems[] = $this->alertItem($lead, $campaign);
        }

        return ['today' => $todayItems, 'missed' => $missedItems];
    }

    /**
     * @return array<int, array>
     */
    public function rowsForCampaign(int|string $campaignId): array
    {
        return CampaignLead::query()
            ->where('campaign_id', $campaignId)
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CampaignLead $lead) => $this->rowFromLead($lead))
            ->all();
    }

    public function ensureSyncedFromPayload(Campaign $campaign): void
    {
        $hasLeads = CampaignLead::query()->where('campaign_id', $campaign->getKey())->exists();
        if ($hasLeads) {
            return;
        }
        $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
        $rows = is_array($payload['rows'] ?? null) ? $payload['rows'] : [];
        if ($rows === []) {
            return;
        }
        $this->replaceAll($campaign, $rows);
    }

    /**
     * ui_payload.rows را با جدول همگام نگه می‌دارد تا گزارش‌های قدیمی نشکنند.
     */
    public function mirrorLeadsIntoPayload(Campaign $campaign): void
    {
        $rows = $this->rowsForCampaign($campaign->getKey());
        $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
        $payload['rows'] = $rows;
        $campaign->ui_payload = $payload;
        $campaign->save();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredQuery(int|string|null $campaignId, array $filters): Builder
    {
        $query = CampaignLead::query();
        if ($campaignId !== null && $campaignId !== '') {
            $query->where('campaign_id', $campaignId);
        }

        return $this->applyFilters($query, $filters);
    }

    /**
     * فیلترهای ستونی و جست‌وجوی جدول پیگیری (مشترک بین کمپین، مراکز و عدم پیگیری).
     *
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder->where('full_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('consultant', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhere('subsection_name', 'like', $like)
                    ->orWhere('payload->description', 'like', $like);
            });
        }

        foreach (['gender', 'consultant', 'source', 'status', 'interest', 'reason'] as $field) {
            $values = $this->stringList($filters[$field] ?? null);
            if ($values === []) {
                continue;
            }
            $query->whereIn($field, $values);
        }

        $subsections = $this->stringList($filters['subsection'] ?? null);
        if ($subsections !== []) {
            $tree = app(FollowupSectionTree::class);
            $query->where(function (Builder $builder) use ($subsections, $tree): void {
                foreach ($subsections as $value) {
                    if ($value === '__none__') {
                        $builder->orWhere(function (Builder $inner): void {
                            $inner->whereNull('subsection_id')
                                ->where(function (Builder $emptyName): void {
                                    $emptyName->whereNull('subsection_name')->orWhere('subsection_name', '');
                                });
                        });

                        continue;
                    }

                    if (preg_match('/^service:(\d+)$/', $value, $match)) {
                        $serviceId = (int) $match[1];
                        $builder->orWhere(function (Builder $inner) use ($serviceId): void {
                            $inner->where('payload->serviceId', $serviceId)
                                ->orWhere('payload->service_id', $serviceId);
                        });

                        continue;
                    }

                    $sectionId = null;
                    if (preg_match('/^section:(\d+)$/', $value, $match)) {
                        $sectionId = (int) $match[1];
                    } elseif (ctype_digit($value)) {
                        $sectionId = (int) $value;
                    }

                    if ($sectionId) {
                        $ids = $tree->descendantSectionIds($sectionId);
                        $builder->orWhere(function (Builder $inner) use ($ids, $sectionId): void {
                            $inner->whereIn('subsection_id', $ids);
                            foreach ($ids as $id) {
                                $inner->orWhereJsonContains('payload->sectionPathIds', $id);
                            }
                            $inner->orWhere('payload->rootSectionId', $sectionId);
                        });

                        continue;
                    }

                    // سازگاری با فیلتر قدیمی مبتنی بر نام برگ
                    $builder->orWhere('subsection_name', $value);
                }
            });
        }

        $contactFrom = $this->normalizeDate($filters['contact_date_from'] ?? null);
        $contactTo = $this->normalizeDate($filters['contact_date_to'] ?? null);
        if ($contactFrom) {
            $query->where('contact_date', '>=', $contactFrom);
        }
        if ($contactTo) {
            $query->where('contact_date', '<=', $contactTo);
        }

        $followFrom = $this->normalizeDate($filters['follow_up_date_from'] ?? null);
        $followTo = $this->normalizeDate($filters['follow_up_date_to'] ?? null);
        if ($followFrom) {
            $query->where('follow_up_date', '>=', $followFrom);
        }
        if ($followTo) {
            $query->where('follow_up_date', '<=', $followTo);
        }

        return $query;
    }

    private function todayQuery(int|string $campaignId): Builder
    {
        $today = $this->normalizeDate(now());

        return CampaignLead::query()
            ->where('campaign_id', $campaignId)
            ->where('meaningful', true)
            ->where('follow_up_date', $today)
            ->where('appointment_registered', false)
            ->where(function (Builder $q): void {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['پاسخ داد', 'اشتباه']);
            });
    }

    private function missedQuery(int|string $campaignId): Builder
    {
        $today = $this->normalizeDate(now());

        return CampaignLead::query()
            ->where('campaign_id', $campaignId)
            ->where('meaningful', true)
            ->whereNotNull('follow_up_date')
            ->where('follow_up_date', '!=', '')
            ->where('follow_up_date', '<', $today)
            ->where('appointment_registered', false);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function attributesFromRow(int|string $campaignId, array $row, int $sortOrder): array
    {
        $localId = (string) $row['_localId'];
        $status = trim((string) ($row['status'] ?? ''));
        $interest = $this->normalizeInterest($row['interest'] ?? null);
        $payload = $row;
        unset($payload['_localId']);

        $subsectionId = isset($row['subsectionId']) && $row['subsectionId'] !== '' && $row['subsectionId'] !== null
            ? (int) $row['subsectionId']
            : null;
        $pathIds = is_array($row['sectionPathIds'] ?? null)
            ? array_values(array_map('intval', $row['sectionPathIds']))
            : [];
        if ($subsectionId === null && $pathIds !== []) {
            $subsectionId = (int) end($pathIds);
        }

        $now = now();

        return [
            'campaign_id' => $campaignId,
            'local_id' => $localId,
            'sort_order' => $sortOrder,
            'full_name' => $this->nullableString($row['fullName'] ?? null),
            'phone' => $this->nullableString($row['phone'] ?? null),
            'gender' => $this->nullableString($row['gender'] ?? null),
            'consultant' => $this->nullableString($row['consultant'] ?? null),
            'source' => $this->nullableString($row['source'] ?? null),
            'status' => $status !== '' ? $status : null,
            'interest' => $interest !== '' ? $interest : null,
            'reason' => $this->nullableString($row['reason'] ?? null),
            'contact_date' => $this->normalizeDate($row['contactDate'] ?? null),
            'contact_time' => $this->nullableString($row['contactTime'] ?? null),
            'follow_up_date' => $this->normalizeDate($row['followUpDate'] ?? null),
            'subsection_id' => $subsectionId,
            'subsection_name' => $this->nullableString($row['subsectionName'] ?? null),
            'appointment_registered' => (bool) ($row['appointmentRegistered'] ?? false),
            'appointment_done' => $this->isAppointmentDone($row),
            'meaningful' => $this->isMeaningful($row),
            'payload' => $payload,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rowFromLead(CampaignLead $lead): array
    {
        $payload = is_array($lead->payload) ? $lead->payload : [];
        $row = array_merge($payload, [
            '_localId' => $lead->local_id,
            'fullName' => $lead->full_name ?? ($payload['fullName'] ?? ''),
            'phone' => $lead->phone ?? ($payload['phone'] ?? ''),
            'gender' => $lead->gender ?? ($payload['gender'] ?? ''),
            'consultant' => $lead->consultant ?? ($payload['consultant'] ?? ''),
            'source' => $lead->source ?? ($payload['source'] ?? ''),
            'status' => $lead->status ?? ($payload['status'] ?? ''),
            'interest' => $lead->interest ?? ($payload['interest'] ?? ''),
            'reason' => $lead->reason ?? ($payload['reason'] ?? ''),
            'contactDate' => $lead->contact_date ?? ($payload['contactDate'] ?? ''),
            'contactTime' => $lead->contact_time ?? ($payload['contactTime'] ?? ''),
            'followUpDate' => $lead->follow_up_date ?? ($payload['followUpDate'] ?? ''),
            'subsectionId' => $lead->subsection_id,
            'subsectionName' => $lead->subsection_name ?? ($payload['subsectionName'] ?? ''),
            'rootSectionId' => $payload['rootSectionId'] ?? null,
            'sectionPathIds' => is_array($payload['sectionPathIds'] ?? null) ? $payload['sectionPathIds'] : [],
            'sectionPath' => $payload['sectionPath'] ?? '',
            'serviceId' => $payload['serviceId'] ?? null,
            'serviceName' => $payload['serviceName'] ?? '',
            'appointmentRegistered' => (bool) $lead->appointment_registered,
        ]);

        return app(FollowupSectionTree::class)->enrichLeadRow(CampaignFollowupNotes::normalizeRow($row));
    }

    /**
     * @return array<string, mixed>
     */
    private function alertItem(CampaignLead $lead, Campaign $campaign): array
    {
        $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];

        return [
            '_localId' => $lead->local_id,
            'fullName' => $lead->full_name ?: '',
            'phone' => $lead->phone ?: '',
            'consultant' => $lead->consultant ?: '',
            'followUpDate' => $lead->follow_up_date ?: '',
            'status' => $lead->status ?: '',
            'campaignId' => $campaign->getKey(),
            'general' => $campaign->note === FollowupCenters::GENERAL_MARKER,
            'campaignTitle' => trim((string) ($payload['title'] ?? $campaign->name ?? '')),
        ];
    }

    public function isActiveCampaign(Campaign $campaign): bool
    {
        $payload = is_array($campaign->ui_payload) ? $campaign->ui_payload : [];
        $status = strtolower(trim((string) ($payload['campaignStatus'] ?? ($campaign->active ? 'active' : 'archived'))));

        return ! in_array($status, ['archived', 'archive', 'آرشیو', 'آرشیو شده', 'آرشیوشده'], true);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isMeaningful(array $row): bool
    {
        if (CampaignFollowupNotes::rowHasDescription($row)) {
            return true;
        }

        foreach (['fullName', 'phone', 'contactDate', 'followUpDate', 'gender', 'consultant', 'source', 'status', 'interest', 'reason'] as $key) {
            if (trim((string) ($row[$key] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isAppointmentDone(array $row): bool
    {
        $done = $row['appointmentDone'] ?? $row['appointment_done'] ?? $row['workDone'] ?? false;
        if (is_bool($done)) {
            return $done;
        }

        return in_array(strtolower(trim((string) $done)), ['1', 'true', 'yes', 'done', 'انجام شد'], true);
    }

    private function rowScore(string $status, string $interest): int
    {
        $score = 0;
        $status = trim($status);
        $interest = $this->normalizeInterest($interest);

        if ($status === 'پاسخ داد') {
            $score += 20;
        } elseif ($status === 'پیگیری') {
            $score += 10;
        } elseif ($status === 'اشتباه') {
            $score -= 5;
        }

        if ($interest === '1') {
            $score += 15;
        } elseif ($interest === '2') {
            $score += 35;
        } elseif ($interest === '3') {
            $score += 60;
        } elseif ($interest === 'ok') {
            $score += 80;
        }

        return $score;
    }

    private function normalizeInterest(mixed $value): string
    {
        $value = strtolower(trim((string) $value));
        if (in_array($value, ['ok', 'وقت', 'وقت داده شد'], true)) {
            return 'ok';
        }

        return $value;
    }

    public function normalizeDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return substr($value, 0, 10);
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * @return array<int, string>
     */
    private function stringList(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (! is_array($value)) {
            $value = [$value];
        }

        return array_values(array_filter(array_map(
            fn ($item) => trim((string) $item),
            $value
        ), fn ($item) => $item !== ''));
    }
}

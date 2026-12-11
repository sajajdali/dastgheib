<?php

namespace App\Services;

use App\Models\Channel;
use App\Models\Patient;
use App\Models\PatientImportLookup;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Tenant-scoped Excel import for پرونده / patients.
 *
 * Duplicate policy:
 * - Matching file_number → update non-empty mapped fields (counted as updated).
 * - Matching mobile on a different file_number → skip + report (duplicate_mobile).
 * - Otherwise → create.
 */
class PatientExcelImportService
{
    public const CHUNK_DEFAULT = 100;

    /** @var array<string, array{key: string, label: string, aliases: list<string>}> */
    public const TARGET_FIELDS = [
        'file_number' => [
            'key' => 'file_number',
            'label' => 'شماره پرونده',
            'aliases' => ['parvandecode', 'file_number', 'filenumber', 'شماره پرونده', 'کد پرونده'],
        ],
        'first_name' => [
            'key' => 'first_name',
            'label' => 'نام',
            'aliases' => ['fname', 'first_name', 'firstname', 'نام'],
        ],
        'last_name' => [
            'key' => 'last_name',
            'label' => 'نام خانوادگی',
            'aliases' => ['lname', 'last_name', 'lastname', 'نام خانوادگی', 'نام‌خانوادگی'],
        ],
        'phone' => [
            'key' => 'phone',
            'label' => 'موبایل',
            'aliases' => ['mobile', 'phone', 'موبایل', 'شماره موبایل', 'شماره تماس'],
        ],
        'second_phone' => [
            'key' => 'second_phone',
            'label' => 'تلفن',
            'aliases' => ['tel', 'telephone', 'second_phone', 'تلفن', 'تلفن ثابت'],
        ],
        'birth_date' => [
            'key' => 'birth_date',
            'label' => 'تاریخ تولد',
            'aliases' => ['burndate', 'birth_date', 'birthdate', 'تاریخ تولد'],
        ],
        'father_name' => [
            'key' => 'father_name',
            'label' => 'نام پدر',
            'aliases' => ['parent', 'father_name', 'fathername', 'نام پدر'],
        ],
        'gender' => [
            'key' => 'gender',
            'label' => 'جنسیت',
            'aliases' => ['gender', 'sex', 'جنسیت'],
        ],
        'source' => [
            'key' => 'source',
            'label' => 'نحوه آشنایی',
            'aliases' => ['ashnayi', 'source', 'how_heard', 'نحوه آشنایی', 'منبع'],
        ],
        'created_at' => [
            'key' => 'created_at',
            'label' => 'تاریخ تشکیل پرونده',
            'aliases' => ['datetashkil', 'created_at', 'file_date', 'تاریخ تشکیل', 'تاریخ تشکیل پرونده'],
        ],
        'notes' => [
            'key' => 'notes',
            'label' => 'توضیحات',
            'aliases' => ['description', 'notes', 'patient_history', 'توضیحات', 'یادداشت'],
        ],
        'national_id' => [
            'key' => 'national_id',
            'label' => 'کد ملی',
            'aliases' => ['mellicode', 'national_id', 'nationalid', 'کد ملی'],
        ],
        'address' => [
            'key' => 'address',
            'label' => 'آدرس',
            'aliases' => ['address', 'آدرس'],
        ],
        'city' => [
            'key' => 'city',
            'label' => 'شهر',
            'aliases' => ['city', 'شهر'],
        ],
        'marital_status' => [
            'key' => 'marital_status',
            'label' => 'وضعیت تأهل',
            'aliases' => ['taahol', 'marital_status', 'وضعیت تأهل', 'تاهل'],
        ],
        'marriage_date' => [
            'key' => 'marriage_date',
            'label' => 'تاریخ ازدواج',
            'aliases' => ['marrieddate', 'marriage_date', 'تاریخ ازدواج'],
        ],
    ];

    public function __construct(
        private readonly PatientFileService $patientFiles,
    ) {
    }

    public function targetFields(): array
    {
        return array_values(array_map(static fn (array $field) => [
            'key' => $field['key'],
            'label' => $field['label'],
        ], self::TARGET_FIELDS));
    }

    /**
     * Drop mappings whose Excel source column was marked «نمی‌خوام بیاد».
     *
     * @param  array<string, mixed>  $mapping
     * @param  list<mixed>  $skippedColumns
     * @return array<string, string|null>
     */
    public function applySkippedColumns(array $mapping, array $skippedColumns = []): array
    {
        $skipped = [];
        foreach ($skippedColumns as $column) {
            if (is_string($column) && trim($column) !== '') {
                $skipped[trim($column)] = true;
            }
        }

        $clean = [];
        foreach ($mapping as $target => $source) {
            if (! is_string($source) || trim($source) === '') {
                $clean[$target] = null;
                continue;
            }
            $source = trim($source);
            $clean[$target] = isset($skipped[$source]) ? null : $source;
        }

        return $clean;
    }

    public function analyze(UploadedFile $file): array
    {
        $importId = (string) Str::uuid();
        $dir = "patient-imports/{$importId}";
        Storage::disk('local')->makeDirectory($dir);
        $relativePath = $file->storeAs($dir, 'source.xlsx', 'local');
        $absolutePath = Storage::disk('local')->path($relativePath);

        $sheet = IOFactory::load($absolutePath)->getActiveSheet();
        $matrix = $sheet->toArray(null, true, true, false);
        if ($matrix === []) {
            throw new \InvalidArgumentException('فایل اکسل خالی است.');
        }

        $rawHeaders = array_map(fn ($value) => $this->cleanCell($value), $matrix[0] ?? []);
        $dataRows = array_slice($matrix, 1);
        $columnStats = $this->columnStats($rawHeaders, $dataRows);
        $headers = [];
        foreach ($rawHeaders as $index => $header) {
            $stat = $columnStats[$index] ?? ['non_empty' => 0, 'sample' => null];
            $isJunk = $header === '' || $this->isJunkHeader($header);
            $isEmptyColumn = ($stat['non_empty'] ?? 0) === 0;
            if ($isJunk || ($isEmptyColumn && ! $this->headerHasAlias($header))) {
                continue;
            }
            $headers[] = [
                'index' => $index,
                'name' => $header !== '' ? $header : ('ستون '.($index + 1)),
                'non_empty' => (int) ($stat['non_empty'] ?? 0),
                'sample' => $stat['sample'] ?? null,
            ];
        }

        $suggested = $this->suggestMapping($headers);
        $preview = [];
        foreach (array_slice($dataRows, 0, 5) as $row) {
            $preview[] = $this->rowAssoc($headers, is_array($row) ? $row : []);
        }

        $meta = [
            'import_id' => $importId,
            'path' => $relativePath,
            'headers' => $headers,
            'suggested_mapping' => $suggested,
            'total_rows' => count($dataRows),
            'original_name' => $file->getClientOriginalName(),
            'created_at' => now()->toIso8601String(),
        ];
        $this->putMeta($importId, $meta);

        return [
            'import_id' => $importId,
            'original_name' => $meta['original_name'],
            'total_rows' => $meta['total_rows'],
            'headers' => $headers,
            'suggested_mapping' => $suggested,
            'target_fields' => $this->targetFields(),
            'preview_rows' => $preview,
            'duplicate_policy' => $this->duplicatePolicyText(),
        ];
    }

    /**
     * Scan mapped values and return conflict groups the user must resolve
     * before execute (gender / how-heard / marital / dates).
     *
     * @param  array<string, string|null>  $mapping
     * @return array<string, mixed>
     */
    public function validateImport(string $importId, array $mapping): array
    {
        $meta = $this->getMeta($importId);
        if (! $meta) {
            throw new \InvalidArgumentException('نشست ایمپورت منقضی یا نامعتبر است. دوباره فایل را بارگذاری کنید.');
        }

        $absolutePath = Storage::disk('local')->path($meta['path']);
        $sheet = IOFactory::load($absolutePath)->getActiveSheet();
        $matrix = $sheet->toArray(null, true, true, false);
        $headers = $meta['headers'];
        $dataRows = array_slice($matrix, 1);
        $channelNames = $this->channelNameMap();
        $groups = [];

        foreach ($dataRows as $localIndex => $row) {
            $rowNumber = $localIndex + 2;
            $assoc = $this->rowAssoc($headers, is_array($row) ? $row : []);
            foreach ($this->detectRowIssues($assoc, $mapping, $channelNames) as $issue) {
                $key = $issue['field'].'::'.$issue['raw_value'];
                if (! isset($groups[$key])) {
                    $groups[$key] = [
                        'id' => $key,
                        'field' => $issue['field'],
                        'field_label' => self::TARGET_FIELDS[$issue['field']]['label'] ?? $issue['field'],
                        'raw_value' => $issue['raw_value'],
                        'reason' => $issue['reason'],
                        'message' => $issue['message'],
                        'row_count' => 0,
                        'sample_rows' => [],
                        'allowed_actions' => $issue['allowed_actions'],
                    ];
                }
                $groups[$key]['row_count']++;
                if (count($groups[$key]['sample_rows']) < 8) {
                    $groups[$key]['sample_rows'][] = $rowNumber;
                }
            }
        }

        usort($groups, static function (array $a, array $b): int {
            $fieldOrder = ['gender' => 1, 'source' => 2, 'marital_status' => 3, 'birth_date' => 4, 'marriage_date' => 5, 'created_at' => 6];
            $ao = $fieldOrder[$a['field']] ?? 99;
            $bo = $fieldOrder[$b['field']] ?? 99;
            if ($ao !== $bo) {
                return $ao <=> $bo;
            }

            return $b['row_count'] <=> $a['row_count'];
        });

        return [
            'import_id' => $importId,
            'total_rows' => count($dataRows),
            'issue_count' => count($groups),
            'affected_rows' => array_sum(array_map(static fn (array $g) => (int) $g['row_count'], $groups)),
            'issue_groups' => array_values($groups),
            'options' => [
                'gender' => ['زن', 'مرد'],
                'marital_status' => ['مجرد', 'متاهل'],
                'source' => array_values($channelNames),
            ],
        ];
    }

    public function execute(
        string $importId,
        array $mapping,
        int $offset = 0,
        int $limit = self::CHUNK_DEFAULT,
        array $resolutions = [],
    ): array {
        $meta = $this->getMeta($importId);
        if (! $meta) {
            throw new \InvalidArgumentException('نشست ایمپورت منقضی یا نامعتبر است. دوباره فایل را بارگذاری کنید.');
        }

        $limit = max(1, min(250, $limit));
        $offset = max(0, $offset);
        $absolutePath = Storage::disk('local')->path($meta['path']);
        $sheet = IOFactory::load($absolutePath)->getActiveSheet();
        $matrix = $sheet->toArray(null, true, true, false);
        $headers = $meta['headers'];
        $dataRows = array_slice($matrix, 1);
        $total = count($dataRows);
        $slice = array_slice($dataRows, $offset, $limit);

        $channelNames = $this->channelNameMap();
        $resolutionMap = $this->normalizeResolutions($resolutions);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = 0;
        $details = [];
        $ashnayiSeen = [];

        foreach ($slice as $localIndex => $row) {
            $rowNumber = $offset + $localIndex + 2; // Excel row (header=1)
            $assoc = $this->rowAssoc($headers, is_array($row) ? $row : []);
            try {
                $payload = $this->mapRow($assoc, $mapping, $channelNames, $ashnayiSeen, $resolutionMap);
                if ($payload === null) {
                    $skipped++;
                    $details[] = [
                        'row' => $rowNumber,
                        'status' => 'skipped',
                        'reason' => 'empty_row',
                        'message' => 'ردیف خالی بود',
                    ];
                    continue;
                }
                if (($payload['__skip_row'] ?? false) === true) {
                    $skipped++;
                    $details[] = [
                        'row' => $rowNumber,
                        'status' => 'skipped',
                        'reason' => $payload['__skip_reason'] ?? 'resolved_skip_row',
                        'message' => $payload['__skip_message'] ?? 'ردیف به‌خاطر مغایرت داده رد شد',
                    ];
                    continue;
                }
                unset($payload['__skip_row'], $payload['__skip_reason'], $payload['__skip_message']);

                $result = $this->upsertPatient($payload);
                if ($result['status'] === 'created') {
                    $created++;
                } elseif ($result['status'] === 'updated') {
                    $updated++;
                } else {
                    $skipped++;
                }
                $details[] = array_merge(['row' => $rowNumber], $result);
            } catch (\Throwable $e) {
                $errors++;
                $details[] = [
                    'row' => $rowNumber,
                    'status' => 'error',
                    'reason' => 'exception',
                    'message' => $e->getMessage(),
                ];
            }
        }

        $this->persistAshnayiLookups($ashnayiSeen);

        $processedThrough = $offset + count($slice);
        $done = $processedThrough >= $total;
        if ($done) {
            $this->forgetMeta($importId);
            // Keep file briefly for debugging; delete directory after success.
            Storage::disk('local')->deleteDirectory("patient-imports/{$importId}");
        }

        return [
            'import_id' => $importId,
            'offset' => $offset,
            'limit' => $limit,
            'processed' => count($slice),
            'processed_through' => $processedThrough,
            'total_rows' => $total,
            'done' => $done,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
            'details' => $details,
            'duplicate_policy' => $this->duplicatePolicyText(),
        ];
    }

    /** @return array<string, string> lowercased name => display name */
    private function channelNameMap(): array
    {
        return Channel::query()
            ->pluck('name')
            ->filter(fn ($name) => is_string($name) && trim($name) !== '')
            ->mapWithKeys(fn ($name) => [mb_strtolower(trim($name)) => trim($name)])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $resolutions
     * @return array<string, array{action: string, value?: string|null}>
     */
    private function normalizeResolutions(array $resolutions): array
    {
        $out = [];
        foreach ($resolutions as $key => $resolution) {
            if (! is_string($key) || $key === '' || ! is_array($resolution)) {
                continue;
            }
            $action = (string) ($resolution['action'] ?? '');
            if (! in_array($action, ['map', 'blank', 'skip_rows'], true)) {
                continue;
            }
            $entry = ['action' => $action];
            if ($action === 'map') {
                $value = trim((string) ($resolution['value'] ?? ''));
                if ($value === '') {
                    continue;
                }
                $entry['value'] = $value;
            }
            $out[$key] = $entry;
        }

        return $out;
    }

    public function duplicatePolicyText(): string
    {
        return 'اگر شماره پرونده از قبل باشد، همان پرونده به‌روزرسانی می‌شود. '
            .'اگر فقط موبایل تکراری باشد (با شماره پرونده متفاوت)، ردیف رد و در گزارش ثبت می‌شود.';
    }

    private function putMeta(string $importId, array $meta): void
    {
        Storage::disk('local')->put(
            "patient-imports/{$importId}/meta.json",
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    private function getMeta(string $importId): ?array
    {
        $path = "patient-imports/{$importId}/meta.json";
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }
        $decoded = json_decode((string) Storage::disk('local')->get($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function forgetMeta(string $importId): void
    {
        // Session lives on disk next to the uploaded workbook; cleaned up when import completes.
    }

    /**
     * @param  list<array{index:int,name:string}>  $headers
     * @param  list<mixed>  $row
     * @return array<string, mixed>
     */
    private function rowAssoc(array $headers, array $row): array
    {
        $assoc = [];
        foreach ($headers as $header) {
            $index = (int) $header['index'];
            $assoc[$header['name']] = $this->cleanCell($row[$index] ?? null);
        }

        return $assoc;
    }

    /**
     * @param  list<string|null>  $headers
     * @param  list<list<mixed>>  $rows
     * @return array<int, array{non_empty:int, sample:?string}>
     */
    private function columnStats(array $headers, array $rows): array
    {
        $stats = [];
        foreach (array_keys($headers) as $index) {
            $stats[$index] = ['non_empty' => 0, 'sample' => null];
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($headers as $index => $_header) {
                $value = $this->cleanCell($row[$index] ?? null);
                if ($value === '') {
                    continue;
                }
                $stats[$index]['non_empty']++;
                if ($stats[$index]['sample'] === null) {
                    $stats[$index]['sample'] = mb_substr($value, 0, 40);
                }
            }
        }

        return $stats;
    }

    private function isJunkHeader(string $header): bool
    {
        $normalized = $this->normalizeHeader($header);

        return in_array($normalized, [
            'null', 'nan', 'n/a', '#n/a', 'undefined',
        ], true);
    }

    private function headerHasAlias(string $header): bool
    {
        $normalized = $this->normalizeHeader($header);
        foreach (self::TARGET_FIELDS as $field) {
            if (in_array($normalized, $field['aliases'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{index:int,name:string}>  $headers
     * @return array<string, string|null> target_key => source header name
     */
    private function suggestMapping(array $headers): array
    {
        $mapping = [];
        foreach (self::TARGET_FIELDS as $key => $field) {
            $mapping[$key] = null;
            foreach ($headers as $header) {
                if (in_array($this->normalizeHeader($header['name']), $field['aliases'], true)) {
                    $mapping[$key] = $header['name'];
                    break;
                }
            }
        }

        // Prefer MelliCode over National_Id when both exist (sample export has both).
        foreach ($headers as $header) {
            if ($this->normalizeHeader($header['name']) === 'mellicode' && ($header['non_empty'] ?? 0) > 0) {
                $mapping['national_id'] = $header['name'];
                break;
            }
        }

        return $mapping;
    }

    private function normalizeHeader(string $header): string
    {
        $value = mb_strtolower(trim($this->patientFiles->normalizeDigits($header)));
        $value = preg_replace('/\s+/u', '', $value) ?? $value;
        $value = str_replace(['_', '-', '‌'], '', $value);

        return $value;
    }

    private function cleanCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) || is_int($value)) {
            if (is_float($value) && floor($value) == $value) {
                return (string) (int) $value;
            }

            return trim((string) $value);
        }
        $text = trim((string) $value);
        if ($text === '' || strcasecmp($text, 'NULL') === 0 || strcasecmp($text, 'null') === 0) {
            return '';
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $assoc
     * @param  array<string, string|null>  $mapping
     * @param  array<string, string>  $channelNames
     * @return list<array{field:string, raw_value:string, reason:string, message:string, allowed_actions:list<string>}>
     */
    private function detectRowIssues(array $assoc, array $mapping, array $channelNames): array
    {
        $get = function (string $target) use ($assoc, $mapping): string {
            $header = $mapping[$target] ?? null;
            if (! is_string($header) || $header === '') {
                return '';
            }

            return $this->cleanCell($assoc[$header] ?? '');
        };

        $issues = [];
        $enumActions = ['map', 'blank', 'skip_rows'];
        $dateActions = ['blank', 'skip_rows'];

        $genderRaw = $get('gender');
        if ($genderRaw !== '' && $this->genderNeedsResolution($genderRaw)) {
            $isCode = $this->isNumericGenderCode($genderRaw);
            $issues[] = [
                'field' => 'gender',
                'raw_value' => $genderRaw,
                'reason' => $isCode ? 'numeric_gender_code' : 'invalid_gender',
                'message' => $isCode
                    ? 'کد عددی جنسیت است؛ مشخص کنید معادل زن است یا مرد (مثلاً ۱=مرد، ۲=زن)'
                    : 'جنسیت با گزینه‌های کلینیک (زن / مرد) هم‌خوان نیست',
                'allowed_actions' => $enumActions,
            ];
        }

        $sourceRaw = $get('source');
        if ($sourceRaw !== '' && $sourceRaw !== '0' && ! $this->sourceMatchesClinic($sourceRaw, $channelNames)) {
            $issues[] = [
                'field' => 'source',
                'raw_value' => $sourceRaw,
                'reason' => 'unknown_source',
                'message' => 'این نحوه آشنایی در کلینیک تعریف نشده',
                'allowed_actions' => $enumActions,
            ];
        }

        $maritalRaw = $get('marital_status');
        if ($maritalRaw !== '' && $this->normalizeMarital($maritalRaw) === null) {
            $issues[] = [
                'field' => 'marital_status',
                'raw_value' => $maritalRaw,
                'reason' => 'invalid_marital_status',
                'message' => 'وضعیت تأهل با گزینه‌های کلینیک (مجرد / متاهل) هم‌خوان نیست',
                'allowed_actions' => $enumActions,
            ];
        }

        $birthRaw = $get('birth_date');
        if ($birthRaw !== '' && $this->normalizeOptionalDate($birthRaw) === null) {
            $issues[] = [
                'field' => 'birth_date',
                'raw_value' => $birthRaw,
                'reason' => 'invalid_birth_date',
                'message' => 'تاریخ تولد نامعتبر است یا قابل تبدیل شمسی→میلادی نیست',
                'allowed_actions' => $dateActions,
            ];
        }

        $marriageRaw = $get('marriage_date');
        if ($marriageRaw !== '' && $this->normalizeOptionalDate($marriageRaw) === null) {
            $issues[] = [
                'field' => 'marriage_date',
                'raw_value' => $marriageRaw,
                'reason' => 'invalid_marriage_date',
                'message' => 'تاریخ ازدواج نامعتبر است یا قابل تبدیل شمسی→میلادی نیست',
                'allowed_actions' => $dateActions,
            ];
        }

        $createdRaw = $get('created_at');
        if ($createdRaw !== '' && $this->normalizeCreatedAt($createdRaw) === null) {
            $issues[] = [
                'field' => 'created_at',
                'raw_value' => $createdRaw,
                'reason' => 'invalid_created_at',
                'message' => 'تاریخ تشکیل پرونده نامعتبر است یا قابل تبدیل شمسی→میلادی نیست',
                'allowed_actions' => $dateActions,
            ];
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $assoc
     * @param  array<string, string|null>  $mapping
     * @param  array<string, string>  $channelNames
     * @param  array<string, int>  $ashnayiSeen
     * @param  array<string, array{action: string, value?: string|null}>  $resolutions
     */
    private function mapRow(
        array $assoc,
        array $mapping,
        array $channelNames,
        array &$ashnayiSeen,
        array $resolutions = [],
    ): ?array {
        $get = function (string $target) use ($assoc, $mapping): string {
            $header = $mapping[$target] ?? null;
            if (! is_string($header) || $header === '') {
                return '';
            }

            return $this->cleanCell($assoc[$header] ?? '');
        };

        $firstName = $get('first_name');
        $lastName = $get('last_name');
        $fileNumber = $this->normalizeFileNumber($get('file_number'));
        $phone = $this->normalizeMobile($get('phone'));
        $secondPhone = $this->normalizePhoneLoose($get('second_phone'));
        $fatherName = $get('father_name');
        $notes = $get('notes');
        $nationalId = $this->patientFiles->normalizeDigits($get('national_id'));
        $address = $get('address');
        $city = $get('city');

        $meaningful = $firstName !== '' || $lastName !== '' || $fileNumber !== '' || $phone !== ''
            || $nationalId !== '' || $notes !== '' || $fatherName !== '';
        if (! $meaningful) {
            return null;
        }

        $skipRow = static function (string $reason, string $message): array {
            return [
                '__skip_row' => true,
                '__skip_reason' => $reason,
                '__skip_message' => $message,
            ];
        };

        $genderRaw = $get('gender');
        $gender = $this->normalizeGenderLabel($genderRaw);
        if ($genderRaw !== '' && $this->genderNeedsResolution($genderRaw)) {
            $resolved = $this->applyResolution($resolutions, 'gender', $genderRaw, ['زن', 'مرد']);
            if ($resolved['action'] === 'skip_rows') {
                return $skipRow('resolved_skip_row', 'ردیف به‌خاطر جنسیت نامعتبر رد شد');
            }
            if ($resolved['action'] === 'map') {
                $gender = $resolved['value'];
            } else {
                $gender = null; // blank — never store raw numeric/unknown gender
            }
        }

        $sourceRaw = $get('source');
        $source = null;
        if ($sourceRaw !== '' && $sourceRaw !== '0') {
            if ($this->sourceMatchesClinic($sourceRaw, $channelNames)) {
                $source = $this->resolveSource($sourceRaw, $channelNames, $ashnayiSeen);
            } else {
                $resolved = $this->applyResolution($resolutions, 'source', $sourceRaw, array_values($channelNames));
                if ($resolved['action'] === 'skip_rows') {
                    return $skipRow('resolved_skip_row', 'ردیف به‌خاطر نحوه آشنایی ناشناس رد شد');
                }
                if ($resolved['action'] === 'map') {
                    $source = $resolved['value'];
                    if (preg_match('/^\d+$/', $this->patientFiles->normalizeDigits($sourceRaw))) {
                        $code = $this->patientFiles->normalizeDigits($sourceRaw);
                        $ashnayiSeen[$code] = ($ashnayiSeen[$code] ?? 0) + 1;
                        $this->rememberAshnayiMapping($code, $source);
                    }
                } else {
                    $source = null; // blank — do not store unknown Ashnayi codes
                    if (preg_match('/^\d+$/', $this->patientFiles->normalizeDigits($sourceRaw))) {
                        $code = $this->patientFiles->normalizeDigits($sourceRaw);
                        $ashnayiSeen[$code] = ($ashnayiSeen[$code] ?? 0) + 1;
                    }
                }
            }
        }

        $maritalRaw = $get('marital_status');
        $marital = $this->normalizeMarital($maritalRaw);
        if ($maritalRaw !== '' && $marital === null) {
            $resolved = $this->applyResolution($resolutions, 'marital_status', $maritalRaw, ['مجرد', 'متاهل']);
            if ($resolved['action'] === 'skip_rows') {
                return $skipRow('resolved_skip_row', 'ردیف به‌خاطر وضعیت تأهل نامعتبر رد شد');
            }
            if ($resolved['action'] === 'map') {
                $marital = $resolved['value'];
            } else {
                $marital = null;
            }
        }

        $birthRaw = $get('birth_date');
        $birthDate = $birthRaw === '' ? null : $this->normalizeOptionalDate($birthRaw);
        if ($birthRaw !== '' && $birthDate === null) {
            $resolved = $this->applyResolution($resolutions, 'birth_date', $birthRaw);
            if ($resolved['action'] === 'skip_rows') {
                return $skipRow('resolved_skip_row', 'ردیف به‌خاطر تاریخ تولد نامعتبر رد شد');
            }
            $birthDate = null;
        }

        $marriageRaw = $get('marriage_date');
        $marriageDate = $marriageRaw === '' ? null : $this->normalizeOptionalDate($marriageRaw);
        if ($marriageRaw !== '' && $marriageDate === null) {
            $resolved = $this->applyResolution($resolutions, 'marriage_date', $marriageRaw);
            if ($resolved['action'] === 'skip_rows') {
                return $skipRow('resolved_skip_row', 'ردیف به‌خاطر تاریخ ازدواج نامعتبر رد شد');
            }
            $marriageDate = null;
        }

        $createdRaw = $get('created_at');
        $createdAt = $createdRaw === '' ? null : $this->normalizeCreatedAt($createdRaw);
        if ($createdRaw !== '' && $createdAt === null) {
            $resolved = $this->applyResolution($resolutions, 'created_at', $createdRaw);
            if ($resolved['action'] === 'skip_rows') {
                return $skipRow('resolved_skip_row', 'ردیف به‌خاطر تاریخ تشکیل پرونده نامعتبر رد شد');
            }
            $createdAt = null;
        }

        return [
            'first_name' => $firstName !== '' ? $firstName : null,
            'last_name' => $lastName !== '' ? $lastName : null,
            'file_number' => $fileNumber !== '' ? $fileNumber : null,
            'phone' => $phone !== '' ? $phone : null,
            'second_phone' => $secondPhone !== '' ? $secondPhone : null,
            'birth_date' => $birthDate,
            'father_name' => $fatherName !== '' ? $fatherName : null,
            'gender' => $gender,
            'source' => $source,
            'patient_history' => $notes !== '' ? $notes : null,
            'national_id' => $nationalId !== '' ? $nationalId : null,
            'address' => $address !== '' ? $address : null,
            'city' => $city !== '' ? $city : null,
            'marital_status' => $marital,
            'marriage_date' => $marriageDate,
            'created_at' => $createdAt,
        ];
    }

    /**
     * @param  array<string, array{action: string, value?: string|null}>  $resolutions
     * @param  list<string>  $allowedValues
     * @return array{action: string, value?: string|null}
     */
    private function applyResolution(array $resolutions, string $field, string $rawValue, array $allowedValues = []): array
    {
        $key = $field.'::'.$rawValue;
        $resolution = $resolutions[$key] ?? null;
        if (! is_array($resolution)) {
            // Unresolved conflict: never import the raw invalid value.
            return ['action' => 'blank'];
        }
        $action = (string) ($resolution['action'] ?? 'blank');
        if ($action === 'map') {
            $value = trim((string) ($resolution['value'] ?? ''));
            if ($value === '' || ($allowedValues !== [] && ! in_array($value, $allowedValues, true))) {
                return ['action' => 'blank'];
            }

            return ['action' => 'map', 'value' => $value];
        }
        if ($action === 'skip_rows') {
            return ['action' => 'skip_rows'];
        }

        return ['action' => 'blank'];
    }

    /** @param  array<string, string>  $channelNames */
    private function sourceMatchesClinic(string $raw, array $channelNames): bool
    {
        $value = trim($raw);
        if ($value === '' || $value === '0') {
            return true;
        }
        if (isset($channelNames[mb_strtolower($value)])) {
            return true;
        }
        if (preg_match('/^\d+$/', $this->patientFiles->normalizeDigits($value))) {
            $code = $this->patientFiles->normalizeDigits($value);
            if (Schema::hasTable('patient_import_lookups')) {
                $lookup = PatientImportLookup::query()
                    ->where('kind', 'ashnayi')
                    ->where('code', $code)
                    ->first();
                if ($lookup && ($lookup->channel_name || $lookup->label)) {
                    $mapped = trim((string) ($lookup->channel_name ?: $lookup->label));
                    if ($mapped !== '' && isset($channelNames[mb_strtolower($mapped)])) {
                        return true;
                    }
                }
            }

            return false;
        }

        return false;
    }

    private function rememberAshnayiMapping(string $code, string $channelName): void
    {
        if (! Schema::hasTable('patient_import_lookups')) {
            return;
        }
        $row = PatientImportLookup::query()->firstOrNew([
            'kind' => 'ashnayi',
            'code' => $code,
        ]);
        $row->channel_name = $channelName;
        $row->label = $channelName;
        $row->save();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status:string, reason?:string, message:string, patient_id?:int, file_number?:?string, phone?:?string}
     */
    private function upsertPatient(array $payload): array
    {
        $fileNumber = $payload['file_number'] ?? null;
        $phone = $payload['phone'] ?? null;
        $createdAt = $payload['created_at'] ?? null;
        unset($payload['created_at']);

        $byFile = $fileNumber
            ? Patient::withTrashed()->whereRaw(
                $this->patientFiles->normalizedDigitColumn('file_number').' = ?',
                [$this->patientFiles->normalizeDigits($fileNumber)]
            )->first()
            : null;

        if ($byFile) {
            if ($byFile->trashed()) {
                $byFile->restore();
            }
            if ($phone) {
                $phoneOwner = Patient::withTrashed()
                    ->whereRaw($this->patientFiles->normalizedDigitColumn('phone').' = ?', [$this->patientFiles->normalizeDigits($phone)])
                    ->where('id', '!=', $byFile->id)
                    ->first();
                if ($phoneOwner) {
                    return [
                        'status' => 'skipped',
                        'reason' => 'duplicate_mobile',
                        'message' => 'موبایل متعلق به پرونده دیگری است؛ به‌روزرسانی انجام نشد',
                        'patient_id' => (int) $byFile->id,
                        'file_number' => $byFile->file_number,
                        'phone' => $phone,
                    ];
                }
            }
            $updates = $this->nonEmptyUpdates($payload, $byFile);
            if ($updates !== []) {
                $byFile->fill($updates);
            }
            if ($createdAt) {
                $byFile->created_at = $createdAt;
            }
            $byFile->save();

            return [
                'status' => 'updated',
                'message' => 'پرونده موجود به‌روزرسانی شد',
                'patient_id' => (int) $byFile->id,
                'file_number' => $byFile->file_number,
                'phone' => $byFile->phone,
            ];
        }

        if ($phone) {
            $byPhone = Patient::withTrashed()
                ->whereRaw($this->patientFiles->normalizedDigitColumn('phone').' = ?', [$this->patientFiles->normalizeDigits($phone)])
                ->first();
            if ($byPhone) {
                return [
                    'status' => 'skipped',
                    'reason' => 'duplicate_mobile',
                    'message' => 'موبایل تکراری است؛ ردیف رد شد',
                    'patient_id' => (int) $byPhone->id,
                    'file_number' => $byPhone->file_number,
                    'phone' => $phone,
                ];
            }
        }

        $createData = array_filter(
            $payload,
            static fn ($value) => $value !== null && $value !== '',
        );
        $createData['customer_level'] = $createData['customer_level'] ?? 'silver';
        $requested = (string) ($createData['file_number'] ?? '');
        unset($createData['file_number']);

        $patient = $this->patientFiles->createPatientWithFileNumber($createData, $requested);
        if ($createdAt) {
            $patient->created_at = $createdAt;
            $patient->save();
        }

        return [
            'status' => 'created',
            'message' => 'پرونده جدید ساخته شد',
            'patient_id' => (int) $patient->id,
            'file_number' => $patient->file_number,
            'phone' => $patient->phone,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function nonEmptyUpdates(array $payload, Patient $patient): array
    {
        $updates = [];
        foreach ($payload as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if ($key === 'file_number') {
                continue;
            }
            $current = $patient->{$key} ?? null;
            if ($current === null || trim((string) $current) === '' || (string) $current !== (string) $value) {
                $updates[$key] = $value;
            }
        }

        return $updates;
    }

    private function normalizeMobile(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $this->patientFiles->normalizeDigits($value)) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    private function normalizePhoneLoose(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $this->patientFiles->normalizeDigits($value)) ?? '';

        return $digits;
    }

    private function normalizeFileNumber(string $value): string
    {
        return $this->patientFiles->normalizeDigits($value);
    }

    /**
     * Auto-map only clear string labels. Numeric codes (0/1/2/20/21/…)
     * must be resolved in the مغایرت‌ها step — never silently mapped.
     */
    private function normalizeGenderLabel(string $value): ?string
    {
        $raw = trim($value);
        if ($raw === '') {
            return null;
        }
        if ($this->isNumericGenderCode($raw)) {
            return null;
        }
        $digitsNormalized = trim($this->patientFiles->normalizeDigits($raw));
        $lower = mb_strtolower($digitsNormalized);
        if ($raw === 'مرد' || $digitsNormalized === 'مرد' || in_array($lower, ['male', 'm', 'man'], true)) {
            return 'مرد';
        }
        if ($raw === 'زن' || $digitsNormalized === 'زن' || in_array($lower, ['female', 'f', 'woman'], true)) {
            return 'زن';
        }

        return null;
    }

    private function isNumericGenderCode(string $value): bool
    {
        $digits = $this->patientFiles->normalizeDigits(trim($value));

        return $digits !== '' && preg_match('/^\d+$/', $digits) === 1;
    }

    private function genderNeedsResolution(string $value): bool
    {
        if (trim($value) === '') {
            return false;
        }

        return $this->normalizeGenderLabel($value) === null;
    }

    private function normalizeMarital(string $value): ?string
    {
        $raw = trim($value);
        if ($raw === '') {
            return null;
        }
        $lower = mb_strtolower($this->patientFiles->normalizeDigits($raw));
        if (in_array($raw, ['مجرد', '1'], true) || str_contains($lower, 'single')) {
            return 'مجرد';
        }
        if (in_array($raw, ['متاهل', 'متأهل', '2'], true) || str_contains($lower, 'married')) {
            return 'متاهل';
        }

        return null;
    }

    /**
     * Birth / marriage / file-created dates → Gregorian Y-m-d.
     * Accepts Jalali or Gregorian with Persian digits and these layouts:
     * Y/M/D, Y-M-D (year first), M/D/Y, M-D-Y (year last).
     */
    private function parseImportDateToGregorian(string $value): ?string
    {
        $raw = trim($value);
        if ($raw === '') {
            return null;
        }
        try {
            if (is_numeric($raw)) {
                return ExcelDate::excelToDateTimeObject((float) $raw)->format('Y-m-d');
            }

            $normalized = $this->patientFiles->normalizeDigits($raw);
            $normalized = str_replace(['.', '٫', '،', '\\'], ['-', '-', '-', '-'], $normalized);
            $normalized = str_replace('/', '-', $normalized);
            $normalized = preg_replace('/\s+/u', '', $normalized) ?? $normalized;
            $normalized = preg_replace('/-+/', '-', trim($normalized, '-')) ?? $normalized;

            if (! preg_match('/^(\d{1,4})-(\d{1,2})-(\d{1,4})$/', $normalized, $parts)) {
                return $this->patientFiles->normalizeBirthDateForStorage($raw);
            }

            $first = (int) $parts[1];
            $second = (int) $parts[2];
            $third = (int) $parts[3];
            $firstLen = strlen($parts[1]);
            $thirdLen = strlen($parts[3]);

            // Prefer YMD when year is first; when year is last treat as MDY.
            if ($firstLen === 4 || $first >= 1000) {
                [$year, $month, $day] = [$first, $second, $third];
            } elseif ($thirdLen === 4 || $third >= 1000) {
                [$month, $day, $year] = [$first, $second, $third];
            } elseif ($first > 31) {
                [$year, $month, $day] = [$first, $second, $third];
            } elseif ($third > 31) {
                [$month, $day, $year] = [$first, $second, $third];
            } else {
                [$year, $month, $day] = [$first, $second, $third];
            }

            $ymd = sprintf('%04d-%02d-%02d', $year, $month, $day);

            return $this->patientFiles->normalizeBirthDateForStorage($ymd);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeOptionalDate(string $value): ?string
    {
        return $this->parseImportDateToGregorian($value);
    }

    private function normalizeCreatedAt(string $value): ?Carbon
    {
        $gregorian = $this->parseImportDateToGregorian($value);
        if ($gregorian === null) {
            return null;
        }
        try {
            return Carbon::parse($gregorian, 'Asia/Tehran')->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, string>  $channelNames
     * @param  array<string, int>  $ashnayiSeen
     */
    private function resolveSource(string $raw, array $channelNames, array &$ashnayiSeen): ?string
    {
        $value = trim($raw);
        if ($value === '' || $value === '0') {
            return null;
        }

        $lower = mb_strtolower($value);
        if (isset($channelNames[$lower])) {
            return $channelNames[$lower];
        }

        // Numeric Parvande Ashnayi codes → lookup table / raw store.
        if (preg_match('/^\d+$/', $this->patientFiles->normalizeDigits($value))) {
            $code = $this->patientFiles->normalizeDigits($value);
            $ashnayiSeen[$code] = ($ashnayiSeen[$code] ?? 0) + 1;
            if (Schema::hasTable('patient_import_lookups')) {
                $lookup = PatientImportLookup::query()
                    ->where('kind', 'ashnayi')
                    ->where('code', $code)
                    ->first();
                if ($lookup) {
                    if ($lookup->channel_name) {
                        return $lookup->channel_name;
                    }
                    if ($lookup->label) {
                        return $lookup->label;
                    }
                }
            }

            return $code;
        }

        return $value;
    }

    /**
     * @param  array<string, int>  $ashnayiSeen
     */
    private function persistAshnayiLookups(array $ashnayiSeen): void
    {
        if ($ashnayiSeen === [] || ! Schema::hasTable('patient_import_lookups')) {
            return;
        }

        foreach ($ashnayiSeen as $code => $count) {
            $row = PatientImportLookup::query()->firstOrNew([
                'kind' => 'ashnayi',
                'code' => (string) $code,
            ]);
            $row->seen_count = (int) $row->seen_count + (int) $count;
            $row->save();
        }
    }
}

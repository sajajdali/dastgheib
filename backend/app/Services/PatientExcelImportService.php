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

    public function execute(string $importId, array $mapping, int $offset = 0, int $limit = self::CHUNK_DEFAULT): array
    {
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

        $channelNames = Channel::query()
            ->pluck('name')
            ->filter(fn ($name) => is_string($name) && trim($name) !== '')
            ->mapWithKeys(fn ($name) => [mb_strtolower(trim($name)) => trim($name)])
            ->all();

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
                $payload = $this->mapRow($assoc, $mapping, $channelNames, $ashnayiSeen);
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
     * @param  array<string, int>  $ashnayiSeen
     */
    private function mapRow(array $assoc, array $mapping, array $channelNames, array &$ashnayiSeen): ?array
    {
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
        $birthDate = $this->normalizeOptionalDate($get('birth_date'));
        $fatherName = $get('father_name');
        $gender = $this->normalizeGender($get('gender'));
        $sourceRaw = $get('source');
        $notes = $get('notes');
        $nationalId = $this->patientFiles->normalizeDigits($get('national_id'));
        $address = $get('address');
        $city = $get('city');
        $marital = $this->normalizeMarital($get('marital_status'));
        $marriageDate = $this->normalizeOptionalJalaliDate($get('marriage_date'));
        $createdAt = $this->normalizeCreatedAt($get('created_at'));

        $source = $this->resolveSource($sourceRaw, $channelNames, $ashnayiSeen);

        $meaningful = $firstName !== '' || $lastName !== '' || $fileNumber !== '' || $phone !== ''
            || $nationalId !== '' || $notes !== '' || $fatherName !== '';
        if (! $meaningful) {
            return null;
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

    private function normalizeGender(string $value): ?string
    {
        $raw = trim($this->patientFiles->normalizeDigits($value));
        if ($raw === '') {
            return null;
        }
        $lower = mb_strtolower($raw);
        if (in_array($raw, ['20', 'مرد'], true) || in_array($lower, ['male', 'm', 'man'], true)) {
            return 'مرد';
        }
        if (in_array($raw, ['21', 'زن'], true) || in_array($lower, ['female', 'f', 'woman'], true)) {
            return 'زن';
        }

        return null;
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

    private function normalizeOptionalDate(string $value): ?string
    {
        $raw = trim($value);
        if ($raw === '') {
            return null;
        }
        try {
            if (is_numeric($raw)) {
                $dt = ExcelDate::excelToDateTimeObject((float) $raw);

                return $dt->format('Y-m-d');
            }

            return $this->patientFiles->normalizeBirthDateForStorage($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeOptionalJalaliDate(string $value): ?string
    {
        $raw = str_replace('/', '-', $this->patientFiles->normalizeDigits(trim($value)));
        if ($raw === '' || ! preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $raw)) {
            return null;
        }

        return $raw;
    }

    private function normalizeCreatedAt(string $value): ?Carbon
    {
        $raw = trim($value);
        if ($raw === '') {
            return null;
        }
        try {
            if (is_numeric($raw)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $raw));
            }
            $gregorian = $this->patientFiles->normalizeBirthDateForStorage($raw);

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

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HumanResourceController;
use App\Models\InventorySection;
use App\Models\Patient;
use App\Models\PatientMedia;
use App\Models\PatientMediaFolder;
use App\Services\PatientImageOptimizer;
use App\Services\PatientPhotoSettings;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientMediaController extends Controller
{
    public function __construct(
        private readonly PatientPhotoSettings $photoSettings,
        private readonly PatientImageOptimizer $imageOptimizer,
    ) {}

    // ترتیب زوایا از نیم‌رخ راست تا نیم‌رخ چپ؛ زیبایار هم برای چرخش قبل/بعد از همین ترتیب استفاده می‌کند.
    public const PHOTO_ANGLES = [
        'right_profile' => ['label' => 'نیم‌رخ راست', 'degrees' => 90],
        'right_three_quarter_60' => ['label' => 'سه‌رخ اول راست', 'degrees' => 60],
        'right_three_quarter_30' => ['label' => 'سه‌رخ دوم راست', 'degrees' => 30],
        'front' => ['label' => 'تمام‌رخ', 'degrees' => 0],
        'left_three_quarter_30' => ['label' => 'سه‌رخ اول چپ', 'degrees' => 30],
        'left_three_quarter_60' => ['label' => 'سه‌رخ دوم چپ', 'degrees' => 60],
        'left_profile' => ['label' => 'نیم‌رخ چپ', 'degrees' => 90],
        'other' => ['label' => 'سایر', 'degrees' => 0],
        'body_shape' => ['label' => 'شیپ بدن', 'degrees' => 0],
    ];

    public function index(Request $request, Patient $patient)
    {
        $folderId = $request->query('folder_id');
        $showAll = $request->boolean('all');

        $mediaQuery = PatientMedia::query()
            ->with('uploader:id,name')
            ->where('patient_id', $patient->id)
            ->latest();

        if (! $showAll) {
            $mediaQuery->where('folder_id', $folderId);
        }

        // محدودیت رضایت/برترین‌های نقش؛ فایل‌های غیرتصویری (مثلاً PDF) مشمول نیستند.
        if (\App\Support\PhotoAccess::restricted($request->user())) {
            $mediaQuery->where(fn ($q) => \App\Support\PhotoAccess::scope(
                $q->where('media_type', 'image'), $request->user()
            )->orWhere('media_type', '!=', 'image'));
        }

        $media = $mediaQuery->get()->map(function (PatientMedia $item) use ($patient) {
            $item->folder_path = $this->folderPath($patient, $item->folder_id);
            $item->uploaded_by_name = $item->uploader?->name;
            return $item;
        });

        $folders = PatientMediaFolder::query()
            ->where('patient_id', $patient->id)
            ->where('parent_id', $folderId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if (! $folderId) {
            $folders = $folders
                ->sortByDesc(fn (PatientMediaFolder $folder) => $this->normalizeJalaliDate($folder->folder_date ?: $folder->name))
                ->values();
        }

        $folders = $this->addConsentWarnings($patient, $folders);

        return response()->json([
            'patient' => $patient->only(['id', 'first_name', 'last_name', 'file_number']),
            'current_folder_id' => $folderId ? (int) $folderId : null,
            'all' => $showAll,
            'breadcrumbs' => $this->breadcrumbs($patient, $folderId),
            'folders' => $folders,
            'media' => $media,
            'shared_upload_metadata' => $this->sharedUploadMetadata($patient, $folderId),
            'sections' => $this->mediaSections(),
            'service_groups' => $this->serviceGroups(),
            'photo_processing_settings' => $this->photoSettings->forFolder(
                $folderId ? PatientMediaFolder::query()->where('patient_id', $patient->id)->find($folderId) : null
            ),
        ]);
    }

    private function sharedUploadMetadata(Patient $patient, mixed $folderId): ?array
    {
        if (! $folderId) {
            return null;
        }

        $folder = PatientMediaFolder::query()
            ->where('patient_id', $patient->id)
            ->find($folderId);

        while ($folder && $folder->folder_type !== 'service') {
            $folder = $folder->parent_id
                ? PatientMediaFolder::query()
                    ->where('patient_id', $patient->id)
                    ->find($folder->parent_id)
                : null;
        }

        if (! $folder) {
            return null;
        }

        $folderIds = PatientMediaFolder::query()
            ->where('patient_id', $patient->id)
            ->where('parent_id', $folder->id)
            ->pluck('id')
            ->push($folder->id);

        $media = PatientMedia::query()
            ->where('patient_id', $patient->id)
            ->whereIn('folder_id', $folderIds)
            ->latest('updated_at')
            ->get()
            ->first(fn (PatientMedia $item) => ! empty($item->services));

        return [
            'service_folder_id' => $folder->id,
            'description' => $media?->description ?: $folder->upload_description ?: '',
            'usage_consent' => $media
                ? (bool) $media->usage_consent
                : (bool) $folder->upload_usage_consent,
            'is_featured' => $media
                ? (bool) $media->is_featured
                : (bool) $folder->upload_is_featured,
            'services' => $media?->services ?: $folder->services ?: [],
        ];
    }

    public function storeFolder(Request $request, Patient $patient)
    {
        $data = $request->validate([
            'type' => 'required|string|in:date,service',
            'date' => 'required_if:type,date|nullable|string|max:20|regex:/^[0-9۰-۹٠-٩]{4}[-\/][0-9۰-۹٠-٩]{2}[-\/][0-9۰-۹٠-٩]{2}$/u',
            'section_id' => 'nullable|integer|exists:inventory_sections,id',
            'section_ids' => 'nullable|array|max:20',
            'section_ids.*' => 'integer|distinct|exists:inventory_sections,id',
            'parent_id' => 'nullable|integer|exists:patient_media_folders,id',
            'services' => 'nullable|array',
            'description' => 'nullable|string',
            'usage_consent' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
        ]);

        if ($data['type'] === 'date') {
            $dateName = $this->normalizeJalaliDate($data['date']);

            $existingFolder = PatientMediaFolder::query()
                ->where('patient_id', $patient->id)
                ->whereNull('parent_id')
                ->get()
                ->first(fn (PatientMediaFolder $folder) => $this->normalizeJalaliDate($folder->folder_date ?: $folder->name) === $dateName);

            if ($existingFolder) {
                return response()->json([
                    'message' => 'این فولدر از قبل موجود بود و برای شما باز شد.',
                    'folder' => $existingFolder,
                    'already_exists' => true,
                ], 200);
            }

            $folder = PatientMediaFolder::create([
                'patient_id' => $patient->id,
                'parent_id' => null,
                'name' => $dateName,
                'folder_type' => 'date',
                'folder_date' => $dateName,
            ]);

            return response()->json($folder, 201);
        }

        $parent = PatientMediaFolder::query()
            ->where('patient_id', $patient->id)
            ->find($data['parent_id'] ?? null);

        if (! $parent) {
            return response()->json([
                'message' => 'فولدر والد پیدا نشد. گالری را تازه‌سازی کنید و دوباره تلاش کنید.',
            ], 404);
        }

        if ($parent->parent_id !== null || ! in_array($parent->folder_type, [null, 'date'], true)) {
            return response()->json([
                'message' => 'فولدر تصاویر را فقط داخل فولدر اصلی تاریخ می‌توان ساخت.',
            ], 422);
        }

        if ($parent->folder_type === null) {
            $legacyDate = $this->normalizeJalaliDate($parent->folder_date ?: $parent->name);
            $parent->update([
                'folder_type' => 'date',
                'folder_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $legacyDate) ? $legacyDate : null,
            ]);
        }

        // یک یا چند خدمت (آخرین شاخه‌ها)؛ اولی خدمت اصلی پوشه است.
        $sectionIds = array_values(array_unique(array_map('intval', $data['section_ids'] ?? [])));
        if ($sectionIds === [] && ! empty($data['section_id'])) $sectionIds = [(int) $data['section_id']];
        $sections = InventorySection::query()->whereIn('id', $sectionIds)->withCount('children')->get()->keyBy('id');
        $sections = collect($sectionIds)->map(fn ($id) => $sections->get($id))->filter()->values();

        if ($sections->isEmpty() || $sections->contains(fn ($item) => $item->children_count > 0)) {
            return response()->json([
                'message' => 'برای ساخت فولدر باید آخرین شاخه‌ای که زیرمجموعه ندارد انتخاب شود.',
            ], 422);
        }

        $section = $sections->first();
        $sectionIds = $sections->pluck('id')->map(fn ($id) => (int) $id)->all();
        $folderName = $sections->pluck('name')->map(fn ($name) => trim((string) $name))->implode(' + ');
        $services = $this->normalizeServiceTags($data['services'] ?? []);

        if (! count($services)) {
            return response()->json([
                'message' => 'برای ساخت فولدر انتخاب حداقل یک ناحیه الزامی است.',
                'errors' => ['services' => ['حداقل یک ناحیه را انتخاب کنید.']],
            ], 422);
        }

        $uploadMetadata = [
            'services' => $services,
            'upload_description' => $data['description'] ?? null,
            'upload_usage_consent' => $data['usage_consent'] ?? true,
            'upload_is_featured' => $data['is_featured'] ?? false,
            'photo_processing_settings' => $this->photoSettings->current(),
        ];

        $wanted = collect($sectionIds)->sort()->values()->all();
        $existingFolder = PatientMediaFolder::query()
            ->where('patient_id', $patient->id)
            ->where('parent_id', $parent->id)
            ->where('folder_type', 'service')
            ->get()
            ->first(fn (PatientMediaFolder $folder) => collect($folder->sectionIds())->sort()->values()->all() === $wanted);

        if ($existingFolder) {
            if (empty($existingFolder->services)) {
                $existingFolder->update($uploadMetadata);
            }
            $existingFolder->load('children');

            return response()->json([
                'message' => 'Folder already exists.',
                'folder' => $existingFolder,
                'already_exists' => true,
            ], 200);
            return response()->json(['message' => 'برای این خدمت قبلا فولدر ساخته شده است.'], 422);
        }

        $folder = PatientMediaFolder::create([
            'patient_id' => $patient->id,
            'parent_id' => $parent->id,
            'name' => $folderName,
            'folder_type' => 'service',
            'folder_date' => $parent->folder_date,
            'inventory_section_id' => $section?->id,
            'inventory_section_ids' => $sectionIds,
            ...$uploadMetadata,
        ]);

        foreach ([
            ['name' => 'عکس قبل', 'type' => 'before_photo', 'sort' => 1],
            ['name' => 'عکس بعد', 'type' => 'after_photo', 'sort' => 2],
            ['name' => 'ویدیوها', 'type' => 'videos', 'sort' => 3],
        ] as $child) {
            PatientMediaFolder::create([
                'patient_id' => $patient->id,
                'parent_id' => $folder->id,
                'name' => $child['name'],
                'folder_type' => $child['type'],
                'folder_date' => $parent->folder_date,
                'inventory_section_id' => $section?->id,
                'inventory_section_ids' => $sectionIds,
                'sort_order' => $child['sort'],
            ]);
        }

        $folder->load('children');

        return response()->json($folder, 201);
    }

    public function storeFiles(Request $request, Patient $patient)
    {
        $this->assertUploadedMediaFiles($request->file('files', []));

        $data = $request->validate([
            'folder_id' => 'nullable|integer|exists:patient_media_folders,id',
            'files' => 'required|array|min:1',
            'files.*' => 'file|max:51200|mimes:jpg,jpeg,png,webp,gif,heic,heif,mp4,mov,avi,webm',
            'description' => 'nullable|string',
            'services' => 'nullable',
            'comparison_stage' => 'nullable|string|in:before,after',
            'photo_angle_key' => 'nullable|string|max:60',
            'photo_angle_label' => 'nullable|string|max:120',
            'photo_angle_degrees' => 'nullable|integer|min:0|max:180',
            'usage_consent' => 'nullable|boolean',
        ], $this->mediaUploadValidationMessages());

        $folderId = $data['folder_id'] ?? null;
        $folder = null;
        if ($folderId) {
            $folder = PatientMediaFolder::query()
                ->where('patient_id', $patient->id)
                ->findOrFail($folderId);
        }

        $comparisonStage = $data['comparison_stage'] ?? $this->stageFromFolder($folder);
        $folderStage = $this->stageFromFolder($folder);
        if ($folderStage) {
            $comparisonStage = $folderStage;
            $this->validateComparisonPhoto($request, $folder, $request->file('files', []));
        }

        $angle = $this->canonicalAngle($data['photo_angle_key'] ?? null);

        $services = $request->input('services');
        if (is_string($services)) {
            $services = json_decode($services, true) ?: [];
        }
        if (! is_array($services)) {
            $services = [];
        }
        $services = $this->normalizeServiceTags($services);

        $created = [];
        $storedPaths = [];
        try {
            DB::transaction(function () use ($request, $patient, $folder, $folderId, $services, $comparisonStage, $angle, $data, &$created, &$storedPaths): void {
                $settings = $this->photoSettings->forFolder($folder);
                foreach ($request->file('files', []) as $file) {
                    $type = Str::startsWith((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
                    $stored = $this->imageOptimizer->store($file, "patients/{$patient->id}/media", $settings);
                    $path = $stored['path'];
                    $storedPaths[] = $path;

                    $created[] = PatientMedia::create([
                        'patient_id' => $patient->id,
                        'uploaded_by' => $request->user()?->id,
                        'folder_id' => $folderId,
                        'file_name' => basename($path),
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $stored['mime_type'],
                        'media_type' => $type,
                        'path' => $path,
                        'size' => $stored['size'],
                        'is_featured' => $request->boolean('is_featured'),
                        'usage_consent' => ! $request->has('usage_consent') || $request->boolean('usage_consent'),
                        'gender' => null,
                        'age_group' => null,
                        'description' => $data['description'] ?? null,
                        'services' => $services,
                        'comparison_stage' => $comparisonStage,
                        'photo_angle_key' => $angle ? $data['photo_angle_key'] : null,
                        'photo_angle_label' => $angle['label'] ?? null,
                        'photo_angle_degrees' => $angle['degrees'] ?? null,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return response()->json($created, 201);
    }

    public function update(Request $request, Patient $patient, PatientMedia $media)
    {
        abort_unless($media->patient_id === $patient->id, 404);

        if ($request->hasFile('file')) {
            $this->assertUploadedMediaFiles([$request->file('file')], 'file');
        }

        $data = $request->validate([
            'file' => 'nullable|file|max:51200|mimes:jpg,jpeg,png,webp,gif,heic,heif,mp4,mov,avi,webm',
            'is_featured' => 'nullable|boolean',
            'usage_consent' => 'nullable|boolean',
            'description' => 'nullable|string',
            'services' => 'nullable',
            'comparison_stage' => 'nullable|string|in:before,after',
            'photo_angle_key' => 'nullable|string|max:60',
            'photo_angle_label' => 'nullable|string|max:120',
            'photo_angle_degrees' => 'nullable|integer|min:0|max:180',
        ], $this->mediaUploadValidationMessages('file'));
        unset($data['file']);
        $data['gender'] = null;

        $folder = $media->folder;
        $folderStage = $this->stageFromFolder($folder);
        if ($folderStage) {
            $files = $request->hasFile('file') ? [$request->file('file')] : [];
            $this->validateComparisonPhoto($request, $folder, $files, $media);
            $data['comparison_stage'] = $folderStage;
            $angleKey = $data['photo_angle_key'] ?? $media->photo_angle_key;
            $angle = $this->canonicalAngle($angleKey);
            $data['photo_angle_key'] = $angleKey;
            $data['photo_angle_label'] = $angle['label'];
            $data['photo_angle_degrees'] = $angle['degrees'];
        }

        if ($request->has('services')) {
            $services = $request->input('services');
            if (is_string($services)) {
                $services = json_decode($services, true) ?: [];
            }
            if (! is_array($services)) {
                $services = [];
            }
            $data['services'] = $this->normalizeServiceTags($services);
        }

        $previousPath = $media->path;
        $newPath = null;
        try {
            if ($request->hasFile('file')) {
                $file = $request->file('file');
                $stored = $this->imageOptimizer->store(
                    $file,
                    "patients/{$patient->id}/media",
                    $this->photoSettings->forFolder($folder)
                );
                $newPath = $stored['path'];

                $data['file_name'] = basename($newPath);
                $data['original_name'] = $file->getClientOriginalName();
                $data['mime_type'] = $stored['mime_type'];
                $data['media_type'] = Str::startsWith((string) $file->getMimeType(), 'video/') ? 'video' : 'image';
                $data['path'] = $newPath;
                $data['size'] = $stored['size'];
            }

            $media->update($data);
        } catch (\Throwable $exception) {
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            throw $exception;
        }
        if (isset($data['path']) && $previousPath && $previousPath !== $data['path']) {
            Storage::disk('public')->delete($previousPath);
        }

        $fresh = $media->fresh()->load('uploader:id,name');
        $fresh->folder_path = $this->folderPath($patient, $fresh->folder_id);
        $fresh->uploaded_by_name = $fresh->uploader?->name;

        return response()->json($fresh);
    }

    public function download(Request $request, Patient $patient, PatientMedia $media)
    {
        abort_unless($media->patient_id === $patient->id, 404);
        abort_unless(\App\Support\PhotoAccess::allows($media, $request->user()), 403, 'اجازهٔ دسترسی به این تصویر را ندارید.');
        abort_unless(\App\Support\PhotoAccess::canDownload($request->user()), 403, 'اجازهٔ دانلود تصاویر را ندارید.');
        abort_unless($media->path && Storage::disk('public')->exists($media->path), 404);

        $downloadName = basename($media->original_name ?: $media->file_name ?: 'patient-photo');
        if ($media->mime_type === 'image/webp') {
            $downloadName = pathinfo($downloadName, PATHINFO_FILENAME).'.webp';
        }

        return Storage::disk('public')->download($media->path, $downloadName, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
        ]);
    }

    public function destroy(Patient $patient, PatientMedia $media)
    {
        abort_unless($media->patient_id === $patient->id, 404);

        if ($media->path) {
            Storage::disk('public')->delete($media->path);
        }

        $media->delete();

        return response()->json([
            'message' => 'فایل با موفقیت حذف شد.',
        ]);
    }

    /** تعداد عکس‌ها و زیرپوشه‌های داخل یک فولدر (با همهٔ سطوح) برای پیام تأیید حذف. */
    public function folderSummary(Patient $patient, PatientMediaFolder $folder)
    {
        abort_unless($folder->patient_id === $patient->id, 404);

        $folderIds = $this->folderWithDescendantIds($patient, $folder);

        return response()->json([
            'folders' => count($folderIds) - 1,
            'files' => PatientMedia::query()
                ->where('patient_id', $patient->id)
                ->whereIn('folder_id', $folderIds)
                ->count(),
        ]);
    }

    public function destroyFolder(Patient $patient, PatientMediaFolder $folder)
    {
        abort_unless($folder->patient_id === $patient->id, 404);

        $folderIds = $this->folderWithDescendantIds($patient, $folder);

        $media = PatientMedia::query()
            ->where('patient_id', $patient->id)
            ->whereIn('folder_id', $folderIds)
            ->get(['id', 'path']);

        DB::transaction(function () use ($folder, $media) {
            PatientMedia::query()->whereKey($media->pluck('id'))->get()->each->delete();
            $folder->delete();
        });

        $paths = $media->pluck('path')->filter()->values()->all();
        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }

        return response()->json([
            'message' => 'فولدر و تمام عکس‌ها و زیرپوشه‌های آن با موفقیت حذف شدند.',
            'deleted_folders' => count($folderIds),
            'deleted_files' => $media->count(),
        ]);
    }

    private function folderWithDescendantIds(Patient $patient, PatientMediaFolder $folder): array
    {
        $folderIds = [$folder->id];
        $pendingIds = [$folder->id];

        while ($pendingIds !== []) {
            $childIds = PatientMediaFolder::query()
                ->where('patient_id', $patient->id)
                ->whereIn('parent_id', $pendingIds)
                ->pluck('id')
                ->all();

            $pendingIds = array_values(array_diff($childIds, $folderIds));
            $folderIds = array_merge($folderIds, $pendingIds);
        }

        return $folderIds;
    }

    private function breadcrumbs(Patient $patient, $folderId): array
    {
        $items = [];
        $folder = $folderId
            ? PatientMediaFolder::query()->where('patient_id', $patient->id)->find($folderId)
            : null;

        while ($folder) {
            array_unshift($items, [
                'id' => $folder->id,
                'name' => $folder->name,
                'folder_type' => $folder->folder_type,
                'inventory_section_id' => $folder->inventory_section_id,
                'inventory_section_ids' => $folder->sectionIds(),
            ]);
            $folder = $folder->parent_id
                ? PatientMediaFolder::query()->where('patient_id', $patient->id)->find($folder->parent_id)
                : null;
        }

        return $items;
    }

    private function folderPath(Patient $patient, $folderId): string
    {
        $items = $this->breadcrumbs($patient, $folderId);

        return count($items)
            ? collect($items)->pluck('name')->implode(' / ')
            : 'ریشه';
    }

    private function serviceGroups(): array
    {
        $tags = collect(app(HumanResourceController::class)->serviceTags())
            ->map(fn ($tag) => trim((string) $tag))
            ->filter()
            ->unique()
            ->values()
            ->map(function (string $tag) {
                $key = 'tag-'.sha1($tag);

                return [
                    'id' => $key,
                    'key' => $key,
                    'name' => $tag,
                    'section' => null,
                    'section_id' => null,
                    'type' => 'service_tag',
                ];
            })
            ->all();

        if (! count($tags)) {
            return [];
        }

        return InventorySection::query()
            ->whereDoesntHave('children')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (InventorySection $section) => [
                'section' => $section->name,
                'section_id' => $section->id,
                'items' => collect($tags)->map(fn (array $tag) => array_merge($tag, [
                    'id' => $tag['id'].'-section-'.$section->id,
                    'key' => $tag['key'].'-section-'.$section->id,
                    'section' => $section->name,
                    'section_id' => $section->id,
                ]))->all(),
            ])
            ->all();
    }

    private function mediaSections(): array
    {
        return InventorySection::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'level', 'name'])
            ->all();
    }

    private function stageFromFolder(?PatientMediaFolder $folder): ?string
    {
        return match ($folder?->folder_type) {
            'before_photo' => 'before',
            'after_photo' => 'after',
            default => null,
        };
    }

    private function canonicalAngle(?string $key): ?array
    {
        return $key && isset(self::PHOTO_ANGLES[$key]) ? self::PHOTO_ANGLES[$key] : null;
    }

    private function validateComparisonPhoto(
        Request $request,
        PatientMediaFolder $folder,
        array $files,
        ?PatientMedia $currentMedia = null
    ): void {
        $angleKey = $request->input('photo_angle_key', $currentMedia?->photo_angle_key);

        if (! $this->canonicalAngle($angleKey)) {
            abort(response()->json([
                'message' => 'زاویه عکس انتخاب‌شده معتبر نیست.',
                'errors' => ['photo_angle_key' => ['یکی از هفت زاویه استاندارد را انتخاب کنید.']],
            ], 422));
        }

        $rawServices = $request->input('services', $currentMedia?->services ?: []);
        if (is_string($rawServices)) {
            $rawServices = json_decode($rawServices, true) ?: [];
        }
        if (! is_array($rawServices) || count($this->normalizeServiceTags($rawServices)) === 0) {
            abort(response()->json([
                'message' => 'انتخاب حداقل یک ناحیه برای عکس‌های قبل و بعد الزامی است.',
                'errors' => ['services' => ['حداقل یک خدمت را انتخاب کنید.']],
            ], 422));
        }

        foreach ($files as $file) {
            if (! Str::startsWith((string) $file?->getMimeType(), 'image/')) {
                abort(response()->json([
                    'message' => 'در پوشه عکس قبل یا بعد فقط فایل تصویری مجاز است.',
                ], 422));
            }
        }

        $duplicate = PatientMedia::query()
            ->where('patient_id', $folder->patient_id)
            ->where('folder_id', $folder->id)
            ->where('photo_angle_key', $angleKey)
            ->when($currentMedia, fn ($query) => $query->whereKeyNot($currentMedia->id))
            ->exists();

        if ($duplicate) {
            abort(response()->json([
                'message' => 'برای این زاویه قبلاً عکس ثبت شده است؛ همان عکس را جایگزین کنید.',
            ], 422));
        }
    }

    /** پیام‌های فارسی اعتبارسنجی آپلود رسانه (به‌خصوص HEIC و خطای حجم PHP). */
    private function mediaUploadValidationMessages(string $field = 'files.*'): array
    {
        $prefix = $field === 'file' ? 'file' : 'files.*';

        return [
            "{$prefix}.uploaded" => 'آپلود فایل انجام نشد. اگر عکس HEIC است، معمولاً به‌خاطر سقف حجم PHP است؛ فایل را دوباره بفرستید یا با پشتیبانی هماهنگ کنید.',
            "{$prefix}.file" => 'فایل آپلود معتبر نیست.',
            "{$prefix}.max" => 'حجم فایل بیشتر از ۵۰ مگابایت است.',
            "{$prefix}.mimes" => 'فرمت فایل مجاز نیست. برای عکس از JPG، PNG، WEBP، GIF یا HEIC و برای ویدیو از MP4/MOV استفاده کنید.',
            'files.required' => 'حداقل یک فایل برای آپلود لازم است.',
        ];
    }

    /**
     * قبل از validate لاراول، خطای PHP آپلود را به پیام فارسی شفاف تبدیل می‌کند
     * (مثلاً UPLOAD_ERR_INI_SIZE برای HEIC بزرگ‌تر از upload_max_filesize).
     *
     * @param  array<int, mixed>  $files
     */
    private function assertUploadedMediaFiles(array $files, string $attributePrefix = 'files'): void
    {
        $messages = [];
        foreach (array_values($files) as $index => $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            if ($file->isValid()) {
                continue;
            }

            $attribute = $attributePrefix === 'file' ? 'file' : "{$attributePrefix}.{$index}";
            $messages[$attribute] = [$this->uploadedFileFailureMessage($file)];
        }

        if ($messages) {
            throw ValidationException::withMessages($messages);
        }
    }

    private function uploadedFileFailureMessage(UploadedFile $file): string
    {
        $limit = ini_get('upload_max_filesize') ?: '۲M';
        $name = $file->getClientOriginalName() ?: 'فایل';
        $isHeic = (bool) preg_match('/\.(heic|heif)$/i', $name)
            || in_array(strtolower((string) $file->getClientMimeType()), ['image/heic', 'image/heif'], true);

        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $isHeic
                ? "آپلود عکس HEIC به‌خاطر سقف حجم سرور ({$limit}) انجام نشد. سرور باید این فایل را به WebP تبدیل کند؛ محدودیت آپلود PHP را افزایش دهید و دوباره تلاش کنید."
                : "حجم «{$name}» بیشتر از سقف آپلود سرور ({$limit}) است.",
            UPLOAD_ERR_PARTIAL => "آپلود «{$name}» ناقص ماند. دوباره تلاش کنید.",
            UPLOAD_ERR_NO_FILE => 'فایلی برای آپلود دریافت نشد.',
            UPLOAD_ERR_NO_TMP_DIR => 'پوشه موقت آپلود روی سرور در دسترس نیست.',
            UPLOAD_ERR_CANT_WRITE => 'نوشتن فایل آپلود روی دیسک سرور ممکن نشد.',
            UPLOAD_ERR_EXTENSION => 'یک افزونه PHP آپلود را متوقف کرد.',
            default => $isHeic
                ? 'آپلود عکس HEIC انجام نشد. فایل را دوباره بفرستید تا سرور آن را به WebP تبدیل کند.'
                : "آپلود «{$name}» انجام نشد.",
        };
    }

    private function normalizeServiceTags(array $services): array
    {
        $available = collect($this->serviceGroups())
            ->flatMap(fn (array $group) => $group['items'])
            ->keyBy('key');

        return collect($services)
            ->map(function ($service) use ($available) {
                $key = is_array($service) ? ($service['key'] ?? $service['id'] ?? null) : $service;
                if ($key && $available->has((string) $key)) {
                    return $available->get((string) $key);
                }

                $name = trim((string) (is_array($service) ? ($service['name'] ?? '') : ''));
                return $name
                    ? $available->first(fn (array $tag) => $tag['name'] === $name)
                    : null;
            })
            ->filter()
            ->unique('key')
            ->values()
            ->all();
    }

    private function normalizeJalaliDate(?string $date): string
    {
        return strtr(str_replace('/', '-', trim((string) $date)), [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function addConsentWarnings(Patient $patient, $folders)
    {
        $parentIds = PatientMediaFolder::query()
            ->where('patient_id', $patient->id)
            ->pluck('parent_id', 'id');

        $warningIds = [];
        $mediaFolderIds = PatientMedia::query()
            ->where('patient_id', $patient->id)
            ->where('usage_consent', false)
            ->whereNotNull('folder_id')
            ->pluck('folder_id')
            ->unique();

        foreach ($mediaFolderIds as $folderId) {
            $currentId = (int) $folderId;
            while ($currentId && ! isset($warningIds[$currentId])) {
                $warningIds[$currentId] = true;
                $currentId = (int) ($parentIds[$currentId] ?? 0);
            }
        }

        return $folders->each(function (PatientMediaFolder $folder) use ($warningIds) {
            $folder->setAttribute('has_no_usage_consent', isset($warningIds[$folder->id]));
        });
    }
}

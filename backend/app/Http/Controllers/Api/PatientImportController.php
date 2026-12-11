<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PatientExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PatientImportController extends Controller
{
    public function analyze(Request $request, PatientExcelImportService $imports)
    {
        $request->validate([
            'file' => 'required|file|extensions:xlsx,xls|max:51200',
        ], [
            'file.required' => 'فایل اکسل را انتخاب کنید.',
            'file.extensions' => 'فقط فایل‌های Excel (.xlsx) پشتیبانی می‌شوند.',
            'file.max' => 'حجم فایل نباید بیشتر از ۵۰ مگابایت باشد.',
        ]);

        try {
            $result = $imports->analyze($request->file('file'));
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'file' => $e->getMessage() ?: 'خواندن فایل اکسل ممکن نشد.',
            ]);
        }

        return response()->json($result);
    }

    public function execute(Request $request, PatientExcelImportService $imports)
    {
        $data = $request->validate([
            'import_id' => 'required|uuid',
            'mapping' => 'required|array',
            'mapping.*' => 'nullable|string|max:255',
            'offset' => 'nullable|integer|min:0',
            'limit' => 'nullable|integer|min:1|max:250',
        ]);

        $mapping = $data['mapping'];
        $hasMapped = collect($mapping)->filter(fn ($value) => is_string($value) && trim($value) !== '')->isNotEmpty();
        if (! $hasMapped) {
            throw ValidationException::withMessages([
                'mapping' => 'حداقل یک ستون را به فیلد مقصد وصل کنید.',
            ]);
        }

        try {
            $result = $imports->execute(
                $data['import_id'],
                $mapping,
                (int) ($data['offset'] ?? 0),
                (int) ($data['limit'] ?? PatientExcelImportService::CHUNK_DEFAULT),
            );
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'import_id' => $e->getMessage(),
            ]);
        }

        return response()->json($result);
    }
}

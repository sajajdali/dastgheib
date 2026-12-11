<?php

namespace App\Http\Controllers;

use App\Models\Office;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfficeController extends Controller
{
    public function index()
    {
        return response()->json(
            Office::query()->orderBy('sort_order')->orderBy('id')->get()
        );
    }

    public function store(Request $request)
    {
        $officesData = $request->validate([
            '*' => ['array'],
            '*.id' => ['nullable', 'integer', 'exists:offices,id'],
            '*.name' => ['required', 'string', 'max:255'],
            '*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $saved = DB::transaction(function () use ($officesData) {
            $rows = [];
            foreach (array_values($officesData) as $index => $office) {
                $model = ! empty($office['id']) ? Office::find($office['id']) : null;
                $model ??= new Office();
                $model->fill([
                    'name' => trim((string) $office['name']),
                    'sort_order' => (int) ($office['sort_order'] ?? $index),
                ])->save();
                $rows[] = $model->fresh();
            }

            return $rows;
        });

        return response()->json($saved);
    }

    public function destroy($id)
    {
        $office = Office::find($id);

        if (! $office) {
            return response()->json(['error' => 'مطب یافت نشد.'], 404);
        }

        // پزشکان متصل با nullOnDelete آزاد می‌شوند؛ مطب حذف می‌شود بدون پاک کردن پزشک.
        $office->delete();

        return response()->json(null, 204);
    }
}

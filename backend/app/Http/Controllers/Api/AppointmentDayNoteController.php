<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppointmentDayNote;
use Illuminate\Http\Request;

class AppointmentDayNoteController extends Controller
{
    public function show(Request $request)
    {
        $data = $this->validateDay($request);
        $note = AppointmentDayNote::query()
            ->where('month', $data['month'])
            ->where('day_num', $data['day_num'])
            ->first();

        return response()->json($this->resource($note, $data));
    }

    public function upsert(Request $request)
    {
        $data = $this->validateDay($request);
        $payload = $request->validate([
            'body' => ['nullable', 'string', 'max:20000'],
        ]);

        $body = trim((string) ($payload['body'] ?? ''));
        $note = AppointmentDayNote::query()->updateOrCreate(
            [
                'month' => $data['month'],
                'day_num' => $data['day_num'],
            ],
            [
                'body' => $body === '' ? null : $body,
                'updated_by' => $request->user()?->id,
            ]
        );

        return response()->json($this->resource($note->fresh(), $data));
    }

    private function validateDay(Request $request): array
    {
        $data = $request->validate([
            'month' => ['required', 'string', 'regex:/^1[34]\d{2}-(0[1-9]|1[0-2])$/'],
            'day_num' => ['required', 'integer', 'between:1,31'],
        ]);

        $data['day_num'] = (int) $data['day_num'];

        return $data;
    }

    private function resource(?AppointmentDayNote $note, array $day): array
    {
        return [
            'month' => $day['month'],
            'day_num' => $day['day_num'],
            'body' => $note?->body,
            'updated_at' => optional($note?->updated_at)?->toIso8601String(),
            'updated_by' => $note?->updated_by,
        ];
    }
}

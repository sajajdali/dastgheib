<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NoVisitSmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NoVisitSmsController extends Controller
{
    private const MAX_DAYS = 3650;

    public function __construct(private NoVisitSmsService $service)
    {
    }

    public function show(): JsonResponse
    {
        return $this->respond();
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS]]);

        return response()->json(['count' => $this->service->dueCount((int) $data['days'])]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'days' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DAYS],
            'message' => ['nullable', 'string', 'max:600'],
            'audience' => ['required', Rule::in([NoVisitSmsService::AUDIENCE_ALL, NoVisitSmsService::AUDIENCE_NEW])],
        ], [
            'days.*' => 'تعداد روز باید عددی بین ۱ تا ۳۶۵۰ باشد.',
            'message.max' => 'متن پیام حداکثر ۶۰۰ نویسه است.',
        ]);
        $this->service->save($data);

        return $this->respond();
    }

    private function respond(): JsonResponse
    {
        $settings = $this->service->settings();
        unset($settings['template'], $settings['since']);

        return response()->json(['settings' => $settings, 'stats' => $this->service->stats()]);
    }
}

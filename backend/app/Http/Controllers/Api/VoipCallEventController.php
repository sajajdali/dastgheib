<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\VoipIncomingCallService;
use App\Support\VoipIntegration;
use App\Support\PatientPhoneVisibility;
use App\Support\FollowupLeadPhoneVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VoipCallEventController extends Controller
{
    public function receive(Request $request, VoipIncomingCallService $calls): JsonResponse
    {
        $settings = VoipIntegration::settings();
        abort_unless($settings['enabled'] && $settings['incoming_calls_enabled'], 403, 'نمایش تماس‌های ورودی برای این مطب غیرفعال است.');

        $raw = $request->getContent();
        abort_if(strlen($raw) > 65536, 413, 'بدنهٔ رویداد بیش از حد بزرگ است.');
        $event = json_decode($raw, true);
        abort_unless(is_array($event), 422, 'JSON نامعتبر است.');
        if (! in_array($event['event'] ?? null, VoipIncomingCallService::EVENTS, true)) {
            return response()->json(['ok' => true]);
        }

        $event = Validator::make($event, [
            'event' => ['required', 'string'],
            'eventId' => ['required', 'uuid'],
            'callId' => ['required', 'string', 'max:100'],
            'seq' => ['required', 'integer', 'min:1'],
            'occurredAt' => ['required', 'date'],
            'test' => ['sometimes', 'boolean'],
            'data' => ['required', 'array'],
        ])->validate();
        $calls->record($event, $raw);

        return response()->json(['ok' => true]);
    }

    public function index(VoipIncomingCallService $calls): JsonResponse
    {
        return response()->json(['calls' => $calls->recent()]);
    }

    public function live(Request $request, VoipIncomingCallService $calls): JsonResponse
    {
        abort_unless($request->user()?->can('voip.incoming.view'), 403);
        $settings = VoipIntegration::settings();
        // روشن بودن کلی + روشن بودن برای همین کاربر (پیش‌فرض روشن است).
        $enabled = $settings['enabled'] && $settings['incoming_calls_enabled']
            && VoipIntegration::incomingCallsEnabledForUser($request->user()?->id);
        $live = $enabled ? $calls->live() : [];

        // حالت «تماس‌های مشتریان خود»: فقط تماس‌هایی که مشاور مسئولشان در پیگیری همین کاربر است.
        $scope = $request->user()->can('voip.incoming.all') ? 'all' : 'own';
        if ($scope === 'own') {
            $names = FollowupLeadPhoneVisibility::namesForUser($request->user());
            $live = array_values(array_filter($live, fn (array $call) => $call['consultant'] !== null
                && in_array(FollowupLeadPhoneVisibility::normalizeName($call['consultant']), $names, true)));
        }

        // کاربری که به شمارهٔ بیماران دسترسی ندارد تماس را با نام می‌بیند، ولی شماره پوشیده است.
        $phoneVisible = PatientPhoneVisibility::canView($request);
        if (! $phoneVisible) {
            $live = array_map(fn (array $call) => [...$call, 'phone' => PatientPhoneVisibility::mask($call['phone'] ?? null)], $live);
        }

        return response()->json(['enabled' => $enabled, 'scope' => $scope, 'phone_visible' => $phoneVisible, 'calls' => $live]);
    }
}

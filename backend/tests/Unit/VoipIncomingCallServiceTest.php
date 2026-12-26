<?php

namespace Tests\Unit;

use App\Services\VoipIncomingCallService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoipIncomingCallServiceTest extends TestCase
{
    public function test_incoming_call_updates_once_per_event_and_ignores_outbound_and_test_calls(): void
    {
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone');
            $table->string('file_number');
            $table->string('profile_photo_path')->nullable();
            $table->string('profile_thumbnail_path')->nullable();
            $table->softDeletes();
        });
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->string('file_number');
            $table->string('month');
            $table->unsignedInteger('day_num');
            $table->string('time')->nullable();
            $table->string('status')->nullable();
        });
        (require database_path('migrations/tenant/2026_11_01_000000_create_voip_call_events_tables.php'))->up();
        DB::table('patients')->insert(['id' => 7, 'first_name' => 'علی', 'last_name' => 'رضایی', 'phone' => '09121234567', 'file_number' => '77', 'profile_photo_path' => 'patients/7/profile/photo.webp', 'profile_thumbnail_path' => 'patients/7/profile/thumb.webp']);
        DB::table('appointments')->insert(['file_number' => '77', 'month' => '1405-08', 'day_num' => 10, 'time' => '10:00', 'status' => 'وقت داده شد']);

        $calls = app(VoipIncomingCallService::class);
        $started = $this->event('call.started', 1, ['direction' => 'inbound', 'phone' => '+989121234567']);
        $calls->record($started, json_encode($started));
        $calls->record($started, json_encode($started));
        $this->assertDatabaseCount('voip_call_events', 1);
        $this->assertDatabaseHas('voip_calls', ['call_id' => 'C123', 'phone' => '09121234567', 'patient_id' => 7, 'state' => 'شروع تماس']);
        DB::table('voip_calls')->where('call_id', 'C123')->update(['last_event_at' => now('UTC')->subMinutes(6)]);
        $this->assertSame([], $calls->live());

        $ringing = $this->event('call.ringing', 2, ['target' => 'extension', 'operator' => 'پذیرش']);
        $calls->record($ringing, json_encode($ringing));
        $live = $calls->live();
        $this->assertSame('queue', $live[0]['stage']);
        $this->assertSame('77', $live[0]['patient']['fileNo']);
        $this->assertStringContainsString('patients/7/profile/thumb.webp', $live[0]['patient']['avatarUrl']);
        $this->assertStringContainsString('patients/7/profile/photo.webp', $live[0]['patient']['photoUrl']);
        $this->assertSame(1, $live[0]['patient']['appointmentsCount']);
        $answered = $this->event('call.answered', 3, ['target' => 'extension', 'operator' => 'پذیرش']);
        $calls->record($answered, json_encode($answered));
        $live = $calls->live();
        $this->assertSame('talking', $live[0]['stage']);
        $this->assertNotNull($live[0]['connectedAt']);
        $this->assertNull($live[0]['talkEndedAt']);
        $ended = $this->event('call.ended', 4, ['direction' => 'inbound', 'status' => 'answered', 'statusLabel' => 'پاسخ‌داده', 'phone' => '09121234567']);
        $calls->record($ended, json_encode($ended));
        $late = $this->event('call.queued', 2, ['operator' => 'اپراتور قدیمی']);
        $calls->record($late, json_encode($late));
        $this->assertDatabaseHas('voip_calls', ['call_id' => 'C123', 'latest_seq' => 4, 'state' => 'پاسخ‌داده', 'operator' => 'پذیرش']);

        $outbound = $this->event('call.started', 1, ['direction' => 'outbound', 'phone' => '09129999999'], 'C-out');
        $calls->record($outbound, json_encode($outbound));
        $test = $this->event('call.started', 1, ['direction' => 'inbound', 'phone' => '09129999999'], 'test');
        $test['test'] = true;
        $calls->record($test, json_encode($test));
        $this->assertDatabaseCount('voip_calls', 1);
        $this->assertDatabaseCount('voip_call_events', 6);
        $this->assertSame('علی رضایی', $calls->recent()[0]['patient_name']);
    }

    private function event(string $name, int $seq, array $data, string $callId = 'C123'): array
    {
        return [
            'event' => $name,
            'eventId' => sprintf('00000000-0000-4000-8000-%012d', crc32($name.$seq.$callId)),
            'callId' => $callId,
            'seq' => $seq,
            'occurredAt' => now('UTC')->toIso8601String(),
            'data' => $data,
        ];
    }
}

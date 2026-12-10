<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    private const AREA = ['name' => 'Eingang', 'enabled' => true, 'kinds' => ['persons', 'motion'], 'combine' => 'any', 'mode' => 'region',
        'region' => ['x' => 0.25, 'y' => 0.25, 'w' => 0.5, 'h' => 0.5, 'angle' => 0], 'count' => 1, 'motion' => 8];

    /** @return array{user: User, token: string, agent: int, agentToken: string} */
    private function enrolled(string $email = 'owner@example.com', string $agentKey = 'agent-one'): array
    {
        $auth = $this->postJson('/api/v1/auth/register', [
            'name' => 'Owner', 'email' => $email, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $enrollment = $this->withToken($auth['token'])->postJson('/api/v1/agents/enroll', [
            'agent_id' => $agentKey, 'name' => 'Empfang-PC', 'site_name' => 'Büro',
        ])->assertCreated()->json();

        return ['user' => User::where('email', $email)->firstOrFail(), 'token' => $auth['token'], 'agent' => $enrollment['agent_id'], 'agentToken' => $enrollment['token']];
    }

    private function beat(array $ctx, array $extra = []): void
    {
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", [
            'devices' => [['id' => 'android:a', 'serial' => 'A1', 'name' => 'Galaxy', 'state' => 'device']],
        ] + $extra)->assertOk();
    }

    public function test_heartbeat_stores_monitoring_state_and_vision_settings(): void
    {
        $ctx = $this->enrolled();
        $this->beat($ctx, [
            'monitoring' => [['device' => 'android:a', 'armed' => true, 'recording' => false, 'auto' => true, 'problem' => null, 'areas' => [self::AREA], 'lead' => 3, 'tail' => 5]],
            'vision' => ['detectPeople' => true, 'personMin' => 35],
        ]);

        $status = $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk();
        $status->assertJsonPath('devices.0.monitoring.armed', true)->assertJsonPath('devices.0.monitoring.areas.0.name', 'Eingang')
            ->assertJsonPath('agents.0.vision.personMin', 35)->assertJsonPath('account.notify_events', false);
        $this->assertNull($status->json('devices.0.monitoring.device'));

        // A later report without the device means the client holds no rules for it any more.
        $this->beat($ctx, ['monitoring' => []]);
        $this->assertNull(Device::firstOrFail()->monitoring);
    }

    public function test_monitoring_and_vision_commands_are_validated(): void
    {
        $ctx = $this->enrolled();
        $send = fn (array $body) => $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent']] + $body);

        $send(['type' => 'monitoring_config', 'device_id' => 'A1', 'payload' => ['areas' => [self::AREA], 'lead' => 3, 'tail' => 5]])
            ->assertAccepted()->assertJsonPath('command.payload.areas.0.kinds.1', 'motion');
        $send(['type' => 'monitoring_config', 'device_id' => 'A1', 'payload' => ['areas' => [['kinds' => ['fire']] + self::AREA], 'lead' => 3, 'tail' => 5]])->assertUnprocessable();
        $send(['type' => 'monitoring_config', 'device_id' => 'A1', 'payload' => ['areas' => [self::AREA], 'lead' => 3, 'tail' => 900]])->assertUnprocessable();
        $send(['type' => 'monitoring_config', 'device_id' => 'A1', 'payload' => ['areas' => [], 'lead' => 3, 'tail' => 5]])->assertUnprocessable();
        $send(['type' => 'monitoring_start'])->assertUnprocessable();
        $send(['type' => 'monitoring_start', 'device_id' => 'A1'])->assertAccepted();

        $send(['type' => 'vision_config', 'payload' => ['settings' => ['detectFaces' => false, 'personMin' => 50]]])->assertAccepted();
        $send(['type' => 'vision_config', 'payload' => ['settings' => ['personMin' => 5]]])->assertUnprocessable();
        $send(['type' => 'vision_config', 'payload' => ['settings' => ['objectModel' => 'other']]])->assertUnprocessable();
        $send(['type' => 'vision_config', 'payload' => []])->assertUnprocessable();
    }

    public function test_events_are_reported_updated_and_listed_with_their_recording(): void
    {
        $ctx = $this->enrolled();
        $other = $this->enrolled('other@example.com', 'agent-two');
        $id = '0b0f6c7e-7a57-4c0e-9d0f-2d1a8a4b9c11';
        $key = 'android:a/Andock 2026-12-06 10-00-00.mp4';
        $event = ['id' => $id, 'device_id' => 'android:a', 'area' => 'Eingang', 'kinds' => ['persons'], 'started_at' => '2026-12-06T10:00:00Z'];

        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event)->assertCreated();
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event + ['ended_at' => '2026-12-06T10:00:20Z', 'recording_key' => $key])->assertOk();
        $this->assertSame(1, Event::count());
        // Another computer cannot overwrite the event, and unknown triggers are refused.
        $this->withToken($other['agentToken'])->postJson('/api/v1/events', $event)->assertForbidden();
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', ['id' => '1b0f6c7e-7a57-4c0e-9d0f-2d1a8a4b9c11', 'kinds' => ['fire'], 'started_at' => '2026-12-06T10:00:00Z'])->assertUnprocessable();

        $this->withToken($ctx['token'])->getJson('/api/v1/events')->assertOk()->assertJsonPath('events.total', 1)
            ->assertJsonPath('events.data.0.area', 'Eingang')->assertJsonPath('events.data.0.recording', null);

        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/index', ['recordings' => [['key' => $key, 'name' => basename($key), 'device_id' => 'android:a', 'bytes' => 10, 'recorded_at' => '2026-12-06T10:00:00Z']]])->assertOk();
        $list = $this->withToken($ctx['token'])->getJson('/api/v1/events?kind=persons&from=2026-12-06T00:00:00Z&to=2026-12-06T23:59:59Z')->assertOk();
        $list->assertJsonPath('events.data.0.recording.status', 'metadata');
        $this->withToken($ctx['token'])->getJson('/api/v1/recordings?id='.$list->json('events.data.0.recording.id'))->assertOk()->assertJsonPath('recordings.total', 1);

        $this->withToken($ctx['token'])->getJson('/api/v1/events?kind=motion')->assertOk()->assertJsonPath('events.total', 0);
        $this->withToken($other['token'])->getJson('/api/v1/events')->assertOk()->assertJsonPath('events.total', 0);
    }

    public function test_event_mail_is_opt_in_and_paused_per_device(): void
    {
        Mail::fake();
        $ctx = $this->enrolled();
        $report = fn (string $id, string $device = 'android:a') => $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', [
            'id' => $id, 'device_id' => $device, 'area' => 'Eingang', 'kinds' => ['motion'], 'started_at' => '2026-12-06T10:00:00Z',
        ])->assertCreated();

        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000001');
        $this->assertSame(0, $ctx['user']->fresh()->notify_events ? 1 : 0);

        $this->withToken($ctx['token'])->patchJson('/api/v1/account', ['notify_events' => true])->assertOk()->assertJsonPath('account.notify_events', true);
        $sent = 0;
        Mail::shouldReceive('raw')->andReturnUsing(function () use (&$sent) { $sent++; });
        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000002');
        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000003');
        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000004', 'android:b');
        $this->assertSame(2, $sent);
    }

    public function test_events_carry_a_level_and_hints_send_no_mail(): void
    {
        Mail::fake();
        $ctx = $this->enrolled();
        $this->withToken($ctx['token'])->patchJson('/api/v1/account', ['notify_events' => true])->assertOk();
        $sent = 0;
        Mail::shouldReceive('raw')->andReturnUsing(function () use (&$sent) { $sent++; });
        $report = fn (string $id, array $extra) => $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', [
            'id' => $id, 'device_id' => 'android:a', 'area' => 'Eingang', 'kinds' => ['motion'], 'started_at' => '2026-12-08T10:00:00Z',
        ] + $extra);

        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000011', ['level' => 'hint'])->assertCreated()->assertJsonPath('event.level', 'hint');
        $this->assertSame(0, $sent);
        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000012', ['level' => 'alarm'])->assertCreated();
        $this->assertSame(1, $sent);
        $report('0b0f6c7e-7a57-4c0e-9d0f-000000000013', ['level' => 'loud'])->assertUnprocessable();

        $this->withToken($ctx['token'])->getJson('/api/v1/events?level=hint')->assertOk()->assertJsonPath('events.total', 1);
        $this->withToken($ctx['token'])->getJson('/api/v1/events?level=alarm')->assertOk()->assertJsonPath('events.total', 1);
    }

    public function test_events_are_acknowledged_from_the_site_and_from_the_dashboard(): void
    {
        $ctx = $this->enrolled();
        $other = $this->enrolled('other@example.com', 'agent-two');
        $event = fn (string $id) => ['id' => $id, 'device_id' => 'android:a', 'area' => 'Eingang', 'kinds' => ['persons'], 'started_at' => '2026-12-08T10:00:00Z', 'level' => 'alarm'];
        $first = '0b0f6c7e-7a57-4c0e-9d0f-000000000021';
        $second = '0b0f6c7e-7a57-4c0e-9d0f-000000000022';
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event($first))->assertCreated()->assertJsonPath('event.acknowledged_at', null);
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event($second))->assertCreated();

        // from the site: the computer reports the event again with the time
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event($first) + ['acknowledged_at' => '2026-12-08T10:01:00Z'])->assertOk();
        $this->assertSame('2026-12-08 10:01:00', Event::find($first)->acknowledged_at->utc()->format('Y-m-d H:i:s'));
        // a later report does not move the time
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event($first) + ['acknowledged_at' => '2026-12-08T10:05:00Z'])->assertOk();
        $this->assertSame('2026-12-08 10:01:00', Event::find($first)->acknowledged_at->utc()->format('Y-m-d H:i:s'));
        $this->withToken($ctx['token'])->getJson('/api/v1/events?open=1')->assertOk()->assertJsonPath('events.total', 1)->assertJsonPath('events.data.0.id', $second);

        // from the dashboard: only the owner, and a computer that knows the command is told
        $this->withToken($other['token'])->postJson("/api/v1/events/{$second}/acknowledge")->assertNotFound();
        $this->withToken($ctx['token'])->postJson("/api/v1/events/{$second}/acknowledge")->assertOk();
        $this->assertNotNull(Event::find($second)->acknowledged_at);
        $this->withToken($ctx['agentToken'])->getJson("/api/v1/agents/{$ctx['agent']}/commands/next")->assertOk()->assertJsonPath('command', null);

        $third = '0b0f6c7e-7a57-4c0e-9d0f-000000000023';
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/events', $event($third))->assertCreated();
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", ['capabilities' => ['event_ack']])->assertOk();
        $this->withToken($ctx['token'])->postJson("/api/v1/events/{$third}/acknowledge")->assertOk();
        $this->withToken($ctx['agentToken'])->getJson("/api/v1/agents/{$ctx['agent']}/commands/next")->assertOk()
            ->assertJsonPath('command.type', 'event_ack')->assertJsonPath('command.payload.id', $third);
    }
}

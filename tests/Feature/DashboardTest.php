<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Recording;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{user: User, token: string, agent: int, agentToken: string} */
    private function enrolled(string $email = 'owner@example.com', string $agentKey = 'agent-one'): array
    {
        $auth = $this->postJson('/api/v1/auth/register', [
            'name' => 'Owner', 'email' => $email, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $enrollment = $this->withToken($auth['token'])->postJson('/api/v1/agents/enroll', [
            'agent_id' => $agentKey, 'name' => 'Andock-Client', 'site_name' => 'Dieser Laptop',
            'capabilities' => ['device_info', 'screenshot'],
        ])->assertCreated()->json();

        return ['user' => User::where('email', $email)->firstOrFail(), 'token' => $auth['token'], 'agent' => $enrollment['agent_id'], 'agentToken' => $enrollment['token']];
    }

    private function heartbeat(array $ctx, array $devices): void
    {
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/agents/'.$ctx['agent'].'/heartbeat', ['devices' => $devices])->assertOk();
    }

    public function test_status_reports_presence_of_computers_and_devices(): void
    {
        $ctx = $this->enrolled();
        $this->heartbeat($ctx, [
            ['id' => 'android:a', 'serial' => 'A', 'state' => 'device', 'connection' => 'usb'],
            ['id' => 'android:b', 'serial' => 'B', 'state' => 'device', 'connection' => 'wlan'],
        ]);

        $status = $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk();
        $status->assertJsonPath('agents.0.presence', 'online');
        $this->assertSame(['online', 'online'], collect($status->json('devices'))->pluck('presence')->all());

        // The second phone is unplugged: it is missing from the next report.
        $this->heartbeat($ctx, [['id' => 'android:a', 'serial' => 'A', 'state' => 'device', 'connection' => 'usb']]);
        $devices = collect($this->withToken($ctx['token'])->getJson('/api/v1/status')->json('devices'))->pluck('presence', 'serial');
        $this->assertSame(['A' => 'online', 'B' => 'offline'], $devices->all());

        $this->travel(2)->minutes();
        $delayed = $this->withToken($ctx['token'])->getJson('/api/v1/status');
        $delayed->assertJsonPath('agents.0.presence', 'delayed');
        $this->assertSame('delayed', collect($delayed->json('devices'))->firstWhere('serial', 'A')['presence']);

        $this->travel(10)->minutes();
        $offline = $this->withToken($ctx['token'])->getJson('/api/v1/status');
        $offline->assertJsonPath('agents.0.presence', 'offline');
        $this->assertSame('offline', collect($offline->json('devices'))->firstWhere('serial', 'A')['presence']);
    }

    public function test_owner_can_rename_site_and_move_computer(): void
    {
        $ctx = $this->enrolled();
        $this->heartbeat($ctx, [['id' => 'android:a', 'serial' => 'A', 'state' => 'device']]);
        $site = Site::firstOrFail();

        $this->withToken($ctx['token'])->patchJson('/api/v1/sites/'.$site->id, ['name' => 'Büro Nord'])->assertOk()->assertJsonPath('site.name', 'Büro Nord');
        $this->withToken($ctx['token'])->patchJson('/api/v1/agents/'.$ctx['agent'], ['name' => 'Empfang-PC', 'site_name' => 'Lager'])
            ->assertOk()->assertJsonPath('agent.name', 'Empfang-PC')->assertJsonPath('agent.site.name', 'Lager');

        $agent = Agent::findOrFail($ctx['agent']);
        $this->assertNotSame($site->id, $agent->site_id);
        $this->assertSame($agent->site_id, $agent->devices()->firstOrFail()->site_id);
        $this->assertSame(['Lager'], Site::where('user_id', $ctx['user']->id)->pluck('name')->all(), 'The emptied site is removed.');

        // A later sign-in of the client keeps working with the same token holder.
        $this->heartbeat($ctx, [['id' => 'android:a', 'serial' => 'A', 'state' => 'device']]);
    }

    public function test_other_users_cannot_rename(): void
    {
        $ctx = $this->enrolled();
        $other = $this->postJson('/api/v1/auth/register', [
            'name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();

        $this->withToken($other['token'])->patchJson('/api/v1/sites/'.Site::firstOrFail()->id, ['name' => 'Fremd'])->assertNotFound();
        $this->withToken($other['token'])->patchJson('/api/v1/agents/'.$ctx['agent'], ['name' => 'Fremd'])->assertNotFound();
        $this->assertSame('Andock-Client', Agent::findOrFail($ctx['agent'])->name);
    }

    public function test_dashboard_uses_the_login_session_and_exposes_no_token(): void
    {
        $this->withoutVite();
        $ctx = $this->enrolled();
        $this->flushHeaders();

        $this->getJson('/web-api/status')->assertUnauthorized();
        $this->get('/devices')->assertRedirect('/login');

        $this->post('/login', ['email' => 'owner@example.com', 'password' => 'secret-pass'])->assertRedirect('/dashboard');
        $this->assertSame(1, $ctx['user']->apiTokens()->count(), 'Signing in to the dashboard must not create an API token.');

        foreach (['/dashboard', '/devices', '/recordings', '/activity', '/settings'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('data-api-token')->assertSee('csrf-token');
        }
        $this->get('/unknown-page')->assertNotFound();

        $this->getJson('/web-api/status')->assertOk()->assertJsonCount(1, 'agents');
        $this->postJson('/web-api/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'A', 'type' => 'screenshot'])->assertAccepted();
        $this->getJson('/web-api/status')->assertJsonPath('commands.0.type', 'screenshot')->assertJsonPath('commands.0.agent.name', 'Andock-Client');
        $this->patchJson('/web-api/agents/'.$ctx['agent'], ['name' => 'Empfang-PC'])->assertOk();
    }

    public function test_uploaded_screenshot_is_listed_and_served_inline_with_a_safe_type(): void
    {
        Storage::fake('local');
        $ctx = $this->enrolled();
        $png = UploadedFile::fake()->createWithContent('Andock Server Screenshot.png', '<html><script>alert(1)</script></html>');

        $id = $this->withToken($ctx['agentToken'])->post('/api/v1/recordings', [
            'recording' => $png, 'name' => 'Andock Server Screenshot.png', 'device_id' => 'A',
            'sha256' => hash_file('sha256', $png->getRealPath()), 'reason' => 'screenshot',
        ], ['Accept' => 'application/json'])->assertCreated()->json('recording.id');

        $this->assertSame('screenshot', Recording::findOrFail($id)->reason);
        $this->flushHeaders();
        $this->actingAs($ctx['user']);
        $this->getJson('/web-api/recordings')->assertOk()->assertJsonPath('recordings.total', 1);

        $inline = $this->get('/recordings/'.$id.'/download?inline=1')->assertOk();
        $this->assertSame('image/png', $inline->headers->get('Content-Type'));
        $this->assertSame('nosniff', $inline->headers->get('X-Content-Type-Options'));
        $this->assertStringStartsNotWith('attachment', (string) $inline->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get('/recordings/'.$id.'/download')->headers->get('Content-Disposition'));
    }

    public function test_command_results_become_the_last_known_data_of_the_device(): void
    {
        $this->withoutVite();
        $ctx = $this->enrolled();
        $this->heartbeat($ctx, [['id' => 'android:a', 'serial' => 'A', 'name' => 'Galaxy', 'state' => 'device', 'connection' => 'usb']]);
        $device = \App\Models\Device::firstOrFail();

        $results = [
            'device_info' => ['battery' => ['level' => 82], 'android' => '14'],
            'sensor_snapshot' => ['sensors' => ['Light' => ['values' => [340]]]],
            'list_cameras' => [['id' => '0', 'facing' => 'back', 'role' => 'main', 'max_size' => '4032x3024']],
        ];
        foreach ($results as $type => $result) {
            $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'A', 'type' => $type])->assertAccepted();
            $next = $this->withToken($ctx['agentToken'])->getJson('/api/v1/agents/'.$ctx['agent'].'/commands/next')->assertOk()->json('command');
            $this->assertSame($type, $next['type']);
            $this->withToken($ctx['agentToken'])->postJson('/api/v1/commands/'.$next['id'].'/result', ['status' => 'succeeded', 'result' => $result])->assertOk();
        }
        // A failed command leaves the stored data untouched.
        $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'A', 'type' => 'device_info'])->assertAccepted();
        $failed = $this->withToken($ctx['agentToken'])->getJson('/api/v1/agents/'.$ctx['agent'].'/commands/next')->json('command');
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/commands/'.$failed['id'].'/result', ['status' => 'failed', 'error' => 'offline'])->assertOk();

        $detail = $this->withToken($ctx['token'])->getJson('/api/v1/devices/'.$device->id)->assertOk();
        $detail->assertJsonPath('device.info.battery.level', 82)->assertJsonPath('device.sensors.sensors.Light.values.0', 340)
            ->assertJsonPath('device.cameras.0.facing', 'back')->assertJsonPath('device.presence', 'online')
            ->assertJsonPath('device.agent.presence', 'online')->assertJsonCount(4, 'commands')->assertJsonMissingPath('device.payload');
        $this->assertNotNull($detail->json('device.info_at'));

        // The list carries the summary only.
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertJsonPath('devices.0.info.battery.level', 82)->assertJsonMissingPath('devices.0.sensors');

        $other = $this->postJson('/api/v1/auth/register', [
            'name' => 'Other', 'email' => 'other@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $this->withToken($other['token'])->getJson('/api/v1/devices/'.$device->id)->assertNotFound();

        $this->flushHeaders();
        $this->get('/devices/'.$device->id)->assertRedirect('/login');
        $this->actingAs($ctx['user']);
        $this->get('/devices/'.$device->id)->assertOk()->assertSee('Galaxy');
        $this->getJson('/web-api/devices/'.$device->id)->assertOk()->assertJsonPath('device.serial', 'A');
        $this->get('/devices/99999')->assertNotFound();
    }

    public function test_next_command_can_wait_for_a_command_when_long_polling_is_enabled(): void
    {
        $ctx = $this->enrolled();
        $url = '/api/v1/agents/'.$ctx['agent'].'/commands/next';

        $started = microtime(true);
        $this->withToken($ctx['agentToken'])->getJson($url.'?wait=20')->assertOk()->assertJsonPath('command', null);
        $this->assertLessThan(0.5, microtime(true) - $started, 'Long polling is off by default.');

        config(['andock.long_poll_seconds' => 1]);
        $started = microtime(true);
        $this->withToken($ctx['agentToken'])->getJson($url.'?wait=20')->assertOk()->assertJsonPath('command', null);
        $this->assertGreaterThanOrEqual(1.0, microtime(true) - $started);

        $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'A', 'type' => 'screenshot'])->assertAccepted();
        $started = microtime(true);
        $this->withToken($ctx['agentToken'])->getJson($url.'?wait=20')->assertOk()->assertJsonPath('command.type', 'screenshot');
        $this->assertLessThan(0.5, microtime(true) - $started);
    }
}

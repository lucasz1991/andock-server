<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Command;
use App\Models\Device;
use App\Models\PairingCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A phone reports to the server by itself, next to or instead of the computer it is attached to. */
class DirectRouteTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'f3a1c0de-phone-id';

    private const OFFER = "v=0\r\no=- 1 2 IN IP4 127.0.0.1\r\ns=-";

    /** @return array{token: string, agent: int, agentToken: string} */
    private function enrolled(string $email = 'owner@example.com', string $agentKey = 'agent-one'): array
    {
        $auth = $this->postJson('/api/v1/auth/register', [
            'name' => 'Owner', 'email' => $email, 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $enrollment = $this->withToken($auth['token'])->postJson('/api/v1/agents/enroll', [
            'agent_id' => $agentKey, 'name' => 'Empfang-PC', 'site_name' => 'Büro',
        ])->assertCreated()->json();

        return ['token' => $auth['token'], 'agent' => $enrollment['agent_id'], 'agentToken' => $enrollment['token']];
    }

    private function computerReports(array $ctx, string $state = 'device'): void
    {
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", [
            'devices' => [['id' => self::PHONE, 'serial' => 'R58N', 'name' => 'Eingang', 'model' => 'SM-G985F', 'state' => $state, 'connection' => 'usb']],
            'capabilities' => ['device_info', 'list_cameras', 'screenshot', 'live_start', 'live_stop', 'monitoring_start'],
        ])->assertOk();
    }

    /** @return array{agent: int, token: string, device: string} */
    private function paired(array $ctx, array $ask): array
    {
        $code = $this->withToken($ctx['token'])->postJson('/api/v1/pairing-codes', $ask)->assertCreated()->json('code');
        $pair = $this->postJson('/api/v1/pair', ['code' => $code, 'name' => 'Galaxy', 'model' => 'SM-G985F'])->assertCreated()->json();

        return ['agent' => $pair['agent_id'], 'token' => $pair['token'], 'device' => $pair['device_id']];
    }

    private function phoneReports(array $phone, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($phone['token'])->postJson("/api/v1/agents/{$phone['agent']}/heartbeat", [
            'devices' => [['id' => $phone['device'], 'name' => 'Galaxy', 'model' => 'SM-G985F', 'state' => 'device', 'connection' => 'direct', 'network' => 'mobile'] + $extra],
            'meta' => ['app_version' => '0.3.0', 'platform' => 'android'],
            'capabilities' => ['status', 'device_info', 'list_cameras', 'live_start', 'live_stop'],
        ])->assertOk();
    }

    public function test_code_is_readable_short_lived_and_works_once(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $device = Device::firstOrFail();

        $made = $this->withToken($ctx['token'])->postJson('/api/v1/pairing-codes', ['device' => $device->id])->assertCreated();
        $code = $made->json('code');
        $this->assertMatchesRegularExpression('/^['.PairingCode::ALPHABET.']{4}-['.PairingCode::ALPHABET.']{4}$/', $code);
        $this->assertStringStartsWith('andock://pair?u=http%3A%2F%2F', $made->json('link'));
        $this->assertStringEndsWith('&c='.str_replace('-', '', $code), $made->json('link'));
        // On the public address the link carries the configured one, whatever the proxy passes on.
        config(['app.url' => 'https://andock.example.test']);
        $this->withToken($ctx['token'])->postJson('http://andock.example.test/api/v1/pairing-codes', ['device' => $device->id])->assertCreated()
            ->assertJsonPath('server', 'https://andock.example.test');
        $this->withToken($ctx['token'])->postJson('http://127.0.0.1:8000/api/v1/pairing-codes', ['device' => $device->id])->assertCreated()
            ->assertJsonPath('server', 'http://127.0.0.1:8000');
        // Only its hash is kept.
        $this->assertDatabaseMissing('pairing_codes', ['code_hash' => $code]);
        $this->assertSame(64, strlen(PairingCode::firstOrFail()->code_hash));
        $this->assertSame(3, PairingCode::count());

        // Typed in lower case and with spaces, it is the same code.
        $pair = $this->postJson('/api/v1/pair', ['code' => ' '.strtolower(str_replace('-', ' ', $code)).' ', 'model' => 'SM-G985F'])->assertCreated();
        $pair->assertJsonPath('device_id', self::PHONE)->assertJsonPath('site_name', 'Büro')->assertJsonPath('name', 'Eingang');
        $this->assertSame(64, strlen($pair->json('token')));
        $phone = Agent::findOrFail($pair->json('agent_id'));
        $this->assertTrue($phone->isPhone());
        $this->assertSame(self::PHONE, $phone->device_key);
        $this->assertTrue(AuditLog::where('action', 'agent.paired')->where('agent_id', $phone->id)->exists());

        $this->postJson('/api/v1/pair', ['code' => $code])->assertStatus(422)->assertJsonPath('message', 'Der Kopplungscode ist ungültig oder abgelaufen. Erzeuge einen neuen.');
        $this->postJson('/api/v1/pair', ['code' => 'ZZZZ-ZZZZ'])->assertStatus(422);
    }

    public function test_expired_and_foreign_codes_are_refused(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $code = $this->withToken($ctx['token'])->postJson('/api/v1/pairing-codes', ['device' => Device::firstOrFail()->id])->assertCreated()->json('code');
        $this->travel(PairingCode::SECONDS + 1)->seconds();
        $this->postJson('/api/v1/pair', ['code' => $code])->assertStatus(422);
        $this->travelBack();

        $other = $this->enrolled('other@example.com', 'agent-two');
        $this->withToken($other['token'])->postJson('/api/v1/pairing-codes', ['device' => Device::firstOrFail()->id])->assertNotFound();
        $this->withToken($other['token'])->postJson('/api/v1/pairing-codes', ['agent_id' => $ctx['agent'], 'device_key' => self::PHONE])->assertNotFound();
        $this->withToken($other['token'])->postJson('/api/v1/pairing-codes', [])->assertStatus(422);
        $this->flushHeaders()->postJson('/api/v1/pairing-codes', ['site_id' => 1])->assertUnauthorized();
    }

    public function test_two_routes_show_as_one_device_and_the_computer_comes_first(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        // Andock at the site asks for the phone it has in front of it.
        $phone = $this->paired($ctx, ['agent_id' => $ctx['agent'], 'device_key' => self::PHONE]);
        $this->phoneReports($phone, ['info' => ['battery' => ['level' => 81]]])->assertJsonPath('route', 'standby')->assertJsonPath('site_name', 'Büro');

        $status = $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk();
        $status->assertJsonCount(1, 'devices')->assertJsonCount(1, 'agents')->assertJsonCount(1, 'phones')
            ->assertJsonPath('agents.0.kind', 'computer')->assertJsonPath('phones.0.kind', 'phone')
            ->assertJsonPath('sites.0.agents_count', 1)->assertJsonPath('sites.0.devices_count', 1)
            ->assertJsonPath('devices.0.agent_id', $ctx['agent'])->assertJsonPath('devices.0.connection', 'usb')->assertJsonPath('devices.0.presence', 'online')
            ->assertJsonPath('devices.0.name', 'Eingang')->assertJsonPath('devices.0.info.battery.level', 81)
            ->assertJsonCount(2, 'devices.0.routes')
            ->assertJsonPath('devices.0.routes.0.kind', 'computer')->assertJsonPath('devices.0.routes.0.active', true)
            ->assertJsonPath('devices.0.routes.1.kind', 'phone')->assertJsonPath('devices.0.routes.1.active', false)
            ->assertJsonPath('devices.0.routes.1.connection', 'direct')->assertJsonPath('devices.0.routes.1.network', 'mobile')
            ->assertJsonPath('devices.0.routes.1.presence', 'online');
        $this->assertStringNotContainsString('token_hash', $status->getContent());

        // A live picture goes to the computer while it is there.
        $live = $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $phone['agent'], 'device_id' => self::PHONE, 'type' => 'live_start', 'payload' => ['sdp' => self::OFFER]])->assertStatus(202);
        $live->assertJsonPath('command.agent_id', $ctx['agent'])->assertJsonPath('command.device_id', 'R58N');
    }

    public function test_direct_route_takes_over_when_the_computer_is_gone(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $phone = $this->paired($ctx, ['device' => Device::firstOrFail()->id]);
        $this->phoneReports($phone);
        $computerRow = Device::where('agent_id', $ctx['agent'])->firstOrFail();

        // The cable is pulled: the computer still reports, but not this phone.
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", ['devices' => []])->assertOk();
        $this->phoneReports($phone)->assertJsonPath('route', 'active');
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonCount(1, 'devices')->assertJsonPath('devices.0.presence', 'online')->assertJsonPath('devices.0.connection', 'direct')
            ->assertJsonPath('devices.0.agent_id', $phone['agent'])->assertJsonPath('devices.0.name', 'Eingang')
            ->assertJsonPath('devices.0.routes.0.kind', 'phone')->assertJsonPath('devices.0.routes.0.active', true)
            ->assertJsonPath('devices.0.routes.1.presence', 'offline');

        // The dashboard still addresses the computer; the offer reaches the phone, by the id the phone knows.
        $id = $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'R58N', 'type' => 'live_start', 'payload' => ['sdp' => self::OFFER]])
            ->assertStatus(202)->assertJsonPath('command.agent_id', $phone['agent'])->assertJsonPath('command.device_id', self::PHONE)->json('command.id');
        $next = $this->withToken($phone['token'])->getJson("/api/v1/agents/{$phone['agent']}/commands/next")->assertOk();
        $this->assertSame($id, $next->json('command.id'));
        $this->assertSame(self::OFFER, $next->json('command.payload.sdp'));
        $this->withToken($phone['token'])->postJson("/api/v1/commands/$id/result", ['status' => 'succeeded', 'result' => ['type' => 'answer', 'sdp' => "v=0\r\nanswer"]])->assertOk();
        $this->withToken($ctx['token'])->getJson("/api/v1/commands/$id")->assertOk()->assertJsonPath('command.result.sdp', "v=0\r\nanswer");

        // What only the computer can do waits for the computer.
        $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $phone['agent'], 'device_id' => self::PHONE, 'type' => 'screenshot'])
            ->assertStatus(202)->assertJsonPath('command.agent_id', $ctx['agent'])->assertJsonPath('command.device_id', 'R58N');

        // The data the phone delivers shows on the device, whichever row the address names.
        $info = $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'R58N', 'type' => 'device_info'])->json('command.id');
        $this->withToken($phone['token'])->postJson("/api/v1/commands/$info/result", ['status' => 'succeeded', 'result' => ['battery' => ['level' => 55], 'source' => 'app']])->assertOk();
        $cameras = $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'R58N', 'type' => 'list_cameras'])->json('command.id');
        $this->withToken($phone['token'])->postJson("/api/v1/commands/$cameras/result", ['status' => 'succeeded', 'result' => [['id' => '0', 'facing' => 'back']]])->assertOk();
        $page = $this->withToken($ctx['token'])->getJson("/api/v1/devices/{$computerRow->id}")->assertOk();
        $page->assertJsonPath('device.info.battery.level', 55)->assertJsonPath('device.cameras.0.facing', 'back')
            ->assertJsonPath('device.agent.kind', 'phone')->assertJsonPath('device.agent.presence', 'online')
            ->assertJsonCount(2, 'device.routes')->assertJsonCount(4, 'commands');
        $this->assertStringNotContainsString('token_hash', $page->getContent());

        // The page in the browser opens under either row and is titled after the phone.
        $this->flushHeaders()->post('/login', ['email' => 'owner@example.com', 'password' => 'secret-pass']);
        $phoneRow = Device::where('agent_id', $phone['agent'])->firstOrFail();
        $this->get("/devices/{$phoneRow->id}")->assertOk()->assertSee('<title>Eingang', false);
        $this->get("/devices/{$computerRow->id}")->assertOk()->assertSee('<title>Eingang', false);
    }

    public function test_the_phone_app_watches_by_itself_when_it_carries_the_device(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $phone = $this->paired($ctx, ['device' => Device::firstOrFail()->id]);
        // The computer once watched this phone; its last state must not hide what the phone reports now.
        Device::where('agent_id', $ctx['agent'])->update(['monitoring' => ['armed' => false, 'areas' => []], 'monitoring_at' => now()->subMinutes(10)]);
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", ['devices' => []])->assertOk();

        $this->withToken($phone['token'])->postJson("/api/v1/agents/{$phone['agent']}/heartbeat", [
            'devices' => [['id' => $phone['device'], 'name' => 'Galaxy', 'state' => 'device', 'connection' => 'direct']],
            'capabilities' => ['status', 'device_info', 'list_cameras', 'live_start', 'live_stop', 'monitoring_start', 'monitoring_stop', 'monitoring_config'],
            'monitoring' => [['device' => $phone['device'], 'armed' => true, 'recording' => false, 'source' => 'app', 'areas' => [['name' => 'Bild', 'enabled' => true, 'kinds' => ['persons', 'motion']]], 'lead' => 3, 'tail' => 5]],
        ])->assertOk()->assertJsonPath('route', 'active');

        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('devices.0.agent_id', $phone['agent'])
            ->assertJsonPath('devices.0.monitoring.armed', true)->assertJsonPath('devices.0.monitoring.source', 'app')
            ->assertJsonPath('devices.0.monitoring.areas.0.kinds', ['persons', 'motion']);

        // Start, stop and rules go to the phone, by the id it knows, even when the address names the computer's row.
        foreach (['monitoring_stop', 'monitoring_start'] as $type) {
            $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'device_id' => 'R58N', 'type' => $type])
                ->assertStatus(202)->assertJsonPath('command.agent_id', $phone['agent'])->assertJsonPath('command.device_id', self::PHONE);
        }

        // Back at the computer, the computer watches again and its state wins.
        $this->computerReports($ctx);
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", [
            'devices' => [['id' => self::PHONE, 'serial' => 'R58N', 'name' => 'Eingang', 'state' => 'device', 'connection' => 'usb']],
            'monitoring' => [['device' => self::PHONE, 'armed' => true, 'recording' => true, 'areas' => [], 'lead' => 2, 'tail' => 9]],
        ])->assertOk();
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('devices.0.agent_id', $ctx['agent'])
            ->assertJsonPath('devices.0.monitoring.recording', true)->assertJsonPath('devices.0.monitoring.tail', 9);
    }

    public function test_a_phone_speaks_only_for_itself(): void
    {
        $ctx = $this->enrolled();
        $phone = $this->paired($ctx, ['site_id' => 1]);
        $this->assertSame(64, strlen($phone['device']));

        $this->withToken($phone['token'])->postJson("/api/v1/agents/{$phone['agent']}/heartbeat", ['devices' => [
            ['id' => 'someone-else', 'state' => 'device', 'serial' => 'X1'],
            ['id' => $phone['device'], 'name' => 'Galaxy', 'state' => 'device', 'connection' => 'usb', 'serial' => 'spoofed', 'host' => '10.0.0.9'],
        ]])->assertOk()->assertJsonPath('route', 'active');
        $rows = Device::where('agent_id', $phone['agent'])->get();
        $this->assertCount(1, $rows);
        $this->assertSame([$phone['device'], 'direct', null, null], [$rows[0]->device_id, $rows[0]->connection, $rows[0]->serial, $rows[0]->host]);

        // A device without a computer is listed with its direct route alone.
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonCount(1, 'devices')->assertJsonPath('devices.0.connection', 'direct')->assertJsonPath('devices.0.presence', 'online')->assertJsonCount(1, 'devices.0.routes');

        // Another agent's commands stay out of reach, and a computer cannot take over the phone's key.
        $foreign = Command::create(['id' => (string) \Illuminate\Support\Str::uuid(), 'site_id' => 1, 'agent_id' => $ctx['agent'], 'type' => 'device_info', 'device_id' => 'A1']);
        $this->withToken($phone['token'])->postJson("/api/v1/commands/{$foreign->id}/result", ['status' => 'succeeded'])->assertUnauthorized();
        $this->withToken($ctx['token'])->postJson('/api/v1/agents/enroll', ['agent_id' => Agent::findOrFail($phone['agent'])->agent_id, 'name' => 'PC', 'site_name' => 'Büro'])->assertStatus(409);
    }

    public function test_pairing_again_replaces_the_access_and_revoking_ends_it(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $first = $this->paired($ctx, ['device' => Device::firstOrFail()->id]);
        $second = $this->paired($ctx, ['device' => Device::firstOrFail()->id]);
        $this->assertSame($first['agent'], $second['agent']);
        $this->withToken($first['token'])->postJson("/api/v1/agents/{$first['agent']}/heartbeat", [])->assertUnauthorized();
        $this->phoneReports($second);

        $other = $this->enrolled('other@example.com', 'agent-two');
        $this->withToken($other['token'])->deleteJson("/api/v1/agents/{$second['agent']}")->assertNotFound();
        $this->withToken($ctx['token'])->deleteJson("/api/v1/agents/{$ctx['agent']}")->assertStatus(422);
        $this->withToken($ctx['token'])->deleteJson("/api/v1/agents/{$second['agent']}")->assertOk();

        $this->withToken($second['token'])->postJson("/api/v1/agents/{$second['agent']}/heartbeat", [])->assertUnauthorized();
        $this->assertSame(0, Device::where('connection', 'direct')->count());
        $this->assertTrue(AuditLog::where('action', 'agent.revoked')->exists());
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()->assertJsonCount(1, 'devices')->assertJsonCount(0, 'phones')->assertJsonCount(1, 'devices.0.routes');
    }

    public function test_an_installation_that_pairs_elsewhere_leaves_no_second_access(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $pair = fn (array $ask, string $install) => $this->postJson('/api/v1/pair', [
            'code' => $this->withToken($ctx['token'])->postJson('/api/v1/pairing-codes', $ask)->assertCreated()->json('code'), 'install_id' => $install,
        ])->assertCreated()->json();

        $new = $pair(['site_id' => 1], 'install-a');
        $other = $pair(['site_id' => 1], 'install-b');
        $bound = $pair(['device' => Device::firstOrFail()->id], 'install-a');

        $this->assertNotSame($new['agent_id'], $bound['agent_id']);
        $this->assertNull(Agent::find($new['agent_id']));
        $this->assertNotNull(Agent::find($other['agent_id']));
        $this->withToken($new['token'])->postJson("/api/v1/agents/{$new['agent_id']}/heartbeat", [])->assertUnauthorized();
        $this->withToken($bound['token'])->postJson("/api/v1/agents/{$bound['agent_id']}/heartbeat", [])->assertOk();
        $this->assertStringNotContainsString('install-a', $this->withToken($ctx['token'])->getJson('/api/v1/status')->getContent());

        // Someone else's phone with the same id is not touched.
        $stranger = $this->enrolled('other@example.com', 'agent-two');
        $code = $this->withToken($stranger['token'])->postJson('/api/v1/pairing-codes', ['site_id' => 2])->assertCreated()->json('code');
        $this->postJson('/api/v1/pair', ['code' => $code, 'install_id' => 'install-a'])->assertCreated();
        $this->assertNotNull(Agent::find($bound['agent_id']));
    }

    public function test_the_phone_moves_with_its_computer_to_another_site(): void
    {
        $ctx = $this->enrolled();
        $this->computerReports($ctx);
        $phone = $this->paired($ctx, ['device' => Device::firstOrFail()->id]);
        $this->phoneReports($phone);

        $this->withToken($ctx['token'])->patchJson("/api/v1/agents/{$ctx['agent']}", ['site_name' => 'Lager'])->assertOk();
        $status = $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk();
        $status->assertJsonCount(1, 'sites')->assertJsonPath('sites.0.name', 'Lager')->assertJsonCount(1, 'devices')->assertJsonCount(2, 'devices.0.routes');
        $this->phoneReports($phone)->assertJsonPath('site_name', 'Lager');
    }
}

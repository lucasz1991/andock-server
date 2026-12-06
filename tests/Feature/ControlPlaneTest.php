<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlPlaneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.andock.bootstrap_token' => 'bootstrap-test', 'services.andock.admin_token' => 'admin-test']);
    }

    public function test_agent_can_enroll_heartbeat_receive_and_complete_a_command(): void
    {
        $enrollment = $this->postJson('/api/v1/agents/enroll', [
            'bootstrap_token' => 'bootstrap-test', 'agent_id' => 'agent-test', 'name' => 'Test-Agent', 'site_name' => 'Test-Standort',
        ])->assertCreated()->json();

        $headers = ['Authorization' => 'Bearer '.$enrollment['token']];
        $this->postJson('/api/v1/agents/'.$enrollment['agent_id'].'/heartbeat', [
            'devices' => [['id' => 'android:test', 'serial' => 'ABC', 'state' => 'device', 'connection' => 'usb']],
        ], $headers)->assertOk()->assertJsonPath('ok', true);

        $command = $this->withHeaders(['X-Andock-Admin-Token' => 'admin-test'])->postJson('/api/v1/commands', [
            'agent_id' => $enrollment['agent_id'], 'device_id' => 'ABC', 'type' => 'device_info', 'payload' => ['serial' => 'ABC'],
        ])->assertAccepted()->json('command');

        $next = $this->withHeaders($headers)->getJson('/api/v1/agents/'.$enrollment['agent_id'].'/commands/next')->assertOk()->json('command');
        $this->assertSame($command['id'], $next['id']);

        $this->withHeaders($headers)->postJson('/api/v1/commands/'.$next['id'].'/result', [
            'status' => 'succeeded', 'result' => ['model' => 'Pixel'],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('succeeded', Command::find($next['id'])->status);
        $this->assertSame(1, Agent::first()->devices()->count());
    }

    public function test_admin_status_requires_the_admin_token(): void
    {
        $this->getJson('/api/v1/status')->assertUnauthorized();
        $this->withHeaders(['X-Andock-Admin-Token' => 'admin-test'])->getJson('/api/v1/status')->assertOk()->assertJsonStructure(['sites', 'agents', 'devices', 'commands']);
    }
}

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
    }

    public function test_agent_can_enroll_heartbeat_receive_and_complete_a_command(): void
    {
        $auth = $this->postJson('/api/v1/auth/register', ['name' => 'Test User', 'email' => 'test@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])->assertCreated()->json();
        $headers = ['Authorization' => 'Bearer '.$auth['token']];
        $enrollment = $this->withHeaders($headers)->postJson('/api/v1/agents/enroll', ['agent_id' => 'agent-test', 'name' => 'Test-Agent', 'site_name' => 'Test-Standort'])->assertCreated()->json();

        $agentHeaders = ['Authorization' => 'Bearer '.$enrollment['token']];
        $this->postJson('/api/v1/agents/'.$enrollment['agent_id'].'/heartbeat', [
            'devices' => [['id' => 'android:test', 'serial' => 'ABC', 'state' => 'device', 'connection' => 'usb']],
        ], $agentHeaders)->assertOk()->assertJsonPath('ok', true);

        $command = $this->withHeaders($headers)->postJson('/api/v1/commands', [
            'agent_id' => $enrollment['agent_id'], 'device_id' => 'ABC', 'type' => 'device_info', 'payload' => ['serial' => 'ABC'],
        ])->assertAccepted()->json('command');

        $next = $this->withHeaders($agentHeaders)->getJson('/api/v1/agents/'.$enrollment['agent_id'].'/commands/next')->assertOk()->json('command');
        $this->assertSame($command['id'], $next['id']);

        $this->withHeaders($agentHeaders)->postJson('/api/v1/commands/'.$next['id'].'/result', [
            'status' => 'succeeded', 'result' => ['model' => 'Pixel'],
        ])->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('succeeded', Command::find($next['id'])->status);
        $this->assertSame(1, Agent::first()->devices()->count());
    }

    public function test_user_status_requires_a_personal_session(): void
    {
        $this->getJson('/api/v1/status')->assertUnauthorized();
        $auth = $this->postJson('/api/v1/auth/register', ['name' => 'Status User', 'email' => 'status@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])->assertCreated()->json();
        $this->withToken($auth['token'])->getJson('/api/v1/status')->assertOk()->assertJsonStructure(['sites', 'agents', 'devices', 'commands']);
    }
}

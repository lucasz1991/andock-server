<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ControlPlaneTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_can_enroll_heartbeat_receive_and_complete_a_command(): void
    {
        $auth = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User', 'email' => 'test@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $headers = ['Authorization' => 'Bearer '.$auth['token']];
        $enrollment = $this->withHeaders($headers)->postJson('/api/v1/agents/enroll', [
            'agent_id' => 'agent-test', 'name' => 'Test-Agent', 'site_name' => 'Test-Standort',
        ])->assertCreated()->json();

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
        $auth = $this->postJson('/api/v1/auth/register', [
            'name' => 'Status User', 'email' => 'status@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $this->withHeaders(['Authorization' => 'Bearer '.$auth['token']])->getJson('/api/v1/status')->assertOk()->assertJsonStructure(['sites', 'agents', 'devices', 'commands']);
    }

    public function test_users_only_see_their_own_agents(): void
    {
        $alice = $this->postJson('/api/v1/auth/register', [
            'name' => 'Alice', 'email' => 'alice@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();
        $bob = $this->postJson('/api/v1/auth/register', [
            'name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated()->json();

        $this->withToken($alice['token'])->postJson('/api/v1/agents/enroll', [
            'agent_id' => 'alice-agent', 'name' => 'Alice Agent', 'site_name' => 'Alice Standort',
        ])->assertCreated();

        $this->withToken($bob['token'])->getJson('/api/v1/status')->assertOk()->assertJsonCount(0, 'agents');
        $this->withToken($alice['token'])->getJson('/api/v1/status')->assertOk()->assertJsonCount(1, 'agents');
    }

    public function test_existing_user_can_log_in_again(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Login User', 'email' => 'login@example.com', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
        ])->assertCreated();

        $this->postJson('/api/v1/auth/login', ['email' => 'login@example.com', 'password' => 'secret-pass'])
            ->assertOk()->assertJsonStructure(['token', 'user']);
    }
}

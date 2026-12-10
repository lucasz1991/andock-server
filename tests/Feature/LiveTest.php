<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveTest extends TestCase
{
    use RefreshDatabase;

    /** Laravel trims request strings, so both ends restore the final line break of a description. */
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

    public function test_offer_reaches_the_computer_with_ice_servers_and_the_answer_comes_back(): void
    {
        config(['andock.ice_servers' => [['urls' => ['stun:stun.example.test:3478']]]]);
        $ctx = $this->enrolled();

        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('live.ice_servers.0.urls.0', 'stun:stun.example.test:3478');

        $queued = $this->withToken($ctx['token'])->postJson('/api/v1/commands', [
            'agent_id' => $ctx['agent'], 'device_id' => 'A1', 'type' => 'live_start', 'payload' => ['sdp' => self::OFFER, 'extra' => 'dropped'],
        ])->assertStatus(202)->assertJsonPath('command.payload.sdp', null);
        $id = $queued->json('command.id');
        $command = Command::findOrFail($id);
        $this->assertSame(['sdp' => self::OFFER, 'ice_servers' => [['urls' => ['stun:stun.example.test:3478']]]], $command->payload);
        $this->assertTrue($command->expires_at->lessThanOrEqualTo(now()->addSeconds(46)));

        $next = $this->withToken($ctx['agentToken'])->getJson("/api/v1/agents/{$ctx['agent']}/commands/next")->assertOk();
        $this->assertSame(self::OFFER, $next->json('command.payload.sdp'));
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/commands/$id/result", [
            'status' => 'succeeded', 'result' => ['type' => 'answer', 'sdp' => "v=0\r\nanswer"],
        ])->assertOk();

        $this->withToken($ctx['token'])->getJson("/api/v1/commands/$id")->assertOk()
            ->assertJsonPath('command.status', 'succeeded')->assertJsonPath('command.result.sdp', "v=0\r\nanswer");
        // Lists leave the session descriptions out.
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('commands.0.result.sdp', null)->assertJsonPath('commands.0.payload.sdp', null);
        $this->assertTrue(AuditLog::where('action', 'live.started')->where('command_id', $id)->exists());
    }

    public function test_relay_access_is_made_per_request_and_ends_by_itself(): void
    {
        config(['andock.ice_servers' => [], 'andock.turn' => ['urls' => ['turn:turn.example.test:3478'], 'secret' => 'shared-secret', 'seconds' => 60]]);
        $ctx = $this->enrolled();
        $valid = function (array $server): void {
            [$until, $label] = explode(':', $server['username'], 2);
            // Never shorter than a live picture may last.
            $this->assertEqualsWithDelta(time() + 600, (int) $until, 5);
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9-]+$/', $label);
            $this->assertSame(base64_encode(hash_hmac('sha1', $server['username'], 'shared-secret', true)), $server['credential']);
            $this->assertSame(['turn:turn.example.test:3478'], $server['urls']);
        };

        $this->flushHeaders()->getJson('/api/v1/live/ice')->assertUnauthorized();
        $ice = $this->withToken($ctx['token'])->getJson('/api/v1/live/ice')->assertOk()->assertJsonPath('relay', true)->assertHeader('Cache-Control', 'no-store, private');
        $valid($ice->json('ice_servers.0'));
        // The status every page polls carries no access.
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()->assertJsonPath('live.relay', true)->assertJsonPath('live.ice_servers', []);

        $id = $this->withToken($ctx['token'])->postJson('/api/v1/commands', [
            'agent_id' => $ctx['agent'], 'device_id' => 'A1', 'type' => 'live_start', 'payload' => ['sdp' => self::OFFER],
        ])->assertStatus(202)->assertJsonMissingPath('command.payload.ice_servers')->json('command.id');
        $next = $this->withToken($ctx['agentToken'])->getJson("/api/v1/agents/{$ctx['agent']}/commands/next")->assertOk();
        $valid($next->json('command.payload.ice_servers.0'));
        // The computer's access stays with the computer.
        $this->withToken($ctx['token'])->getJson("/api/v1/commands/$id")->assertOk()->assertJsonMissingPath('command.payload.ice_servers');
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()->assertJsonMissingPath('commands.0.payload.ice_servers');

        config(['andock.turn.secret' => '']);
        $this->withToken($ctx['token'])->getJson('/api/v1/live/ice')->assertOk()->assertJsonPath('relay', false)->assertJsonPath('ice_servers', []);
    }

    public function test_live_commands_need_a_device_and_a_valid_offer(): void
    {
        $ctx = $this->enrolled();
        $send = fn (array $body) => $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent']] + $body);

        $send(['type' => 'live_start', 'payload' => ['sdp' => self::OFFER]])->assertStatus(422);
        $send(['type' => 'live_start', 'device_id' => 'A1', 'payload' => ['sdp' => 'not an offer']])->assertStatus(422);
        $send(['type' => 'live_start', 'device_id' => 'A1'])->assertStatus(422);
        $send(['type' => 'live_stop'])->assertStatus(422);
        $send(['type' => 'live_stop', 'device_id' => 'A1', 'payload' => ['x' => 1]])->assertStatus(202)->assertJsonPath('command.payload', []);
    }

    public function test_only_the_owner_reads_a_command(): void
    {
        $ctx = $this->enrolled();
        $other = $this->enrolled('other@example.com', 'agent-two');
        $id = $this->withToken($ctx['token'])->postJson('/api/v1/commands', [
            'agent_id' => $ctx['agent'], 'device_id' => 'A1', 'type' => 'live_start', 'payload' => ['sdp' => self::OFFER],
        ])->assertStatus(202)->json('command.id');

        $this->withToken($other['token'])->getJson("/api/v1/commands/$id")->assertNotFound();
        $this->withToken($other['token'])->postJson('/api/v1/commands', [
            'agent_id' => $ctx['agent'], 'device_id' => 'A1', 'type' => 'live_start', 'payload' => ['sdp' => self::OFFER],
        ])->assertForbidden();
    }
}

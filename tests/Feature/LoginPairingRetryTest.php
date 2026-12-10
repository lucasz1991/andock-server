<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

/**
 * A phone signs in while something else writes to the database. Without the surrounding transaction
 * of RefreshDatabase, because a transaction only starts over when it is the outermost one.
 */
class LoginPairingRetryTest extends TestCase
{
    use DatabaseMigrations;

    private const LOCKED = 'SQLSTATE[HY000]: General error: 5 database is locked';

    /** Lets the first writes of an agent fail the way SQLite refuses a read that turns into a write. Returns the count of tries. */
    private function lock(int $times): \Closure
    {
        $writes = 0;
        Agent::saving(function () use (&$writes, $times) {
            if (++$writes <= $times) throw new \PDOException(self::LOCKED);
        });

        return function () use (&$writes): int {
            return $writes;
        };
    }

    private function login(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/pair/login', ['email' => 'owner@example.com', 'password' => 'secret-pass', 'model' => 'SM-G985F', 'install_id' => 'install-a']);
    }

    public function test_a_write_in_between_starts_the_sign_in_over(): void
    {
        // No site yet: the one made before the refused write must not stay behind a second time.
        $user = User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret-pass']);
        $writes = $this->lock(2);

        $made = $this->login()->assertCreated()->assertJsonPath('site_name', 'Mein Standort');
        $this->assertSame(3, $writes());
        $this->assertSame($made->json('agent_id'), Agent::sole()->id);
        $this->assertSame(Site::where('user_id', $user->id)->sole()->id, Agent::sole()->site_id);
        $this->assertSame(1, AuditLog::where('action', 'agent.paired')->count());
        $this->withToken($made->json('token'))->postJson("/api/v1/agents/{$made->json('agent_id')}/heartbeat", [
            'devices' => [['id' => $made->json('device_id'), 'state' => 'device', 'connection' => 'direct']], 'capabilities' => ['status'],
        ])->assertOk();
    }

    public function test_a_database_that_stays_locked_leaves_nothing_behind(): void
    {
        User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'secret-pass']);
        $writes = $this->lock(99);

        $this->login()->assertStatus(500);
        $this->assertSame(3, $writes(), 'It gives up after three tries.');
        $this->assertSame([0, 0, 0], [Agent::count(), Site::count(), AuditLog::count()]);
    }
}

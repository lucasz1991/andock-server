<?php

namespace Tests\Feature;

use App\Models\Command;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RecordingArchiveTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'android:a/Andock 2026-12-06 10-00-00.mp4';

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

    private function report(array $ctx, array $keys): void
    {
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/index', ['recordings' => array_map(fn ($key) => [
            'key' => $key, 'name' => basename($key), 'device_id' => 'android:a', 'bytes' => 10, 'duration' => 12.5,
            'recorded_at' => '2026-12-06T10:00:00Z', 'reason' => 'Person',
        ], $keys)])->assertOk()->assertJsonPath('count', count($keys));
    }

    /** Sends a file in parts the way the client does. */
    private function upload(array $ctx, string $content, array $start, int $chunk = 4): string
    {
        $start = $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads', $start + ['bytes' => strlen($content), 'sha256' => hash('sha256', $content)])->assertCreated()->json();
        $id = $start['recording']['id'];
        for ($offset = $start['offset']; $offset < strlen($content); $offset += $chunk) {
            $this->call('PUT', '/api/v1/recordings/uploads/'.$id.'?offset='.$offset, [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$ctx['agentToken'], 'HTTP_ACCEPT' => 'application/json'], substr($content, $offset, $chunk))
                ->assertOk()->assertJsonPath('offset', min(strlen($content), $offset + $chunk));
        }
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads/'.$id.'/complete')->assertOk()->assertJsonPath('recording.status', 'available');

        return $id;
    }

    public function test_local_archive_is_listed_and_follows_the_reports(): void
    {
        $ctx = $this->enrolled();
        $second = 'android:a/Andock 2026-12-06 11-00-00.webm';
        $this->report($ctx, [self::KEY, $second]);
        $this->report($ctx, [self::KEY, $second]); // a repeated report adds nothing

        $list = $this->withToken($ctx['token'])->getJson('/api/v1/recordings')->assertOk();
        $list->assertJsonPath('recordings.total', 2)->assertJsonPath('recordings.data.0.status', 'metadata')->assertJsonPath('recordings.data.0.reason', 'Person');

        $this->report($ctx, [$second]); // the first file was deleted at the site
        $this->assertSame([$second], Recording::pluck('local_key')->all());

        $this->withToken($ctx['token'])->getJson('/api/v1/recordings?status=available')->assertJsonPath('recordings.total', 0);
        $this->withToken($ctx['token'])->getJson('/api/v1/recordings?from=2026-12-07T00:00:00Z')->assertJsonPath('recordings.total', 0);
        $this->withToken($ctx['token'])->getJson('/api/v1/recordings?type=video&device_id=android:a&agent_id='.$ctx['agent'])->assertJsonPath('recordings.total', 1);
        $this->withToken($ctx['token'])->getJson('/api/v1/recordings?type=image')->assertJsonPath('recordings.total', 0);
    }

    public function test_requested_recording_is_uploaded_in_parts_and_resumes_after_an_interruption(): void
    {
        Storage::fake('local');
        $ctx = $this->enrolled();
        $this->report($ctx, [self::KEY]);
        $recording = Recording::firstOrFail();

        $this->withToken($ctx['token'])->postJson('/api/v1/recordings/'.$recording->id.'/request')->assertAccepted()->assertJsonPath('recording.status', 'requested');
        $command = $this->withToken($ctx['agentToken'])->getJson('/api/v1/agents/'.$ctx['agent'].'/commands/next')->assertOk()->json('command');
        $this->assertSame('upload_recording', $command['type']);
        $this->assertSame(['recording_id' => $recording->id, 'key' => self::KEY, 'name' => basename(self::KEY)], $command['payload']);

        $content = 'andock-video-data';
        $start = ['name' => basename(self::KEY), 'key' => self::KEY, 'recording_id' => $recording->id, 'bytes' => strlen($content), 'sha256' => hash('sha256', $content)];
        $auth = ['HTTP_AUTHORIZATION' => 'Bearer '.$ctx['agentToken'], 'HTTP_ACCEPT' => 'application/json'];
        $url = '/api/v1/recordings/uploads/'.$recording->id;

        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads', $start)->assertCreated()->assertJsonPath('offset', 0)->assertJsonPath('recording.id', $recording->id);
        $this->call('PUT', $url.'?offset=0', [], [], [], $auth, substr($content, 0, 6))->assertOk()->assertJsonPath('offset', 6);
        // A part that does not continue where the server stands is refused with the right position.
        $this->call('PUT', $url.'?offset=0', [], [], [], $auth, substr($content, 0, 6))->assertStatus(409)->assertJsonPath('offset', 6);
        $this->withToken($ctx['agentToken'])->postJson($url.'/complete')->assertStatus(409)->assertJsonPath('offset', 6);
        $this->assertSame('uploading', $recording->fresh()->status);
        $this->assertSame(35, $recording->fresh()->upload_progress);

        // The connection broke: starting again continues at byte 6.
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads', $start)->assertCreated()->assertJsonPath('offset', 6);
        $this->call('PUT', $url.'?offset=6', [], [], [], $auth, substr($content, 6))->assertOk()->assertJsonPath('offset', strlen($content));
        $this->call('PUT', $url.'?offset='.strlen($content), [], [], [], $auth, 'x')->assertStatus(422);
        $this->withToken($ctx['agentToken'])->postJson($url.'/complete')->assertOk()->assertJsonPath('recording.status', 'available')->assertJsonPath('recording.mime_type', 'video/mp4');

        $stored = $recording->fresh();
        $this->assertSame($content, Storage::disk('local')->get($stored->storage_path));
        Storage::disk('local')->assertMissing('uploads/'.$recording->id.'.part');
        $this->assertSame(1, Recording::count(), 'The upload fills the listed entry instead of adding a second one.');

        // Sending the same file once more is answered without a transfer.
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads', $start)->assertOk()->assertJsonPath('complete', true);
        $this->report($ctx, [self::KEY]);
        $this->assertSame('available', $recording->fresh()->status);
        $this->withToken($ctx['token'])->postJson('/api/v1/recordings/'.$recording->id.'/request')->assertStatus(409);

        // Seeking in the player needs range requests.
        $this->flushHeaders();
        $this->actingAs($ctx['user']);
        $range = $this->get('/recordings/'.$recording->id.'/download?inline=1', ['Range' => 'bytes=0-5'])->assertStatus(206);
        $this->assertSame('video/mp4', $range->headers->get('Content-Type'));
        $this->assertSame('bytes 0-5/'.strlen($content), $range->headers->get('Content-Range'));
    }

    public function test_wrong_checksum_discards_the_upload(): void
    {
        Storage::fake('local');
        $ctx = $this->enrolled();
        $start = $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads', ['name' => 'Andock test.mp4', 'bytes' => 4, 'sha256' => hash('sha256', 'good')])->assertCreated()->json();
        $url = '/api/v1/recordings/uploads/'.$start['recording']['id'];
        $this->call('PUT', $url.'?offset=0', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$ctx['agentToken'], 'HTTP_ACCEPT' => 'application/json'], 'evil')->assertOk();
        $this->withToken($ctx['agentToken'])->postJson($url.'/complete')->assertStatus(422)->assertJsonPath('offset', 0);
        $this->assertSame('uploading', Recording::firstOrFail()->status);
        Storage::disk('local')->assertMissing('uploads/'.$start['recording']['id'].'.part');

        $this->withToken($ctx['agentToken'])->postJson('/api/v1/recordings/uploads', ['name' => 'Andock test.exe', 'bytes' => 4, 'sha256' => hash('sha256', 'good')])->assertStatus(422);
    }

    public function test_failed_upload_command_offers_the_request_again(): void
    {
        $ctx = $this->enrolled();
        $this->report($ctx, [self::KEY]);
        $recording = Recording::firstOrFail();
        $this->withToken($ctx['token'])->postJson('/api/v1/recordings/'.$recording->id.'/request')->assertAccepted();
        $command = $this->withToken($ctx['agentToken'])->getJson('/api/v1/agents/'.$ctx['agent'].'/commands/next')->json('command');
        $this->withToken($ctx['agentToken'])->postJson('/api/v1/commands/'.$command['id'].'/result', ['status' => 'failed', 'error' => 'Datei fehlt'])->assertOk();
        $this->assertSame('metadata', $recording->fresh()->status);
        $this->assertSame('failed', Command::findOrFail($command['id'])->status);

        // The dashboard cannot queue this command type itself.
        $this->withToken($ctx['token'])->postJson('/api/v1/commands', ['agent_id' => $ctx['agent'], 'type' => 'upload_recording'])->assertStatus(422);
    }

    public function test_owner_deletes_the_central_copy_and_others_cannot_touch_it(): void
    {
        Storage::fake('local');
        $ctx = $this->enrolled();
        $other = $this->enrolled('other@example.com', 'agent-two');
        $id = $this->upload($ctx, 'andock-video-data', ['name' => basename(self::KEY), 'key' => self::KEY]);
        $path = Recording::findOrFail($id)->storage_path;
        Storage::disk('local')->assertExists($path);

        $this->withToken($other['token'])->deleteJson('/api/v1/recordings/'.$id)->assertNotFound();
        $this->withToken($other['token'])->postJson('/api/v1/recordings/'.$id.'/request')->assertNotFound();
        $this->withToken($other['agentToken'])->postJson('/api/v1/recordings/uploads/'.$id.'/complete')->assertForbidden();

        $this->flushHeaders();
        $this->actingAs($ctx['user']);
        $this->deleteJson('/web-api/recordings/'.$id)->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, Recording::count());

        // The file still lies at the site: the next report lists it again, and only as metadata.
        $this->flushHeaders();
        $this->report($ctx, [self::KEY]);
        $again = Recording::firstOrFail();
        $this->assertSame('metadata', $again->status);
        $this->withToken($ctx['token'])->deleteJson('/api/v1/recordings/'.$again->id)->assertStatus(409);
    }
}

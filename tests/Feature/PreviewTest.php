<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The computer sends a still picture of each watched phone while somebody looks at the page "Überwachung". */
class PreviewTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'f3a1c0de-phone-id';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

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

    private function beat(array $ctx, string $state = 'device', string $id = self::PHONE): TestResponse
    {
        return $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", [
            'devices' => [['id' => $id, 'serial' => 'R58N', 'name' => 'Eingang', 'state' => $state, 'connection' => 'usb']],
        ])->assertOk();
    }

    private function upload(array $ctx, UploadedFile $image, string $device = 'R58N', array $extra = []): TestResponse
    {
        return $this->withToken($ctx['agentToken'])->post("/api/v1/agents/{$ctx['agent']}/previews", ['device_id' => $device, 'image' => $image] + $extra, ['Accept' => 'application/json']);
    }

    /** Just enough of a PNG for the size check: the signature and the header chunk. */
    private static function png(int $width = 640, int $height = 480, string $tail = ''): UploadedFile
    {
        $ihdr = pack('NN', $width, $height)."\x08\x02\x00\x00\x00";
        $bytes = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr)).pack('N', 0).'IEND'.pack('N', crc32('IEND')).$tail;

        return UploadedFile::fake()->createWithContent('preview.png', $bytes);
    }

    private static function jpeg(int $width = 640, int $height = 480): UploadedFile
    {
        $bytes = "\xFF\xD8\xFF\xC0".pack('n', 17)."\x08".pack('nn', $height, $width)."\x03".str_repeat("\x01\x11\x00", 3)."\xFF\xD9";

        return UploadedFile::fake()->createWithContent('preview.jpg', $bytes);
    }

    public function test_agent_uploads_a_preview_and_the_owner_sees_it(): void
    {
        $ctx = $this->enrolled();
        $this->beat($ctx);
        $row = Device::firstOrFail();
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertJsonPath('devices.0.preview_at', null)->assertJsonPath('devices.0.preview_device_id', null);

        $taken = now()->subSeconds(10)->startOfSecond();
        $this->upload($ctx, self::png(), 'R58N', ['taken_at' => $taken->toIso8601String()])->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('preview_at', $taken->toIso8601String());
        Storage::disk('local')->assertExists("previews/{$row->id}.png");

        $status = $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('devices.0.preview_device_id', $row->id);
        $this->assertSame($taken->getTimestamp(), strtotime($status->json('devices.0.preview_at')));
        $this->assertStringNotContainsString('preview_path', $status->getContent());
        $this->assertStringNotContainsString('previews/', $status->getContent());
        $show = $this->withToken($ctx['token'])->getJson("/api/v1/devices/{$row->id}")->assertOk()->assertJsonPath('device.preview_device_id', $row->id);
        $this->assertStringNotContainsString('preview_path', $show->getContent());

        $image = $this->withToken($ctx['token'])->get("/api/v1/devices/{$row->id}/preview")->assertOk();
        $this->assertSame('image/png', $image->headers->get('Content-Type'));
        $this->assertSame('nosniff', $image->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-cache', (string) $image->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $image->headers->get('Cache-Control'));
        // The address the wall builds from preview_at names one picture, so it may stay cached; an old version may not.
        $version = $this->withToken($ctx['token'])->getJson('/api/v1/status')->json('devices.0.preview_at');
        $cached = $this->withToken($ctx['token'])->get("/api/v1/devices/{$row->id}/preview?v=".urlencode($version))->assertOk();
        $this->assertStringContainsString('max-age=86400', (string) $cached->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $cached->headers->get('Cache-Control'));
        $stale = $this->withToken($ctx['token'])->get("/api/v1/devices/{$row->id}/preview?v=2020-01-01T00:00:00.000000Z")->assertOk();
        $this->assertStringContainsString('no-cache', (string) $stale->headers->get('Cache-Control'));

        // A JPEG replaces the PNG; a time ahead of the clock counts as now. The phone's id works as well as its serial.
        $this->upload($ctx, self::jpeg(), self::PHONE, ['taken_at' => now()->addHour()->toIso8601String()])->assertOk();
        Storage::disk('local')->assertMissing("previews/{$row->id}.png");
        Storage::disk('local')->assertExists("previews/{$row->id}.jpg");
        $this->assertLessThanOrEqual(now()->getTimestamp(), $row->fresh()->preview_at->getTimestamp());
        // A computer clock running behind must not gray out a fresh picture: an old time counts as now as well.
        $this->upload($ctx, self::jpeg(), self::PHONE, ['taken_at' => now()->subMinutes(3)->toIso8601String()])->assertOk();
        $this->assertGreaterThanOrEqual(now()->subSeconds(5)->getTimestamp(), $row->fresh()->preview_at->getTimestamp());

        $this->flushHeaders();
        $this->actingAs($ctx['user']);
        $web = $this->get("/web-api/devices/{$row->id}/preview")->assertOk();
        $this->assertSame('image/jpeg', $web->headers->get('Content-Type'));
        $this->assertSame('nosniff', $web->headers->get('X-Content-Type-Options'));
    }

    public function test_other_users_and_other_agents_get_nothing(): void
    {
        $ctx = $this->enrolled();
        $this->beat($ctx);
        $this->upload($ctx, self::png())->assertOk();
        $row = Device::firstOrFail();

        $other = $this->enrolled('other@example.com', 'agent-two');
        $this->withToken($other['token'])->get("/api/v1/devices/{$row->id}/preview")->assertNotFound();
        $this->flushHeaders()->get("/api/v1/devices/{$row->id}/preview", ['Accept' => 'application/json'])->assertUnauthorized();

        // The other computer may not send a picture for a phone it does not report, nor with the first computer's address.
        $this->withToken($other['agentToken'])->post("/api/v1/agents/{$other['agent']}/previews", ['device_id' => 'R58N', 'image' => self::png()], ['Accept' => 'application/json'])->assertNotFound();
        $this->withToken($other['agentToken'])->post("/api/v1/agents/{$ctx['agent']}/previews", ['device_id' => 'R58N', 'image' => self::png()], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->upload($ctx, self::png(), 'unknown-phone')->assertNotFound();

        // A route without a picture has none to fetch.
        $this->beat($other, 'device', 'android:other');
        $foreign = Device::where('agent_id', $other['agent'])->firstOrFail();
        $this->withToken($other['token'])->get("/api/v1/devices/{$foreign->id}/preview")->assertNotFound();
    }

    public function test_only_real_small_pictures_are_taken(): void
    {
        $ctx = $this->enrolled();
        $this->beat($ctx);

        $this->upload($ctx, UploadedFile::fake()->createWithContent('preview.png', '<html><script>alert(1)</script></html>'))->assertStatus(422)->assertJsonValidationErrors('image');
        $this->upload($ctx, UploadedFile::fake()->createWithContent('preview.gif', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"))
            ->assertStatus(422)->assertJsonValidationErrors('image');
        $this->upload($ctx, self::png(4000, 300))->assertStatus(422)->assertJsonValidationErrors('image');
        $this->upload($ctx, self::png(640, 480, str_repeat("\0", 1100 * 1024)))->assertStatus(422)->assertJsonValidationErrors('image');
        $this->withToken($ctx['agentToken'])->post("/api/v1/agents/{$ctx['agent']}/previews", ['image' => self::png()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('device_id');

        $this->assertNull(Device::firstOrFail()->preview_path);
        $this->assertSame([], Storage::disk('local')->allFiles('previews'));
    }

    public function test_uploads_do_not_use_up_the_sign_in_limit_of_the_same_address(): void
    {
        $ctx = $this->enrolled();
        $this->beat($ctx);
        // Three watched phones for a minute; an unnamed limit would share its per-IP counter with the sign-in.
        for ($i = 0; $i < 12; $i++) $this->upload($ctx, self::png())->assertOk();
        $this->flushHeaders()->postJson('/api/v1/auth/login', ['email' => 'owner@example.com', 'password' => 'secret-pass'])->assertOk();
    }

    public function test_previews_flow_only_while_the_owner_looks(): void
    {
        $ctx = $this->enrolled();
        $other = $this->enrolled('other@example.com', 'agent-two');
        $this->beat($ctx)->assertJsonPath('previews', false);

        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk();
        $this->beat($ctx)->assertJsonPath('previews', false);

        $this->withToken($ctx['token'])->getJson('/api/v1/status?previews=1')->assertOk();
        $this->beat($ctx)->assertJsonPath('previews', true);
        $this->beat($other)->assertJsonPath('previews', false);

        // The mark runs out when the page stops asking.
        $this->travel(121)->seconds();
        $this->beat($ctx)->assertJsonPath('previews', false);
        $this->travelBack();

        $this->flushHeaders();
        $this->actingAs($other['user']);
        $this->getJson('/web-api/status?previews=1')->assertOk();
        $this->beat($other)->assertJsonPath('previews', true);
    }

    public function test_the_newest_picture_of_all_routes_is_shown_and_goes_with_its_agent(): void
    {
        $ctx = $this->enrolled();
        $this->beat($ctx);
        $computerRow = Device::firstOrFail();
        $this->upload($ctx, self::png())->assertOk();

        // The phone pairs and takes over when the cable is pulled; the picture the computer sent stays visible.
        $code = $this->withToken($ctx['token'])->postJson('/api/v1/pairing-codes', ['device' => $computerRow->id])->assertCreated()->json('code');
        $phone = $this->postJson('/api/v1/pair', ['code' => $code, 'model' => 'SM-G985F'])->assertCreated()->json();
        $this->withToken($ctx['agentToken'])->postJson("/api/v1/agents/{$ctx['agent']}/heartbeat", ['devices' => []])->assertOk();
        $this->withToken($phone['token'])->postJson("/api/v1/agents/{$phone['agent_id']}/heartbeat", [
            'devices' => [['id' => self::PHONE, 'name' => 'Galaxy', 'state' => 'device', 'connection' => 'direct']],
        ])->assertOk()->assertJsonPath('route', 'active');
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()
            ->assertJsonPath('devices.0.agent_id', $phone['agent_id'])->assertJsonPath('devices.0.preview_device_id', $computerRow->id);

        // A newer picture on the direct route wins.
        $this->travel(5)->seconds();
        $this->withToken($phone['token'])->post("/api/v1/agents/{$phone['agent_id']}/previews", ['device_id' => self::PHONE, 'image' => self::jpeg()], ['Accept' => 'application/json'])->assertOk();
        $phoneRow = Device::where('agent_id', $phone['agent_id'])->firstOrFail();
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()->assertJsonPath('devices.0.preview_device_id', $phoneRow->id);
        $this->withToken($ctx['token'])->getJson("/api/v1/devices/{$computerRow->id}")->assertOk()->assertJsonPath('device.preview_device_id', $phoneRow->id);

        // Withdrawing the phone's access takes its picture along.
        $this->withToken($ctx['token'])->deleteJson("/api/v1/agents/{$phone['agent_id']}")->assertOk();
        Storage::disk('local')->assertMissing("previews/{$phoneRow->id}.jpg");
        Storage::disk('local')->assertExists("previews/{$computerRow->id}.png");
        $this->withToken($ctx['token'])->getJson('/api/v1/status')->assertOk()->assertJsonPath('devices.0.preview_device_id', $computerRow->id);
    }

    public function test_monitoring_page_is_served(): void
    {
        $this->get('/monitoring')->assertRedirect('/login');
        // The view comes with the web part of this feature.
        if (!view()->exists('pages.monitoring')) $this->markTestSkipped('resources/views/pages/monitoring.blade.php does not exist yet.');
        $this->withoutVite();
        $ctx = $this->enrolled();
        $this->flushHeaders();
        $this->actingAs($ctx['user']);
        $this->get('/monitoring')->assertOk();
    }
}

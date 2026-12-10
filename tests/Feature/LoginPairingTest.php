<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A phone is paired without a code: the owner signs in inside the app, and loads the app from the dashboard. */
class LoginPairingTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'secret-pass';

    private string $files;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = storage_path('framework/testing/mobil-'.bin2hex(random_bytes(4)));
        // Never the APK a developer happens to have built.
        config(['andock.mobil_apk' => $this->files.'/andock-mobil.apk']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->files);
        parent::tearDown();
    }

    private function owner(string $email = self::EMAIL, string ...$sites): User
    {
        $user = User::create(['name' => 'Owner', 'email' => $email, 'password' => self::PASSWORD]);
        foreach ($sites as $name) Site::forUser($user, $name);

        return $user;
    }

    private function login(array $extra = [], string $password = self::PASSWORD, string $email = self::EMAIL): \Illuminate\Testing\TestResponse
    {
        return $this->flushHeaders()->postJson('/api/v1/pair/login', ['email' => $email, 'password' => $password, 'name' => 'Galaxy', 'model' => 'SM-G985F'] + $extra);
    }

    private function heartbeat(array $pair): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($pair['token'])->postJson("/api/v1/agents/{$pair['agent_id']}/heartbeat", [
            'devices' => [['id' => $pair['device_id'], 'name' => 'Galaxy', 'model' => 'SM-G985F', 'state' => 'device', 'connection' => 'direct', 'network' => 'mobile']],
            'meta' => ['app_version' => '0.4.0', 'platform' => 'android'],
            'capabilities' => ['status', 'device_info', 'list_cameras', 'live_start', 'live_stop'],
        ]);
    }

    private function apk(?string $version = '0.4.0'): void
    {
        File::ensureDirectoryExists($this->files);
        File::put($this->files.'/andock-mobil.apk', "PK\x03\x04 not a real app");
        if ($version !== null) File::put($this->files.'/version.txt', $version."\n");
    }

    public function test_signing_in_pairs_the_phone_with_the_only_site(): void
    {
        $user = $this->owner(self::EMAIL, 'Büro');

        // The address is taken as typed on a phone: capitals and a stray space.
        $made = $this->login(['install_id' => 'install-a'], self::PASSWORD, ' Owner@Example.com ')->assertCreated();
        $made->assertJsonStructure(['agent_id', 'token', 'device_id', 'name', 'site_name', 'server_time'])
            ->assertJsonPath('name', 'Galaxy')->assertJsonPath('site_name', 'Büro');
        $this->assertStringContainsString('no-store', (string) $made->headers->get('Cache-Control'));
        $this->assertSame(64, strlen($made->json('token')));
        $this->assertSame(64, strlen($made->json('device_id')));

        $phone = Agent::findOrFail($made->json('agent_id'));
        $this->assertTrue($phone->isPhone());
        $this->assertSame($made->json('device_id'), $phone->device_key);
        $this->assertSame(Site::where('user_id', $user->id)->value('id'), $phone->site_id);
        $this->assertSame(hash('sha256', $made->json('token')), $phone->token_hash, 'Only the hash of the token is kept.');

        $log = AuditLog::where('action', 'agent.paired')->where('agent_id', $phone->id)->firstOrFail();
        $this->assertSame('user:'.$user->id, $log->actor);
        $this->assertSame(['device_id' => $phone->device_key, 'method' => 'login'], $log->meta);
        $this->assertStringNotContainsString(self::PASSWORD, (string) json_encode([$log->getAttributes(), $phone->getAttributes()]));
        $this->assertSame(0, ApiToken::count(), 'The phone gets an access of its own, no user session.');

        // The token is the phone's access from here on.
        $this->heartbeat($made->json())->assertOk()->assertJsonPath('route', 'active')->assertJsonPath('site_name', 'Büro');
        $this->assertSame(1, Device::where('agent_id', $phone->id)->where('device_id', $phone->device_key)->count());
        $this->flushHeaders()->actingAs($user)->getJson('/web-api/status')->assertOk()
            ->assertJsonCount(1, 'phones')->assertJsonCount(0, 'agents')->assertJsonCount(1, 'devices')
            ->assertJsonPath('devices.0.connection', 'direct')->assertJsonPath('devices.0.presence', 'online');
    }

    public function test_several_sites_ask_for_a_choice(): void
    {
        $user = $this->owner(self::EMAIL, 'Lager', 'Büro');
        $this->owner('other@example.com', 'Fremd');
        $own = Site::where('user_id', $user->id)->orderBy('name')->get();

        $ask = $this->login()->assertStatus(409)->assertJsonPath('message', 'Wähle einen Standort.');
        $this->assertSame($own->map(fn (Site $site) => ['id' => $site->id, 'name' => $site->name])->all(), $ask->json('sites'));
        $this->assertSame(['Büro', 'Lager'], array_column($ask->json('sites'), 'name'));
        $this->assertSame(0, Agent::count());

        $lager = $own->firstWhere('name', 'Lager');
        $made = $this->login(['site_id' => $lager->id])->assertCreated()->assertJsonPath('site_name', 'Lager');
        $this->assertSame($lager->id, Agent::findOrFail($made->json('agent_id'))->site_id);
    }

    public function test_wrong_password_and_unknown_address_get_the_same_answer(): void
    {
        $this->owner(self::EMAIL, 'Büro');

        $wrong = $this->login([], 'not-the-password')->assertStatus(422);
        $unknown = $this->login([], self::PASSWORD, 'nobody@example.com')->assertStatus(422);
        $this->assertSame(['message' => 'E-Mail-Adresse oder Passwort ist ungültig.'], $wrong->json());
        $this->assertSame($wrong->json(), $unknown->json());
        // Neither a site of somebody else nor a missing field says more.
        $this->assertSame($wrong->json(), $this->login(['site_id' => 99999], 'not-the-password')->assertStatus(422)->json());
        $this->flushHeaders()->postJson('/api/v1/pair/login', ['email' => self::EMAIL])->assertStatus(422)->assertJsonStructure(['message']);
        $this->assertSame(0, Agent::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_an_unknown_address_is_hashed_against_like_a_wrong_password(): void
    {
        $user = $this->owner(self::EMAIL, 'Büro');
        // The time of the answer is the hashing, so what counts is that it happens either way, at the same cost.
        $hasher = new class($this->app) extends HashManager
        {
            /** @var list<string> */
            public array $checked = [];

            public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = [])
            {
                $this->checked[] = $hashedValue;

                return parent::check($value, $hashedValue, $options);
            }
        };
        Hash::swap($hasher);

        $this->login([], 'not-the-password')->assertStatus(422);
        $this->login([], self::PASSWORD, 'nobody@example.com')->assertStatus(422);
        $this->login([], 'not-the-password', 'nobody-else@example.com')->assertStatus(422);
        $this->assertCount(3, $hasher->checked);
        [$known, $unknown, $other] = $hasher->checked;
        $this->assertSame($user->password, $known);
        $this->assertNotSame($known, $unknown);
        $this->assertSame($unknown, $other, 'The stand-in is made once, not hashed anew for every request.');
        $this->assertSame(Hash::info($known)['algoName'], Hash::info($unknown)['algoName']);
        $this->assertSame(Hash::info($known)['options'], Hash::info($unknown)['options'], 'Same cost, same time.');

        // A password PHP would refuse to hash is still only a wrong password.
        $this->login([], "with\0nul", 'nobody@example.com')->assertStatus(422)->assertExactJson(['message' => 'E-Mail-Adresse oder Passwort ist ungültig.']);
        $this->assertSame(0, Agent::count());
        $this->login()->assertCreated();
    }

    public function test_a_site_of_another_account_is_refused(): void
    {
        $this->owner(self::EMAIL, 'Büro');
        $other = $this->owner('other@example.com', 'Fremd');

        $this->login(['site_id' => Site::where('user_id', $other->id)->value('id')])->assertStatus(422)
            ->assertExactJson(['message' => 'Dieser Standort gehört nicht zu deinem Konto.']);
        $this->login(['site_id' => 99999])->assertStatus(422)->assertJsonPath('message', 'Dieser Standort gehört nicht zu deinem Konto.');
        $this->assertSame(0, Agent::count());
    }

    public function test_an_account_without_a_site_gets_one(): void
    {
        $user = $this->owner();
        $this->assertSame(0, Site::count());

        $made = $this->login()->assertCreated()->assertJsonPath('site_name', 'Mein Standort');
        $site = Site::where('user_id', $user->id)->sole();
        $this->assertSame($site->id, Agent::findOrFail($made->json('agent_id'))->site_id);
        $this->heartbeat($made->json())->assertOk();

        // A second account starts the same way and gets a site of its own.
        $second = $this->owner('second@example.com');
        $this->login([], self::PASSWORD, 'second@example.com')->assertCreated()->assertJsonPath('site_name', 'Mein Standort');
        $this->assertNotSame($site->id, Site::where('user_id', $second->id)->sole()->id);
    }

    public function test_the_same_installation_signs_in_again_and_keeps_its_device(): void
    {
        $user = $this->owner(self::EMAIL, 'Büro', 'Lager');
        $buero = Site::where('user_id', $user->id)->where('name', 'Büro')->sole();
        $lager = Site::where('user_id', $user->id)->where('name', 'Lager')->sole();

        $first = $this->login(['install_id' => 'install-a', 'site_id' => $buero->id])->assertCreated()->json();
        $this->heartbeat($first)->assertOk();

        // Signed in again, for example after the app's data was cleared: no question about the site, same device.
        $again = $this->login(['install_id' => 'install-a'])->assertCreated()->json();
        $this->assertSame([$first['agent_id'], $first['device_id'], 'Büro'], [$again['agent_id'], $again['device_id'], $again['site_name']]);
        $this->assertNotSame($first['token'], $again['token']);
        $this->assertSame(1, Agent::count());
        $this->heartbeat($first)->assertUnauthorized();
        $this->heartbeat($again)->assertOk();
        $this->assertSame(1, Device::count(), 'The phone is listed once.');
        $this->assertSame($again['agent_id'], $this->login(['install_id' => 'install-a', 'site_id' => $buero->id])->assertCreated()->json('agent_id'));

        // Another installation is another phone, and has to say where it belongs.
        $this->login(['install_id' => 'install-b'])->assertStatus(409);
        $second = $this->login(['install_id' => 'install-b', 'site_id' => $buero->id])->assertCreated()->json();
        $this->assertNotSame($again['device_id'], $second['device_id']);
        $this->assertSame(2, Agent::count());

        // Moved to the other site, the installation gives up what it held: one installation holds one access.
        $this->travel(2)->minutes();
        $moved = $this->login(['install_id' => 'install-a', 'site_id' => $lager->id])->assertCreated()->json();
        $this->assertNotSame($again['device_id'], $moved['device_id']);
        $this->assertSame($lager->id, Agent::findOrFail($moved['agent_id'])->site_id);
        $this->assertNull(Agent::find($again['agent_id']));
        $this->assertSame(2, Agent::count());
    }

    public function test_an_installation_of_another_account_is_not_taken_over(): void
    {
        $this->owner(self::EMAIL, 'Büro');
        $this->owner('other@example.com', 'Fremd');

        $mine = $this->login(['install_id' => 'install-a'])->assertCreated()->json();
        $theirs = $this->login(['install_id' => 'install-a'], self::PASSWORD, 'other@example.com')->assertCreated()->json();
        $this->assertNotSame($mine['agent_id'], $theirs['agent_id']);
        $this->assertNotSame($mine['device_id'], $theirs['device_id']);
        $this->heartbeat($mine)->assertOk();
    }

    public function test_a_phone_paired_by_code_keeps_its_device_when_it_signs_in(): void
    {
        $user = $this->owner(self::EMAIL, 'Büro');
        $token = $this->postJson('/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertOk()->json('token');
        $code = $this->withToken($token)->postJson('/api/v1/pairing-codes', ['site_id' => Site::where('user_id', $user->id)->value('id')])->assertCreated()->json('code');
        $byCode = $this->flushHeaders()->postJson('/api/v1/pair', ['code' => $code, 'model' => 'SM-G985F', 'install_id' => 'install-a'])->assertCreated()->json();

        $byLogin = $this->login(['install_id' => 'install-a'])->assertCreated()->json();
        $this->assertSame([$byCode['agent_id'], $byCode['device_id']], [$byLogin['agent_id'], $byLogin['device_id']]);
        $this->assertSame(['device_id' => $byCode['device_id']], AuditLog::where('action', 'agent.paired')->oldest('id')->firstOrFail()->meta, 'Pairing by code is logged as before.');
    }

    public function test_repeated_failures_for_one_address_pause_the_sign_in(): void
    {
        $this->owner(self::EMAIL, 'Büro');

        for ($i = 0; $i < 5; $i++) $this->login([], 'wrong-'.$i)->assertStatus(422);
        // Now even the right password has to wait, otherwise guessing would go on.
        $blocked = $this->login()->assertStatus(429);
        $this->assertStringStartsWith('Zu viele Fehlversuche.', $blocked->json('message'));
        $this->assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));
        // The pause belongs to this address and sender; another account is not held up.
        $this->owner('other@example.com', 'Fremd');
        $this->login([], self::PASSWORD, 'other@example.com')->assertCreated();
        $this->assertSame(1, Agent::count());

        $this->travel(16)->minutes();
        $this->login()->assertCreated();
        // A success clears the count: four new failures still leave room for the right password.
        for ($i = 0; $i < 4; $i++) $this->login([], 'wrong-'.$i)->assertStatus(422);
        $this->login()->assertCreated();
        $this->travel(2)->minutes();
        for ($i = 0; $i < 4; $i++) $this->login([], 'wrong-'.$i)->assertStatus(422);
        $this->login()->assertCreated();
    }

    public function test_too_many_requests_are_answered_in_german(): void
    {
        $this->owner(self::EMAIL, 'Büro');

        for ($i = 0; $i < 10; $i++) $this->login([], 'wrong', "nobody{$i}@example.com")->assertStatus(422);
        $this->login()->assertStatus(429)->assertJsonPath('message', 'Zu viele Versuche. Warte eine Minute und versuche es erneut.');
    }

    public function test_guests_are_sent_to_the_login_and_come_back_to_the_devices(): void
    {
        $this->withoutVite();
        $this->owner(self::EMAIL, 'Büro');
        $this->apk();

        $this->get('/app')->assertRedirect('/login');
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/devices');
        $this->get('/app')->assertRedirect('/devices');
        // The remembered page is used once.
        $this->post('/logout');
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/dashboard');
        $this->post('/logout');

        // The file itself is not handed to a guest either.
        $guest = $this->get('/app/andock-mobil.apk')->assertRedirect('/login');
        $this->assertStringNotContainsString('android', (string) $guest->headers->get('Content-Type'));
        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/devices');
        $this->post('/logout');

        // Somebody who registers on the way lands there as well.
        $this->get('/app')->assertRedirect('/login');
        $this->post('/register', ['name' => 'Neu', 'email' => 'new@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertRedirect('/devices');
    }

    public function test_signed_in_users_download_the_app(): void
    {
        $user = $this->owner(self::EMAIL, 'Büro');
        $this->actingAs($user);

        $this->get('/app/andock-mobil.apk')->assertNotFound();

        $this->apk();
        $file = $this->get('/app/andock-mobil.apk')->assertOk();
        $this->assertSame('application/vnd.android.package-archive', $file->headers->get('Content-Type'));
        $this->assertSame('nosniff', $file->headers->get('X-Content-Type-Options'));
        $this->assertSame('attachment; filename=andock-mobil-0.4.0.apk', $file->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', (string) $file->headers->get('Cache-Control'));
        $this->assertSame(File::get($this->files.'/andock-mobil.apk'), File::get($file->baseResponse->getFile()->getPathname()));

        // Without a version, or with one that is no version, the file keeps its plain name.
        File::delete($this->files.'/version.txt');
        $this->assertSame('attachment; filename=andock-mobil.apk', $this->get('/app/andock-mobil.apk')->assertOk()->headers->get('Content-Disposition'));
        File::put($this->files.'/version.txt', '../../etc "x"');
        $this->assertSame('attachment; filename=andock-mobil.apk', $this->get('/app/andock-mobil.apk')->assertOk()->headers->get('Content-Disposition'));
    }

    public function test_devices_page_offers_the_download_and_keeps_the_code(): void
    {
        $this->withoutVite();
        $user = $this->owner(self::EMAIL, 'Büro');
        $this->actingAs($user);

        $empty = $this->get('/devices')->assertOk()->assertDontSee('/app/andock-mobil.apk')
            ->assertSee('liegt auf diesem Server noch nicht zum Laden bereit')->assertSee('Kopplungscode erzeugen')->assertSee(self::EMAIL);
        // The badge beside the logo counts computers; with a phone alone it stays away instead of saying "0 von 0 online".
        $this->assertMatchesRegularExpression('/<span class="badge"[^>]*\sx-show="loaded && agents\.length"[^>]*\sx-text="onlineAgents /', $empty->getContent());

        $this->apk();
        $page = $this->get('/devices')->assertOk();
        $page->assertSee('href="http://localhost/app/andock-mobil.apk"', false)->assertSee('Version 0.4.0')->assertSee('0,0 MB')
            ->assertSeeInOrder(['App laden', 'Oder am Handy öffnen', 'In der App anmelden', self::EMAIL, 'http://localhost', 'Fertig', 'Stattdessen mit Code koppeln', 'Kopplungscode erzeugen'])
            ->assertSee('http://localhost/app')->assertSee('unter „Verbindung“', false)
            ->assertDontSee('noch nicht zum Laden bereit')->assertDontSee('data-api-token')->assertDontSee(self::PASSWORD);
    }
}

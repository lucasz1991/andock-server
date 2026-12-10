<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use App\Support\DesktopApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The dashboard offers the desktop app "Andock" for download: the installers Tauri builds, to signed-in users. */
class DesktopDownloadTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'owner@example.com';

    private const PASSWORD = 'secret-pass';

    private string $files;

    protected function setUp(): void
    {
        parent::setUp();
        $this->files = storage_path('framework/testing/desktop-'.bin2hex(random_bytes(4)));
        config(['andock.desktop_dir' => $this->files]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->files);
        parent::tearDown();
    }

    private function owner(): User
    {
        return User::create(['name' => 'Owner', 'email' => self::EMAIL, 'password' => self::PASSWORD]);
    }

    /** Small stand-ins; the real installers have about 180 MB and stay where the build put them. */
    private function installer(string $name, string $content = 'MZ not a real installer'): string
    {
        File::ensureDirectoryExists($this->files);
        File::put($this->files.'/'.$name, $content);

        return $this->files.DIRECTORY_SEPARATOR.$name;
    }

    public function test_the_highest_version_of_each_platform_is_found(): void
    {
        $this->assertSame([], DesktopApp::all());
        $this->assertNull(DesktopApp::find('windows'));

        // 0.10.0 is newer than 0.9.9, although it sorts before it as text.
        $this->installer('Andock_0.9.9_x64-setup.exe');
        $newest = $this->installer('Andock_0.10.0_x64-setup.exe', str_repeat('x', 2048));
        $this->installer('Andock_0.3.2_x64-setup.exe');
        $this->assertSame(['path' => $newest, 'version' => '0.10.0', 'bytes' => 2048, 'name' => 'Andock_0.10.0_x64-setup.exe', 'type' => 'application/octet-stream'], DesktopApp::find('windows'));
        $this->assertSame(['windows'], array_keys(DesktopApp::all()), 'A platform without an installer is left out.');

        $this->installer('Andock_0.3.1_amd64.deb');
        $deb = $this->installer('Andock_0.3.2_amd64.deb', 'deb');
        $this->assertSame(['path' => $deb, 'version' => '0.3.2', 'bytes' => 3, 'name' => 'Andock_0.3.2_amd64.deb', 'type' => 'application/vnd.debian.binary-package'], DesktopApp::find('linux'));
        $this->assertSame(['windows', 'linux'], array_keys(DesktopApp::all()));
        $this->assertNull(DesktopApp::find('macos'));
    }

    public function test_files_with_any_other_name_are_ignored(): void
    {
        foreach ([
            'Andock_0.2.3_previous-20261206.exe', 'Andock_9.9.9_x64-setup.exe.new', 'Andock_9.9.9_x64-setup.exe.bak', 'andock_9.9.9_x64-setup.exe',
            'Andock_9.9.9-beta_x64-setup.exe', 'Andock_9.9.x_x64-setup.exe', 'Andock__x64-setup.exe', 'Andock_9..9_x64-setup.exe', 'Andock_.9_x64-setup.exe',
            'Andock_9.9.9_x86-setup.exe', 'Andock_9.9.9_x64-setup.msi', 'Other_9.9.9_x64-setup.exe', 'xAndock_9.9.9_x64-setup.exe', "Andock_9.9.9_x64-setup.exe\n",
            'Andock_9.9.9_arm64.deb', 'Andock_9.9.9_amd64.deb.part', 'Andock_latest_amd64.deb', 'Andock_9.9.9_amd64.rpm', 'version.txt',
        ] as $name) {
            foreach (DesktopApp::PLATFORMS as $spec) $this->assertSame(0, preg_match($spec['name'], $name), $name);
            // What the file system allows as a name lies there for real.
            if (!str_contains($name, "\n")) $this->installer($name);
        }
        // A directory with a fitting name is no installer either.
        File::ensureDirectoryExists($this->files.'/Andock_9.9.9_amd64.deb');
        $this->assertSame([], DesktopApp::all());

        $this->installer('Andock_0.3.2_x64-setup.exe');
        $this->assertSame('0.3.2', DesktopApp::find('windows')['version']);
        $this->assertNull(DesktopApp::find('linux'));
    }

    public function test_without_a_configured_directory_the_place_of_the_rollout_is_used(): void
    {
        // The storage of this test stands in for the server's, so nothing real is read or written.
        $this->app->useStoragePath($this->files);
        config(['andock.desktop_dir' => '']);
        File::ensureDirectoryExists($this->files.'/app/private/desktop');
        File::put($this->files.'/app/private/desktop/Andock_7.0.0_x64-setup.exe', 'MZ');

        $found = DesktopApp::find('windows');
        $this->assertSame('7.0.0', $found['version']);
        $this->assertSame(realpath($this->files.'/app/private/desktop/Andock_7.0.0_x64-setup.exe'), realpath($found['path']));
    }

    public function test_the_build_output_of_a_checkout_is_a_place_for_development_only(): void
    {
        // A stand-in for the checkout: server/ next to src-tauri/, holding nothing but one build.
        File::ensureDirectoryExists($this->files.'/server');
        File::ensureDirectoryExists($this->files.'/src-tauri/target/release/bundle/nsis');
        File::put($this->files.'/src-tauri/target/release/bundle/nsis/Andock_6.0.0_x64-setup.exe', 'MZ');
        $this->app->setBasePath($this->files.'/server');
        $this->app->useStoragePath($this->files.'/server/storage');
        config(['andock.desktop_dir' => '']);

        $this->assertSame('6.0.0', DesktopApp::find('windows')['version']);
        // The live server never looks beyond its own directory.
        $this->app['env'] = 'production';
        $this->assertSame([], DesktopApp::all());
    }

    public function test_a_place_php_may_not_look_at_holds_no_installer_instead_of_breaking_every_page(): void
    {
        $this->withoutVite();
        $this->actingAs($this->owner());
        stream_wrapper_register('forbidden', ForbiddenPlace::class);
        try {
            // outside: asking about it warns, as open_basedir does. locked: it is a directory, but listing it warns, as missing rights do.
            foreach (['forbidden://outside', 'forbidden://locked'] as $place) {
                config(['andock.desktop_dir' => $place]);
                $this->assertSame([], DesktopApp::all(), $place);
                // The lookup runs for every page, so a warning there would take the whole dashboard down.
                $this->get('/devices')->assertOk()->assertSee('Auf diesem Server liegt noch kein Installer für Andock bereit.')->assertDontSee('/app/andock/');
                $this->get('/dashboard')->assertOk()->assertSee('Auf diesem Server liegt noch kein Installer für Andock bereit.');
                $this->get('/app/andock/windows')->assertNotFound();
            }
            $this->assertSame(['forbidden://outside', 'forbidden://locked'], array_values(array_unique(ForbiddenPlace::$asked)), 'Both places were really looked at.');
        } finally {
            stream_wrapper_unregister('forbidden');
        }
    }

    public function test_guests_are_sent_to_the_login_and_come_back_to_the_devices(): void
    {
        $this->withoutVite();
        $this->owner();
        $this->installer('Andock_0.3.2_x64-setup.exe');
        $this->installer('Andock_0.3.2_amd64.deb');

        foreach (['windows' => 'octet-stream', 'linux' => 'debian'] as $platform => $type) {
            $guest = $this->get('/app/andock/'.$platform)->assertRedirect('/login');
            $this->assertStringNotContainsString($type, (string) $guest->headers->get('Content-Type'));
            $this->assertNull($guest->headers->get('Content-Disposition'));
            $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertRedirect('/devices');
            $this->post('/logout');
        }
        // A guest does not learn either whether the server holds an installer.
        File::deleteDirectory($this->files);
        $this->get('/app/andock/windows')->assertRedirect('/login');
    }

    public function test_signed_in_users_download_the_installers(): void
    {
        $this->actingAs($this->owner());
        $this->installer('Andock_0.3.1_x64-setup.exe', 'older');
        $this->installer('Andock_0.3.2_x64-setup.exe', 'MZ windows installer');
        $this->installer('Andock_0.3.2_amd64.deb', "!<arch>\ndebian package");

        foreach ([
            'windows' => ['Andock_0.3.2_x64-setup.exe', 'application/octet-stream', 'MZ windows installer'],
            'linux' => ['Andock_0.3.2_amd64.deb', 'application/vnd.debian.binary-package', "!<arch>\ndebian package"],
        ] as $platform => [$name, $type, $content]) {
            $file = $this->get('/app/andock/'.$platform)->assertOk();
            $this->assertSame($type, $file->headers->get('Content-Type'));
            $this->assertSame('nosniff', $file->headers->get('X-Content-Type-Options'));
            $this->assertSame('attachment; filename='.$name, $file->headers->get('Content-Disposition'));
            $this->assertStringContainsString('private', (string) $file->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('public', (string) $file->headers->get('Cache-Control'));
            $this->assertSame((string) strlen($content), $file->headers->get('Content-Length'));
            // A file response: sent from disk in parts, never held in memory as a whole.
            $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $file->baseResponse);
            $this->assertSame($content, File::get($file->baseResponse->getFile()->getPathname()));
        }
    }

    public function test_without_an_installer_the_download_is_not_found(): void
    {
        $this->actingAs($this->owner());

        $this->get('/app/andock/windows')->assertNotFound();
        $this->installer('Andock_0.3.2_x64-setup.exe');
        $this->installer('Andock_0.3.2_previous-20261206.deb');
        $this->get('/app/andock/windows')->assertOk();
        $this->get('/app/andock/linux')->assertNotFound();

        // The address names a platform and nothing else: no file name, no path, no other platform.
        foreach (['macos', 'Windows', 'windows.exe', 'Andock_0.3.2_x64-setup.exe', 'windows/Andock_0.3.2_x64-setup.exe', '..%2Fwindows', ''] as $other) {
            $this->get('/app/andock/'.$other)->assertNotFound();
        }
    }

    public function test_devices_page_offers_the_download(): void
    {
        $this->withoutVite();
        $this->actingAs($this->owner());
        $this->installer('Andock_0.3.2_x64-setup.exe', str_repeat('x', 3 * 1048576 + 524288));

        $windows = $this->get('/devices')->assertOk();
        $windows->assertSeeInOrder(['Handy direkt verbinden', 'Andock am Rechner', 'zeichnet Andock am Rechner auf, überwacht und steuert', 'Andock laden',
            'href="http://localhost/app/andock/windows"', 'Andock für Windows laden', 'Version 0.3.2 · 3,5 MB · für Windows', 'Installieren und öffnen',
            'Öffne die geladene Datei auf dem Rechner am Standort', 'unbekannten Herausgeber', '„Weitere Informationen“', '„Trotzdem ausführen“', 'In Andock anmelden', '„Control Plane“', self::EMAIL, 'http://localhost'], false)
            ->assertDontSee('/app/andock/linux')->assertDontSee('Debian')->assertDontSee('noch kein Installer')->assertDontSee('sobald hier ein Installer bereitliegt')
            // The card of the layout would say the same a second time.
            ->assertDontSee('Verbinde deinen ersten Rechner')
            // The address carries no file name; the name only appears where the download is answered.
            ->assertDontSee('x64-setup.exe')->assertDontSee(self::PASSWORD);
        $this->assertSame(1, substr_count($windows->getContent(), '/app/andock/'));

        $this->installer('Andock_0.3.2_amd64.deb', str_repeat('x', 1048576));
        $this->get('/devices')->assertOk()->assertSeeInOrder(['href="http://localhost/app/andock/windows"', 'Andock für Windows laden',
            'href="http://localhost/app/andock/linux"', 'Andock für Linux laden', 'Version 0.3.2 · 1,0 MB · für Debian/Ubuntu',
            'unbekannten Herausgeber', 'sudo apt install ./Andock_0.3.2_amd64.deb', 'In Andock anmelden'], false);

        // Linux alone: no hint about Windows warning, but a word that the Windows installer is missing.
        File::delete($this->files.'/Andock_0.3.2_x64-setup.exe');
        $this->get('/devices')->assertOk()->assertSee('/app/andock/linux')->assertDontSee('/app/andock/windows')
            ->assertSee('Für Windows liegt auf diesem Server noch kein Installer bereit.')->assertDontSee('unbekannten Herausgeber');
    }

    public function test_devices_page_says_plainly_when_there_is_no_installer(): void
    {
        $this->withoutVite();
        $this->actingAs($this->owner());
        $this->installer('Andock_0.2.3_previous-20261206.exe');

        $this->get('/devices')->assertOk()
            ->assertSeeInOrder(['Andock am Rechner', 'Andock laden', 'Auf diesem Server liegt noch kein Installer für Andock bereit.', 'Installieren und öffnen',
                'Installieren kannst du Andock, sobald hier ein Installer bereitliegt.', 'In Andock anmelden', self::EMAIL])
            // Nothing could be loaded, so step 2 names no file to open.
            ->assertDontSee('Öffne die geladene Datei auf dem Rechner')
            ->assertDontSee('/app/andock/')->assertDontSee('Andock für Windows laden')->assertDontSee('unbekannten Herausgeber')->assertDontSee('previous');
    }

    public function test_the_first_computer_card_offers_the_download_on_every_other_page(): void
    {
        $this->withoutVite();
        $user = $this->owner();
        $this->actingAs($user);
        $this->installer('Andock_0.3.2_x64-setup.exe');

        // No controller hands the installers to these pages; the steps find them on their own.
        foreach (['/dashboard', '/recordings', '/events', '/activity', '/settings'] as $page) {
            $this->get($page)->assertOk()->assertSeeInOrder(['Verbinde deinen ersten Rechner', 'Andock laden', 'href="http://localhost/app/andock/windows"',
                'Andock für Windows laden', 'Version 0.3.2', 'Installieren und öffnen', 'In Andock anmelden', '„Control Plane“', self::EMAIL, 'Nur ein Handy, kein Rechner?'], false);
        }
        // The card shows while the account has neither a computer nor a phone.
        $this->assertMatchesRegularExpression('/<section x-show="loaded && !agents\.length && !phones\.length" x-cloak[^>]*>\s*<h2[^>]*>Verbinde deinen ersten Rechner/', $this->get('/dashboard')->getContent());

        // The page of a single phone uses the same layout.
        $token = $this->postJson('/api/v1/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD])->assertOk()->json('token');
        $agent = $this->withToken($token)->postJson('/api/v1/agents/enroll', ['agent_id' => 'agent-one', 'name' => 'Empfang', 'site_name' => 'Büro', 'capabilities' => ['device_info']])->assertCreated()->json();
        $this->withToken($agent['token'])->postJson('/api/v1/agents/'.$agent['agent_id'].'/heartbeat', ['devices' => [['id' => 'android:a', 'serial' => 'A', 'name' => 'Galaxy', 'state' => 'device', 'connection' => 'usb']]])->assertOk();
        $this->flushHeaders()->actingAs($user)->get('/devices/'.Device::firstOrFail()->id)->assertOk()->assertSee('Galaxy')->assertSee('href="http://localhost/app/andock/windows"', false);

        File::deleteDirectory($this->files);
        $this->get('/dashboard')->assertOk()->assertSee('Verbinde deinen ersten Rechner')
            ->assertSee('Auf diesem Server liegt noch kein Installer für Andock bereit.')->assertSee('sobald hier ein Installer bereitliegt')
            ->assertDontSee('Öffne die geladene Datei auf dem Rechner')->assertDontSee('/app/andock/');
    }
}

/**
 * A place that answers like one PHP may not look at. "outside" warns when asked what it is, as a path beyond open_basedir does;
 * anything else is a directory that cannot be listed, as one without the rights. Both are plain PHP warnings, which Laravel turns into exceptions.
 */
class ForbiddenPlace
{
    /** @var list<string> the places PHP asked about */
    public static array $asked = [];

    public $context;

    public function url_stat(string $path, int $flags): array|false
    {
        self::$asked[] = $path;
        if (!str_contains($path, 'outside')) return ['mode' => 0040750];
        trigger_error('open_basedir restriction in effect. File('.$path.') is not within the allowed path(s)', E_USER_WARNING);

        return false;
    }

    public function dir_opendir(string $path, int $options): bool
    {
        return false;
    }
}

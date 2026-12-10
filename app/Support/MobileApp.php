<?php

namespace App\Support;

/**
 * The installable file of the app "Andock Mobil" that the dashboard offers for download.
 * It is a build product of `android/` and is put on the server apart from the code
 * (`deploy/deploy.sh app`), so it lives under `storage/`, which a rollout never touches.
 */
class MobileApp
{
    public const FILE = 'andock-mobil.apk';

    /**
     * @return array{path: string, version: string|null, bytes: int, name: string}|null null when this server holds no APK
     */
    public static function find(): ?array
    {
        $configured = trim((string) config('andock.mobil_apk'));
        // A configured place is the only one looked at; otherwise the place a rollout fills. The build output of a checkout
        // lies outside this application, so it is a place for development only.
        $places = $configured !== '' ? [$configured] : [storage_path('app/private/mobil/'.self::FILE),
            ...(app()->isProduction() ? [] : [base_path('../vendor/mobil/'.self::FILE)])];
        foreach ($places as $path) {
            // A place PHP may not look at (open_basedir, rights) makes these functions warn, and a warning would end
            // the page "Geräte" as an error: kept quiet, such a place simply holds no app.
            if (!@is_file($path) || !@is_readable($path)) continue;
            $version = self::version(dirname($path).'/version.txt');

            return ['path' => $path, 'version' => $version, 'bytes' => (int) @filesize($path),
                'name' => $version ? 'andock-mobil-'.$version.'.apk' : self::FILE];
        }

        return null;
    }

    /** The versionName the build wrote next to the APK. It ends up in a file name, so only plain version characters pass. */
    private static function version(string $file): ?string
    {
        $text = @is_file($file) ? trim((string) @file_get_contents($file, false, null, 0, 64)) : '';

        return preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,31}$/', $text) ? $text : null;
    }
}

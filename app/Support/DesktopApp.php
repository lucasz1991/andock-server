<?php

namespace App\Support;

/**
 * The installers of the desktop app "Andock" that the dashboard offers for download.
 * They are build products of `src-tauri/` (the one for Windows has about 180 MB) and are put on the server
 * apart from the code (`deploy/deploy.sh desktop`), so they live under `storage/`, which a rollout never touches.
 */
class DesktopApp
{
    /**
     * Per platform: the folder Tauri builds into, the name it gives the installer and the type the file is served as.
     * Only a file whose whole name matches is ever found, whatever else lies next to it; the version is digits and dots.
     */
    public const PLATFORMS = [
        'windows' => ['bundle' => 'nsis', 'name' => '/^Andock_([0-9]+(?:\.[0-9]+)*)_x64-setup\.exe$/D', 'type' => 'application/octet-stream'],
        'linux' => ['bundle' => 'deb', 'name' => '/^Andock_([0-9]+(?:\.[0-9]+)*)_amd64\.deb$/D', 'type' => 'application/vnd.debian.binary-package'],
    ];

    /**
     * @return array<string, array{path: string, version: string, bytes: int, name: string, type: string}> the platforms this server holds an installer for
     */
    public static function all(): array
    {
        return array_filter(array_combine(array_keys(self::PLATFORMS), array_map(self::find(...), array_keys(self::PLATFORMS))));
    }

    /**
     * The newest installer for one platform.
     *
     * @return array{path: string, version: string, bytes: int, name: string, type: string}|null null when this server holds none
     */
    public static function find(string $platform): ?array
    {
        if (!$spec = self::PLATFORMS[$platform] ?? null) return null;
        $configured = trim((string) config('andock.desktop_dir'));
        // A configured place is the only one looked at; otherwise the place a rollout fills. The build output of a checkout
        // lies outside this application, so it is a place for development only: the live server never looks beyond its own directory.
        $places = $configured !== '' ? [$configured] : [storage_path('app/private/desktop'),
            ...(app()->isProduction() ? [] : [base_path('../src-tauri/target/release/bundle/'.$spec['bundle'])])];
        foreach ($places as $dir) {
            $best = null;
            // This runs for every page. A place PHP may not look at (open_basedir, rights) makes these functions warn, and a
            // warning would end the page as an error: kept quiet, such a place simply holds no installer.
            foreach (@is_dir($dir) ? (@scandir($dir) ?: []) : [] as $name) {
                // Builds pile up in a checkout, and a rollout may be caught between two versions: the highest one is offered.
                if (!preg_match($spec['name'], $name, $match) || ($best && version_compare($match[1], $best['version'], '<='))) continue;
                $path = rtrim($dir, '/'.DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$name;
                if (!@is_file($path) || !@is_readable($path)) continue;
                $best = ['path' => $path, 'version' => $match[1], 'bytes' => (int) @filesize($path), 'name' => $name, 'type' => $spec['type']];
            }
            if ($best) return $best;
        }

        return null;
    }
}

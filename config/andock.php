<?php

return [
    /*
     | How long `commands/next?wait=…` may hold a request open until a command
     | arrives. Each waiting computer occupies one PHP worker for that time, so
     | this stays 0 (answer at once) unless the web server has workers to spare.
     */
    'long_poll_seconds' => (int) env('ANDOCK_LONG_POLL_SECONDS', 0),

    /* Size of one part of a recording upload. Stay below the web server's request body limit. */
    'upload_chunk_bytes' => (int) env('ANDOCK_UPLOAD_CHUNK_BYTES', 4 * 1024 * 1024),

    /*
     | STUN servers for the live picture, separated by commas (stun:host:port). The browser
     | and the computer at the site use them to find a direct path to each other. Without
     | any, a live picture only works inside one network.
     */
    'ice_servers' => ($urls = array_values(array_filter(array_map('trim', explode(',', (string) env('ANDOCK_STUN_URLS', ''))))))
        ? [['urls' => $urls]] : [],

    /*
     | TURN relay for the live picture, for networks that allow no direct path (mobile data,
     | company firewalls). URLs separated by commas (turn:host:3478, turns:host:5349?transport=tcp).
     | The secret is coturn's `static-auth-secret`; from it the server derives an access per
     | live picture that ends after `seconds`. Both must be set, otherwise there is no relay.
     */
    'turn' => [
        'urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDOCK_TURN_URLS', ''))))),
        'secret' => (string) env('ANDOCK_TURN_SECRET', ''),
        'seconds' => (int) env('ANDOCK_TURN_SECONDS', 3600),
    ],

    /*
     | The installable file of the app "Andock Mobil" that the page "Geräte" offers for download
     | (absolute path). Empty: storage/app/private/mobil/andock-mobil.apk, where `deploy/deploy.sh app`
     | puts it. A version.txt next to the file names its version.
     */
    'mobil_apk' => (string) env('ANDOCK_MOBIL_APK', ''),

    /*
     | The directory with the installers of the desktop app "Andock" that the dashboard offers for download
     | (absolute path). Empty: storage/app/private/desktop, where `deploy/deploy.sh desktop` puts them. Only files
     | named as Tauri writes them count (Andock_<version>_x64-setup.exe, Andock_<version>_amd64.deb).
     */
    'desktop_dir' => (string) env('ANDOCK_DESKTOP_DIR', ''),

    'max_recording_bytes' => (int) env('ANDOCK_MAX_RECORDING_BYTES', 8 * 1024 * 1024 * 1024),
];

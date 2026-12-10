<?php

namespace App\Support;

/**
 * STUN and TURN servers for one live picture.
 *
 * TURN access follows the shared-secret scheme of coturn (`use-auth-secret`): the user name
 * is the time the access ends, the password its HMAC-SHA1 under the secret. The secret stays
 * here; browser and computer only ever see an access that ends by itself.
 */
class IceServers
{
    public const MIN_SECONDS = 600;
    public const MAX_SECONDS = 86400;

    /** Whether a relay is set up, so a picture also gets through where no direct path exists. */
    public static function relay(): bool
    {
        return config('andock.turn.urls') && config('andock.turn.secret');
    }

    public static function seconds(): int
    {
        return max(self::MIN_SECONDS, min(self::MAX_SECONDS, (int) config('andock.turn.seconds')));
    }

    /**
     * @param  string  $label  names the holder in the TURN server's log; letters, digits and dashes
     * @return array<int, array<string, mixed>>
     */
    public static function for(string $label): array
    {
        $servers = config('andock.ice_servers');
        if (self::relay()) {
            $username = (time() + self::seconds()).':'.(preg_replace('/[^A-Za-z0-9-]/', '', $label) ?: 'andock');
            $servers[] = [
                'urls' => config('andock.turn.urls'),
                'username' => $username,
                'credential' => base64_encode(hash_hmac('sha1', $username, config('andock.turn.secret'), true)),
            ];
        }

        return $servers;
    }
}

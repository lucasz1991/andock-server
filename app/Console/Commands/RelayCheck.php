<?php

namespace App\Console\Commands;

use App\Support\IceServers;
use Illuminate\Console\Command;

/**
 * Asks each configured TURN server for a relay address, with an access made the same way
 * as for a live picture. Shows whether address, port, firewall and secret fit together.
 */
class RelayCheck extends Command
{
    protected $signature = 'andock:relay-check {--timeout=3 : Seconds to wait for each answer}';
    protected $description = 'Prüft, ob das TURN-Relay für das Livebild erreichbar ist und die Zugangsdaten annimmt';

    private const ALLOCATE = 0x0003;
    private const REFRESH = 0x0004;
    private const USERNAME = 0x0006;
    private const INTEGRITY = 0x0008;
    private const ERROR = 0x0009;
    private const LIFETIME = 0x000D;
    private const REALM = 0x0014;
    private const NONCE = 0x0015;
    private const RELAYED = 0x0016;
    private const TRANSPORT = 0x0019;
    private const COOKIE = "\x21\x12\xA4\x42";

    public function handle(): int
    {
        if (!IceServers::relay()) {
            $this->warn('Kein Relay eingerichtet: ANDOCK_TURN_URLS und ANDOCK_TURN_SECRET fehlen. Das Livebild klappt nur, wo ein direkter Weg besteht.');

            return self::FAILURE;
        }
        $access = collect(IceServers::for('check'))->firstWhere('username');
        $ok = true;
        foreach ($access['urls'] as $url) {
            if (!preg_match('/^turn:(\[[0-9a-f:]+\]|[^:?]+)(?::(\d+))?(\?transport=udp)?$/i', $url, $match)) {
                $this->line("– $url: nicht geprüft (dieser Befehl prüft nur TURN über UDP).");

                continue;
            }
            try {
                $relayed = $this->allocate($match[1], (int) ($match[2] ?? 3478), $access['username'], $access['credential']);
                $this->info("✓ $url: Zugang angenommen, Relay-Adresse $relayed.");
            } catch (\RuntimeException $error) {
                $ok = false;
                $this->error("✗ $url: ".$error->getMessage());
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function allocate(string $host, int $port, string $username, string $password): string
    {
        $socket = @stream_socket_client("udp://$host:$port", $code, $message, (float) $this->option('timeout'));
        if (!$socket) throw new \RuntimeException("Adresse nicht erreichbar ($message).");
        stream_set_timeout($socket, (int) $this->option('timeout'));
        $transport = [self::TRANSPORT => "\x11\x00\x00\x00"];
        try {
            $first = $this->exchange($socket, self::ALLOCATE, $transport);
            if (($first['code'] ?? 0) !== 401 || !isset($first[self::REALM], $first[self::NONCE])) {
                throw new \RuntimeException('Unerwartete Antwort; dort läuft vermutlich kein TURN-Server'.(isset($first['code']) ? " (Fehler {$first['code']})." : '.'));
            }
            $login = [self::USERNAME => $username, self::REALM => $first[self::REALM], self::NONCE => $first[self::NONCE]];
            $key = md5("$username:{$first[self::REALM]}:$password", true);
            $second = $this->exchange($socket, self::ALLOCATE, $login + $transport, $key);
            if (isset($second['code'])) {
                throw new \RuntimeException(match ($second['code']) {
                    400, 401, 431 => 'Zugang abgelehnt. ANDOCK_TURN_SECRET stimmt nicht mit dem static-auth-secret des Servers überein, oder die Uhren weichen stark ab.',
                    486 => 'Kontingent erschöpft (user-quota oder total-quota).',
                    508 => 'Keine freien Relay-Ports (min-port/max-port).',
                    default => "Fehler {$second['code']}: {$second['reason']}",
                });
            }
            if (!isset($second[self::RELAYED])) throw new \RuntimeException('Antwort ohne Relay-Adresse.');
            // Give the address back at once.
            $this->exchange($socket, self::REFRESH, $login + [self::LIFETIME => "\x00\x00\x00\x00"], $key);

            return $this->address($second[self::RELAYED]);
        } finally {
            fclose($socket);
        }
    }

    /** @return array<int|string, mixed> attributes by type; `code` and `reason` for an error answer */
    private function exchange($socket, int $method, array $attributes, ?string $key = null): array
    {
        $id = random_bytes(12);
        $body = '';
        foreach ($attributes as $type => $value) {
            $body .= pack('nn', $type, strlen($value)).$value.str_repeat("\x00", (4 - strlen($value) % 4) % 4);
        }
        if ($key !== null) {
            // The length already counts the integrity attribute that is being computed.
            $signed = pack('nn', $method, strlen($body) + 24).self::COOKIE.$id.$body;
            $body .= pack('nn', self::INTEGRITY, 20).hash_hmac('sha1', $signed, $key, true);
        }
        if (@fwrite($socket, pack('nn', $method, strlen($body)).self::COOKIE.$id.$body) === false) {
            throw new \RuntimeException('Senden nicht möglich.');
        }
        $answer = @fread($socket, 2048);
        if ($answer === false || strlen($answer) < 20 || substr($answer, 8, 12) !== $id) {
            throw new \RuntimeException('Keine Antwort. Port oder Firewall prüfen (UDP).');
        }
        $found = [];
        for ($at = 20; $at + 4 <= strlen($answer);) {
            ['type' => $type, 'size' => $size] = unpack('ntype/nsize', $answer, $at);
            $found[$type] ??= substr($answer, $at + 4, $size);
            $at += 4 + $size + (4 - $size % 4) % 4;
        }
        if (isset($found[self::ERROR]) && strlen($found[self::ERROR]) >= 4) {
            $found['code'] = (ord($found[self::ERROR][2]) & 7) * 100 + ord($found[self::ERROR][3]);
            $found['reason'] = substr($found[self::ERROR], 4);
        }

        return $found;
    }

    private function address(string $value): string
    {
        $port = unpack('n', $value, 2)[1] ^ 0x2112;
        if (ord($value[1]) === 1) return long2ip(unpack('N', $value, 4)[1] ^ 0x2112A442).":$port";

        return "IPv6, Port $port";
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\PairingCode;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Brings a phone with the app "Andock Mobil" to the server. Either the owner makes a code in the
 * dashboard or in Andock and the phone hands it in once, or the owner signs in inside the app.
 * Both ways the phone keeps no password: it gets an access of its own that can be withdrawn at any time.
 */
class PairingController extends Controller
{
    private const INVALID = 'Der Kopplungscode ist ungültig oder abgelaufen. Erzeuge einen neuen.';

    /** Wrong passwords for one account from one address before the sign-in of a phone pauses. */
    private const LOGIN_FAILURES = 5;

    private const LOGIN_FAILURE_SECONDS = 900;

    /** The site of an account that signs in a phone before any computer. */
    private const FIRST_SITE = 'Mein Standort';

    /** The owner asks for a code: for a device a computer already reports, or for a new one at a site. */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('andock_user');
        $data = $request->validate([
            'device' => ['sometimes', 'integer'],
            'agent_id' => ['sometimes', 'integer'],
            'device_key' => ['required_with:agent_id', 'string', 'max:200'],
            'site_id' => ['sometimes', 'integer'],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $owned = fn ($query) => $query->where('user_id', $user->id);
        if (isset($data['device'])) {
            $device = Device::whereKey($data['device'])->whereHas('site', $owned)->firstOrFail();
            [$siteId, $key, $name] = [$device->site_id, $device->device_id, $device->name ?: $device->model];
        } elseif (isset($data['agent_id'])) {
            // Andock at the site asks for the phone it has in front of it.
            $agent = Agent::whereKey($data['agent_id'])->where('kind', Agent::COMPUTER)->whereHas('site', $owned)->firstOrFail();
            $known = Device::where('agent_id', $agent->id)->where('device_id', $data['device_key'])->first();
            [$siteId, $key, $name] = [$agent->site_id, $data['device_key'], $known?->name ?: $known?->model];
        } elseif (isset($data['site_id'])) {
            [$siteId, $key, $name] = [Site::whereKey($data['site_id'])->where('user_id', $user->id)->firstOrFail()->id, null, null];
        } else {
            return response()->json(['message' => 'Wähle ein Gerät oder einen Standort.'], 422);
        }

        PairingCode::where('expires_at', '<', now()->subDay())->delete();
        do {
            $code = PairingCode::generate();
        } while (PairingCode::where('code_hash', PairingCode::hash($code))->exists());
        $entry = PairingCode::create([
            'site_id' => $siteId, 'user_id' => $user->id, 'device_key' => $key, 'name' => trim((string) ($data['name'] ?? '')) ?: $name,
            'code_hash' => PairingCode::hash($code), 'expires_at' => now()->addSeconds(PairingCode::SECONDS),
        ]);
        $server = self::server($request);

        return response()->json([
            'code' => substr($code, 0, 4).'-'.substr($code, 4),
            'server' => $server,
            'link' => 'andock://pair?u='.rawurlencode($server).'&c='.$code,
            'expires_at' => $entry->expires_at->toIso8601String(),
            'seconds' => PairingCode::SECONDS,
            'server_time' => now()->toIso8601String(),
        ], 201)->header('Cache-Control', 'no-store');
    }

    /** The phone hands in its code and becomes an agent that reports itself. */
    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'install_id' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $hash = PairingCode::hash($data['code']);

        return DB::transaction(function () use ($data, $hash): JsonResponse {
            // Taking the code and marking it used is one step, so it works exactly once.
            if (!PairingCode::where('code_hash', $hash)->whereNull('used_at')->where('expires_at', '>', now())->update(['used_at' => now()])) {
                return response()->json(['message' => self::INVALID], 422);
            }
            $entry = PairingCode::where('code_hash', $hash)->firstOrFail();
            $key = $entry->device_key ?: self::newKey();
            $name = $entry->name ?: trim((string) ($data['name'] ?? '')) ?: trim((string) ($data['model'] ?? '')) ?: 'Handy';
            [$agent, $answer] = self::admit($entry->site_id, $entry->user_id, $key, $name, $data);
            $entry->update(['agent_id' => $agent->id]);

            return $answer;
        });
    }

    /**
     * The phone signs in with the owner's e-mail address and password instead of a code. The password
     * only proves who is asking: the phone gets the same access of its own as with a code, no user session.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Not checked as an address: a mistyped one gets the same answer as an unknown one.
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'model' => ['sometimes', 'nullable', 'string', 'max:120'],
            'install_id' => ['sometimes', 'nullable', 'string', 'max:80'],
            'site_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $email = Str::lower(trim($data['email']));
        // Counted per address and sender, so guessing one account is slow and a stranger cannot lock its owner out.
        $attempts = 'pair-login:'.hash('sha256', $email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($attempts, self::LOGIN_FAILURES)) {
            $seconds = RateLimiter::availableIn($attempts);
            $minutes = (int) ceil($seconds / 60);

            return response()->json(['message' => 'Zu viele Fehlversuche. Versuche es in '.($minutes > 1 ? $minutes.' Minuten' : 'einer Minute').' erneut.'], 429)
                ->header('Retry-After', (string) $seconds);
        }
        $user = User::where('email', $email)->first();
        // An unknown address is hashed against as well; otherwise the quick answer would tell which accounts exist.
        if (!Hash::check($data['password'], $user?->password ?? self::nobody()) || !$user) {
            RateLimiter::hit($attempts, self::LOGIN_FAILURE_SECONDS);

            return response()->json(['message' => 'E-Mail-Adresse oder Passwort ist ungültig.'], 422);
        }
        RateLimiter::clear($attempts);

        // The reads come first here, and SQLite refuses to turn them into a write when something else wrote
        // in between (a heartbeat, a second tap) instead of waiting. Nothing has happened by then, so it starts over.
        return DB::transaction(function () use ($data, $user): JsonResponse {
            $sites = Site::where('user_id', $user->id)->orderBy('name')->get(['id', 'name']);
            $wanted = isset($data['site_id']) ? (int) $data['site_id'] : null;
            if ($wanted !== null && !$sites->contains('id', $wanted)) {
                return response()->json(['message' => 'Dieser Standort gehört nicht zu deinem Konto.'], 422);
            }
            // Signing in again on the same installation keeps its device; otherwise the phone would be listed twice.
            $install = trim((string) ($data['install_id'] ?? ''));
            $held = $install === '' ? null : Agent::where('kind', Agent::PHONE)->where('install_id', $install)->whereNotNull('device_key')
                ->whereIn('site_id', $wanted !== null ? [$wanted] : $sites->pluck('id'))->latest('id')->first();
            if (!$held && $wanted === null && $sites->count() > 1) {
                return response()->json(['message' => 'Wähle einen Standort.', 'sites' => $sites->map(fn (Site $site) => ['id' => $site->id, 'name' => $site->name])->values()], 409)
                    ->header('Cache-Control', 'no-store');
            }
            // An account that only has a phone needs a site as well.
            $siteId = $held?->site_id ?? $wanted ?? ($sites->first() ?? Site::forUser($user, self::FIRST_SITE))->id;
            $name = $held?->name ?: trim((string) ($data['name'] ?? '')) ?: trim((string) ($data['model'] ?? '')) ?: 'Handy';

            return self::admit($siteId, $user->id, $held?->device_key ?? self::newKey(), $name, $data, ['method' => 'login'])[1];
        }, 3);
    }

    /** A password hash nobody knows the password of, made once with the cost every account is hashed with. */
    private static function nobody(): string
    {
        return Cache::rememberForever('pair-login:nobody:'.config('hashing.bcrypt.rounds'), fn () => Hash::make(Str::random(40)));
    }

    /** The id of a phone no computer has reported. */
    private static function newKey(): string
    {
        return hash('sha256', 'direct:'.Str::uuid());
    }

    /**
     * Makes the phone an agent that reports this one device, and writes the answer that carries its token.
     *
     * @param  array<string, mixed>  $data  what the phone sent about itself (`model`, `install_id`)
     * @param  array<string, mixed>  $audit  what the audit log notes besides the device
     * @return array{0: Agent, 1: JsonResponse}
     */
    private static function admit(int $siteId, int $userId, string $key, string $name, array $data, array $audit = []): array
    {
        $token = Str::random(64);
        $install = trim((string) ($data['install_id'] ?? '')) ?: null;
        $fields = ['name' => $name, 'token_hash' => hash('sha256', $token), 'last_error' => null, 'install_id' => $install,
            'meta' => array_filter(['model' => $data['model'] ?? null])];
        // Pairing the same phone again replaces its old access.
        $agent = Agent::where('site_id', $siteId)->where('kind', Agent::PHONE)->where('device_key', $key)->first();
        if ($agent) {
            $agent->update($fields);
        } else {
            $agent = Agent::create($fields + ['site_id' => $siteId, 'agent_id' => 'phone-'.Str::uuid(), 'kind' => Agent::PHONE, 'device_key' => $key,
                'capabilities' => []]);
        }
        if ($install) {
            // One installation holds one access: what it had before, for another device or site of this owner, ends here.
            Agent::where('kind', Agent::PHONE)->where('install_id', $install)->whereKeyNot($agent->id)
                ->whereIn('site_id', Site::where('user_id', $userId)->select('id'))->get()->each->delete();
        }
        AuditLog::create(['site_id' => $siteId, 'agent_id' => $agent->id, 'action' => 'agent.paired', 'actor' => 'user:'.$userId, 'meta' => ['device_id' => $key] + $audit]);

        return [$agent, response()->json([
            'agent_id' => $agent->id, 'token' => $token, 'device_id' => $key, 'name' => $name,
            'site_name' => Site::whereKey($siteId)->value('name'), 'server_time' => now()->toIso8601String(),
        ], 201)->header('Cache-Control', 'no-store')];
    }

    /** The address the phone reaches this server at: the one the owner is using right now. */
    public static function server(Request $request): string
    {
        $configured = rtrim((string) config('app.url'), '/');
        // Behind the web server's proxy the request may not know its outer scheme; the configured address does.
        if (!str_contains((string) $request->headers->get('host'), ':') && parse_url($configured, PHP_URL_HOST) === $request->getHost()) {
            return $configured;
        }

        return $request->getSchemeAndHttpHost();
    }
}

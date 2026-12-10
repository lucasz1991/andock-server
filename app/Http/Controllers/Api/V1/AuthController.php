<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $hasUsers = User::exists();
        $user = User::create([
            'name' => trim($data['name']),
            'email' => Str::lower(trim($data['email'])),
            'password' => $data['password'],
        ]);
        if (!$hasUsers) { \App\Models\Site::whereNull('user_id')->update(['user_id' => $user->id]); }

        return response()->json($this->tokenResponse($user, 'client'), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', Str::lower(trim($data['email'])))->first();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'E-Mail-Adresse oder Passwort ist ungültig.'], 422);
        }

        return response()->json($this->tokenResponse($user, 'client'));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->attributes->get('andock_user')]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('andock_api_token')?->delete();
        return response()->json(['ok' => true]);
    }

    /** @return array{token: string, user: User} */
    private function tokenResponse(User $user, string $name): array
    {
        $plainToken = Str::random(80);
        ApiToken::create([
            'user_id' => $user->id,
            'name' => $name,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(30),
        ]);

        return ['token' => $plainToken, 'user' => $user];
    }
}

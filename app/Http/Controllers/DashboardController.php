<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\Recording;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc'], 'password' => ['required', 'string']]);
        if (!Auth::attempt(['email' => Str::lower(trim($data['email'])), 'password' => $data['password']])) return back()->withErrors(['email' => 'E-Mail-Adresse oder Passwort ist ungültig.'])->onlyInput('email');
        $request->session()->regenerate();
        $request->session()->put('andock_api_token', $this->issueToken($request->user(), 'dashboard'));
        return redirect()->route('dashboard.view');
    }

    public function register(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'], 'password' => ['required', 'string', 'min:8', 'confirmed']]);
        $hasUsers = User::exists();
        $user = User::create(['name' => trim($data['name']), 'email' => Str::lower(trim($data['email'])), 'password' => $data['password']]);
        if (!$hasUsers) { \App\Models\Site::whereNull('user_id')->update(['user_id' => $user->id]); }
        Auth::login($user); $request->session()->regenerate(); $request->session()->put('andock_api_token', $this->issueToken($user, 'dashboard'));
        return redirect()->route('dashboard.view');
    }

    public function logout(Request $request)
    {
        if ($token = $request->session()->pull('andock_api_token')) ApiToken::where('token_hash', hash('sha256', $token))->delete();
        Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function index(Request $request)
    {
        if (!Auth::check() || !$request->session()->has('andock_api_token')) return redirect()->route('login');
        return view('dashboard', ['apiToken' => $request->session()->get('andock_api_token'), 'user' => $request->user()]);
    }

    public function download(Request $request, Recording $recording)
    {
        abort_unless(Auth::check() && $recording->status === 'available' && $recording->storage_path && $recording->site()->where('user_id', $request->user()->id)->exists(), 404);
        return Storage::disk('local')->download($recording->storage_path, $recording->name, ['Content-Type' => $recording->mime_type ?: 'application/octet-stream']);
    }

    private function issueToken(User $user, string $name): string
    {
        $plainToken = Str::random(80);
        ApiToken::create(['user_id' => $user->id, 'name' => $name, 'token_hash' => hash('sha256', $plainToken)]);
        return $plainToken;
    }
}

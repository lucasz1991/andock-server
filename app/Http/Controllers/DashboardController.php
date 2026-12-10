<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\PairingController;
use App\Models\ApiToken;
use App\Models\Device;
use App\Models\Recording;
use App\Models\User;
use App\Support\DesktopApp;
use App\Support\MobileApp;
use App\Support\Routes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc'], 'password' => ['required', 'string']]);
        if (!Auth::attempt(['email' => Str::lower(trim($data['email'])), 'password' => $data['password']])) {
            return back()->withErrors(['email' => 'E-Mail-Adresse oder Passwort ist ungültig.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        // Back to the page that asked for the login (the app download), otherwise to the overview.
        return redirect()->intended(route('dashboard.view'));
    }

    public function register(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'], 'password' => ['required', 'string', 'min:8', 'confirmed']]);
        $hasUsers = User::exists();
        $user = User::create(['name' => trim($data['name']), 'email' => Str::lower(trim($data['email'])), 'password' => $data['password']]);
        if (!$hasUsers) { \App\Models\Site::whereNull('user_id')->update(['user_id' => $user->id]); }
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->intended(route('dashboard.view'));
    }

    public function logout(Request $request)
    {
        if ($token = $request->session()->pull('andock_api_token')) {
            ApiToken::where('token_hash', hash('sha256', $token))->delete();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    private const PAGES = ['dashboard', 'devices', 'monitoring', 'recordings', 'events', 'activity', 'settings'];

    public function index(Request $request, string $page = 'dashboard')
    {
        if (!Auth::check()) return redirect()->route('login');
        abort_unless(in_array($page, self::PAGES, true), 404);

        // The page "Geräte" offers the phone app and the desktop app, and names the address the phone app has to sign in at.
        $extra = $page === 'devices' ? ['app' => MobileApp::find(), 'desktop' => DesktopApp::all(), 'server' => PairingController::server($request)] : [];

        return view('pages.'.$page, ['user' => $request->user(), 'page' => $page] + $extra);
    }

    /** Where the QR code of the page "Geräte" leads: to that page, on the phone that scanned it. */
    public function app(Request $request)
    {
        return Auth::check() ? redirect()->route('page', 'devices') : $this->loginThenDevices($request);
    }

    /** The phone app as a file, for signed-in users only. */
    public function appDownload(Request $request)
    {
        if (!Auth::check()) return $this->loginThenDevices($request);
        abort_unless($app = MobileApp::find(), 404);

        // Fixed type and no sniffing, so a browser hands the file to the installer and nothing else.
        return response()->download($app['path'], $app['name'], ['Content-Type' => 'application/vnd.android.package-archive', 'X-Content-Type-Options' => 'nosniff'])
            ->setPrivate();
    }

    /** An installer of the desktop app as a file, for signed-in users only. The address names a platform, never a file. */
    public function desktopDownload(Request $request, string $platform)
    {
        if (!Auth::check()) return $this->loginThenDevices($request);
        abort_unless($app = DesktopApp::find($platform), 404);
        // The response streams the file from disk in small parts; about 180 MB over a slow line must not end at the time limit.
        set_time_limit(0);

        return response()->download($app['path'], $app['name'], ['Content-Type' => $app['type'], 'X-Content-Type-Options' => 'nosniff'])
            ->setPrivate();
    }

    /** Sends a guest to the login and remembers that the way led to the app download. */
    private function loginThenDevices(Request $request)
    {
        $request->session()->put('url.intended', route('page', 'devices'));

        return redirect()->route('login');
    }

    public function device(Request $request, Device $device)
    {
        if (!Auth::check()) return redirect()->route('login');
        abort_unless($device->site()->where('user_id', $request->user()->id)->exists(), 404);

        // The page is about the phone, whichever of its routes the address names.
        return view('pages.device', ['user' => $request->user(), 'page' => 'device', 'device' => Routes::merge(Routes::siblings($device))]);
    }

    public function download(Request $request, Recording $recording)
    {
        abort_unless(Auth::check() && $recording->status === 'available' && $recording->storage_path && $recording->site()->where('user_id', $request->user()->id)->exists(), 404);
        // The type comes from the stored extension, never from the uploaded content.
        $type = Recording::MIME_TYPES[pathinfo($recording->storage_path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
        $headers = ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff'];
        if ($request->boolean('inline') && $type !== 'application/octet-stream') {
            // A file response answers range requests, which the video player needs for seeking.
            return response()->file(Storage::disk('local')->path($recording->storage_path), $headers);
        }

        return Storage::disk('local')->download($recording->storage_path, $recording->name, $headers);
    }
}

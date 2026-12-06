<?php

namespace App\Http\Controllers;

use App\Models\Recording;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string']]);
        if (!hash_equals((string) config('services.andock.admin_token'), $data['token'])) {
            return back()->withErrors(['token' => 'Admin-Token ungültig.']);
        }
        $request->session()->regenerate();
        $request->session()->put('andock_admin_token', $data['token']);
        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        $request->session()->forget('andock_admin_token');
        return redirect()->route('login');
    }

    public function index(Request $request)
    {
        if (!$request->session()->has('andock_admin_token')) return redirect()->route('login');
        return view('dashboard', ['adminToken' => $request->session()->get('andock_admin_token')]);
    }

    public function download(Request $request, Recording $recording)
    {
        abort_unless($request->session()->has('andock_admin_token') && $recording->status === 'available' && $recording->storage_path, 404);
        return Storage::disk('local')->download($recording->storage_path, $recording->name, ['Content-Type' => $recording->mime_type ?: 'application/octet-stream']);
    }
}

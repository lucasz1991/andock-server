<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Recording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RecordingController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $data = $request->validate(['recording' => ['required', 'file', 'max:2097152'], 'name' => ['required', 'string', 'max:255'], 'device_id' => ['nullable', 'string', 'max:200'], 'sha256' => ['required', 'size:64'], 'duration' => ['nullable', 'numeric', 'min:0'], 'recorded_at' => ['nullable', 'date'], 'reason' => ['nullable', 'string', 'max:160'], 'meta' => ['nullable', 'json']]);
        $file = $request->file('recording');
        $hash = hash_file('sha256', $file->getRealPath());
        if (!hash_equals(strtolower($data['sha256']), $hash)) return response()->json(['message' => 'SHA-256-Prüfsumme stimmt nicht.'], 422);
        $id = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension() ?: 'bin');
        abort_unless(in_array($extension, ['mp4', 'webm', 'png'], true), 422, 'Dateiformat nicht erlaubt.');
        $path = $file->storeAs('recordings/'.$agent->site_id, $id.'.'.$extension, 'local');
        $recording = Recording::create(['id' => $id, 'site_id' => $agent->site_id, 'agent_id' => $agent->id, 'device_id' => $data['device_id'] ?? null, 'name' => $data['name'], 'storage_path' => $path, 'mime_type' => $file->getMimeType(), 'bytes' => $file->getSize(), 'sha256' => $hash, 'duration' => $data['duration'] ?? null, 'recorded_at' => $data['recorded_at'] ?? now(), 'status' => 'available', 'upload_progress' => 100, 'reason' => $data['reason'] ?? null, 'meta' => isset($data['meta']) ? json_decode($data['meta'], true) : null]);
        return response()->json(['recording' => $recording], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Recording::with(['site:id,name', 'agent:id,name'])->whereHas('site', fn ($sites) => $sites->where('user_id', $request->attributes->get('andock_user')->id))->latest('recorded_at');
        if ($request->filled('site_id')) $query->where('site_id', $request->integer('site_id'));
        return response()->json(['recordings' => $query->paginate(min($request->integer('per_page', 25), 100))]);
    }

    public function download(Request $request, Recording $recording)
    {
        abort_unless($recording->status === 'available' && $recording->storage_path && $recording->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 404);
        return Storage::disk('local')->download($recording->storage_path, $recording->name, ['Content-Type' => $recording->mime_type ?: 'application/octet-stream']);
    }
}

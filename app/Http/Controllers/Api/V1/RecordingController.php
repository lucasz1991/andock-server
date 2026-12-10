<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Command;
use App\Models\Recording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        abort_unless(in_array($extension, Recording::EXTENSIONS, true), 422, 'Dateiformat nicht erlaubt.');
        $path = $file->storeAs('recordings/'.$agent->site_id, $id.'.'.$extension, 'local');
        $recording = Recording::create(['id' => $id, 'site_id' => $agent->site_id, 'agent_id' => $agent->id, 'device_id' => $data['device_id'] ?? null, 'name' => $data['name'], 'storage_path' => $path, 'mime_type' => $file->getMimeType(), 'bytes' => $file->getSize(), 'sha256' => $hash, 'duration' => $data['duration'] ?? null, 'recorded_at' => $data['recorded_at'] ?? now(), 'status' => 'available', 'upload_progress' => 100, 'reason' => $data['reason'] ?? null, 'meta' => isset($data['meta']) ? json_decode($data['meta'], true) : null]);
        return response()->json(['recording' => $recording], 201);
    }

    /**
     * The computer reports which recordings lie in its local archive. They are
     * listed as metadata, so the dashboard can show them and ask for an upload.
     */
    public function reportIndex(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $data = $request->validate([
            'recordings' => ['present', 'array', 'max:5000'],
            'recordings.*.key' => ['required', 'string', 'max:500'],
            'recordings.*.name' => ['required', 'string', 'max:255'],
            'recordings.*.device_id' => ['nullable', 'string', 'max:200'],
            'recordings.*.bytes' => ['required', 'integer', 'min:0'],
            'recordings.*.duration' => ['nullable', 'numeric', 'min:0'],
            'recordings.*.recorded_at' => ['nullable', 'date'],
            'recordings.*.reason' => ['nullable', 'string', 'max:160'],
        ]);

        DB::transaction(function () use ($agent, $data): void {
            $known = Recording::where('agent_id', $agent->id)->whereNotNull('local_key')->get()->keyBy('local_key');
            foreach ($data['recordings'] as $entry) {
                $fields = ['device_id' => $entry['device_id'] ?? null, 'name' => $entry['name'], 'bytes' => $entry['bytes'], 'duration' => $entry['duration'] ?? null, 'recorded_at' => $entry['recorded_at'] ?? now(), 'reason' => $entry['reason'] ?? null];
                $existing = $known->get($entry['key']);
                if (!$existing) {
                    Recording::create(['id' => (string) Str::uuid(), 'site_id' => $agent->site_id, 'agent_id' => $agent->id, 'local_key' => $entry['key'], 'status' => 'metadata'] + $fields);
                } elseif ($existing->status !== 'available') {
                    // Keep what an upload in progress has already established about the file.
                    $existing->update($existing->status === 'uploading' ? array_diff_key($fields, ['bytes' => 0]) : $fields);
                }
            }
            // Entries without a central copy disappear when the local file is gone.
            Recording::where('agent_id', $agent->id)->whereIn('status', ['metadata', 'requested'])->whereNotNull('local_key')
                ->whereNotIn('local_key', array_column($data['recordings'], 'key'))->delete();
        });

        return response()->json(['ok' => true, 'count' => count($data['recordings'])]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Recording::with(['site:id,name', 'agent:id,name'])
            ->whereHas('site', fn ($sites) => $sites->where('user_id', $request->attributes->get('andock_user')->id))
            ->latest('recorded_at');
        if ($request->filled('id')) $query->where('id', $request->string('id'));
        if ($request->filled('site_id')) $query->where('site_id', $request->integer('site_id'));
        if ($request->filled('agent_id')) $query->where('agent_id', $request->integer('agent_id'));
        if ($request->filled('device_id')) $query->where('device_id', $request->string('device_id'));
        if ($request->filled('status')) $query->where('status', $request->string('status'));
        if ($request->input('type') === 'image') $query->where('name', 'like', '%.png');
        if ($request->input('type') === 'video') $query->where('name', 'not like', '%.png');
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        if (!empty($range['from'])) $query->where('recorded_at', '>=', $request->date('from'));
        if (!empty($range['to'])) $query->where('recorded_at', '<=', $request->date('to'));

        return response()->json(['recordings' => $query->paginate(min($request->integer('per_page', 25), 200))]);
    }

    /** Ask the computer at the site to upload a recording that so far only exists there. */
    public function requestUpload(Request $request, Recording $recording): JsonResponse
    {
        $user = $request->attributes->get('andock_user');
        abort_unless($recording->site()->where('user_id', $user->id)->exists(), 404);
        if (!in_array($recording->status, ['metadata', 'requested'], true) || !$recording->local_key) {
            return response()->json(['message' => 'Diese Aufnahme liegt bereits zentral vor oder wird gerade übertragen.'], 409);
        }
        $command = Command::create([
            'id' => (string) Str::uuid(), 'site_id' => $recording->site_id, 'agent_id' => $recording->agent_id, 'device_id' => $recording->device_id,
            'type' => 'upload_recording', 'payload' => ['recording_id' => $recording->id, 'key' => $recording->local_key, 'name' => $recording->name],
            'expires_at' => now()->addMinutes(15),
        ]);
        $recording->update(['status' => 'requested']);
        AuditLog::create(['site_id' => $recording->site_id, 'agent_id' => $recording->agent_id, 'command_id' => $command->id, 'action' => 'recording.requested', 'actor' => 'user:'.$user->id]);

        return response()->json(['recording' => $recording, 'command' => $command], 202);
    }

    /** Removes the central copy. A file that still lies at the site is listed again with its next report. */
    public function destroy(Request $request, Recording $recording): JsonResponse
    {
        $user = $request->attributes->get('andock_user');
        abort_unless($recording->site()->where('user_id', $user->id)->exists(), 404);
        if ($recording->status !== 'available') {
            return response()->json(['message' => 'Nur zentral gespeicherte Aufnahmen lassen sich hier löschen.'], 409);
        }
        if ($recording->storage_path) Storage::disk('local')->delete($recording->storage_path);
        AuditLog::create(['site_id' => $recording->site_id, 'agent_id' => $recording->agent_id, 'action' => 'recording.deleted', 'actor' => 'user:'.$user->id, 'meta' => ['name' => $recording->name, 'bytes' => $recording->bytes]]);
        $recording->delete();

        return response()->json(['ok' => true]);
    }

    public function download(Request $request, Recording $recording)
    {
        abort_unless($recording->status === 'available' && $recording->storage_path && $recording->site()->where('user_id', $request->attributes->get('andock_user')->id)->exists(), 404);
        return Storage::disk('local')->download($recording->storage_path, $recording->name, ['Content-Type' => $recording->mime_type ?: 'application/octet-stream']);
    }
}

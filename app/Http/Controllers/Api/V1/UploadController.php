<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Recording;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Upload of a recording in parts. A transfer that breaks off continues at the
 * byte the server already holds; the file only becomes available once its
 * size and SHA-256 checksum match what the computer announced.
 */
class UploadController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->attributes->get('andock_agent');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'bytes' => ['required', 'integer', 'min:1', 'max:'.config('andock.max_recording_bytes')],
            'sha256' => ['required', 'string', 'size:64', 'regex:/^[0-9a-fA-F]+$/'],
            'device_id' => ['nullable', 'string', 'max:200'],
            'duration' => ['nullable', 'numeric', 'min:0'],
            'recorded_at' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:160'],
            'key' => ['nullable', 'string', 'max:500'],
            'recording_id' => ['nullable', 'uuid'],
        ]);
        abort_unless(in_array(self::extension($data['name']), Recording::EXTENSIONS, true), 422, 'Dateiformat nicht erlaubt.');
        $sha256 = strtolower($data['sha256']);

        $mine = fn () => Recording::where('agent_id', $agent->id);
        $recording = (!empty($data['recording_id']) ? $mine()->find($data['recording_id']) : null)
            ?? (!empty($data['key']) ? $mine()->where('local_key', $data['key'])->first() : null)
            ?? $mine()->where('sha256', $sha256)->whereIn('status', ['uploading', 'available'])->first();

        if ($recording?->status === 'available') {
            if ($recording->sha256 === $sha256) {
                return response()->json(['recording' => $recording, 'complete' => true]);
            }
            $recording = null; // the local file changed: store it as a new recording
        }

        $fields = ['name' => $data['name'], 'bytes' => $data['bytes'], 'sha256' => $sha256, 'status' => 'uploading'];
        foreach (['device_id', 'duration', 'recorded_at', 'reason'] as $optional) {
            if (isset($data[$optional])) $fields[$optional] = $data[$optional];
        }
        if ($recording) {
            if ($recording->sha256 !== $sha256) Storage::disk('local')->delete(self::part($recording));
            $recording->update($fields);
        } else {
            $recording = Recording::create(['id' => (string) Str::uuid(), 'site_id' => $agent->site_id, 'agent_id' => $agent->id, 'local_key' => $data['key'] ?? null, 'recorded_at' => now()] + $fields);
        }
        $offset = self::received($recording);
        $recording->update(['upload_progress' => self::percent($offset, $recording->bytes)]);

        return response()->json(['recording' => $recording, 'complete' => false, 'offset' => $offset, 'chunk_bytes' => (int) config('andock.upload_chunk_bytes')], 201);
    }

    public function append(Request $request, Recording $recording): JsonResponse
    {
        if ($denied = $this->denied($request, $recording)) return $denied;
        $received = self::received($recording);
        if ($request->integer('offset') !== $received) {
            return response()->json(['message' => 'Der Teil schließt nicht an die empfangenen Daten an.', 'offset' => $received], 409);
        }
        $chunk = $request->getContent();
        $length = strlen($chunk);
        if ($length === 0 || $length > (int) config('andock.upload_chunk_bytes') || $received + $length > $recording->bytes) {
            return response()->json(['message' => 'Der Teil hat eine ungültige Größe.', 'offset' => $received], 422);
        }
        $disk = Storage::disk('local');
        $disk->makeDirectory('uploads');
        if (file_put_contents($disk->path(self::part($recording)), $chunk, FILE_APPEND | LOCK_EX) !== $length) {
            return response()->json(['message' => 'Der Teil konnte nicht gespeichert werden.'], 500);
        }
        $received += $length;
        $recording->update(['upload_progress' => self::percent($received, $recording->bytes)]);

        return response()->json(['offset' => $received]);
    }

    public function complete(Request $request, Recording $recording): JsonResponse
    {
        if ($denied = $this->denied($request, $recording)) return $denied;
        $disk = Storage::disk('local');
        $received = self::received($recording);
        if ($received !== $recording->bytes) {
            return response()->json(['message' => 'Die Übertragung ist noch nicht vollständig.', 'offset' => $received], 409);
        }
        if (!hash_equals($recording->sha256, hash_file('sha256', $disk->path(self::part($recording))))) {
            $disk->delete(self::part($recording));
            $recording->update(['upload_progress' => 0]);

            return response()->json(['message' => 'SHA-256-Prüfsumme stimmt nicht.', 'offset' => 0], 422);
        }
        $extension = self::extension($recording->name);
        $path = 'recordings/'.$recording->site_id.'/'.$recording->id.'.'.$extension;
        $disk->move(self::part($recording), $path);
        $recording->update(['storage_path' => $path, 'mime_type' => Recording::MIME_TYPES[$extension], 'status' => 'available', 'upload_progress' => 100]);

        return response()->json(['recording' => $recording]);
    }

    private function denied(Request $request, Recording $recording): ?JsonResponse
    {
        if ($recording->agent_id !== $request->attributes->get('andock_agent')->id) {
            return response()->json(['message' => 'Aufnahme gehört nicht zu diesem Agenten.'], 403);
        }

        return $recording->status === 'uploading' ? null : response()->json(['message' => 'Für diese Aufnahme läuft keine Übertragung.'], 409);
    }

    private static function part(Recording $recording): string
    {
        return 'uploads/'.$recording->id.'.part';
    }

    private static function received(Recording $recording): int
    {
        $disk = Storage::disk('local');
        clearstatcache();

        return $disk->exists(self::part($recording)) ? $disk->size(self::part($recording)) : 0;
    }

    private static function percent(int $received, int $total): int
    {
        // 100 is reserved for a verified file.
        return $total > 0 ? min(99, (int) floor($received * 100 / $total)) : 0;
    }

    private static function extension(string $name): string
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }
}

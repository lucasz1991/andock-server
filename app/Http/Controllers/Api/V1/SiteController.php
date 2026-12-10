<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteController extends Controller
{
    public function update(Request $request, Site $site): JsonResponse
    {
        $user = $request->attributes->get('andock_user');
        abort_unless($site->user_id === $user->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'min:1', 'max:120']]);

        // The slug stays as it is: it is only an internal key.
        $site->update(['name' => trim($data['name'])]);
        AuditLog::create(['site_id' => $site->id, 'action' => 'site.renamed', 'actor' => 'user:'.$user->id, 'meta' => $data]);

        return response()->json(['site' => $site->only(['id', 'name', 'slug'])]);
    }
}

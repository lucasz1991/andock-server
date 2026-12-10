<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $user = $request->attributes->get('andock_user');
        $data = $request->validate(['notify_events' => ['required', 'boolean']]);
        $user->forceFill(['notify_events' => $data['notify_events']])->save();

        return response()->json(['account' => ['email' => $user->email, 'notify_events' => (bool) $user->notify_events]]);
    }
}

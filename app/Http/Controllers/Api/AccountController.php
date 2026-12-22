<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /** Who the token belongs to. The desktop app calls this to test the connection. */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
            'token' => ['name' => $request->attributes->get('api_token')?->name],
            'app' => [
                'name' => config('app.name'),
                'url' => url('/'),
                'timezone' => config('app.timezone'),
                'currency' => 'INR',
            ],
            'server_time' => now()->toIso8601String(),
        ]]);
    }
}

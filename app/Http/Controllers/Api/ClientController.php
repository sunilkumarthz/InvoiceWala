<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\JsonResponse;

class ClientController extends Controller
{
    /**
     * Every client (id and name), sorted by name, for the desktop invoice form.
     * GET /api/v1/clients
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Client::orderBy('name')->orderBy('id')->get(['id', 'name'])]);
    }
}

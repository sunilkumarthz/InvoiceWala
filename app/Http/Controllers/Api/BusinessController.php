<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use Illuminate\Http\JsonResponse;

class BusinessController extends Controller
{
    /**
     * Every business (id and name), oldest first: the first one is the default for a new invoice.
     * GET /api/v1/businesses
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Profile::orderBy('id')->get(['id', 'name'])]);
    }
}

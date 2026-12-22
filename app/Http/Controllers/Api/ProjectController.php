<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProjectController extends Controller
{
    /** Every project, archived ones included, so old entries still show their project name. */
    public function index(): AnonymousResourceCollection
    {
        return ProjectResource::collection(Project::with('client:id,name')->orderBy('name')->get());
    }
}

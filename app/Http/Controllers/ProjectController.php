<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Profile;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\BillingCycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        $status = array_key_exists((string) $request->query('status'), Project::STATUSES) ? $request->query('status') : 'active';

        $projects = Project::with('client:id,name')
            ->where('status', $status)
            ->withSum(['timeEntries as month_seconds' => fn ($q) => $q->where('started_at', '>=', now()->startOfMonth())], 'duration_seconds')
            ->withSum(['timeEntries as unbilled_seconds' => fn ($q) => $q->unbilled()], 'duration_seconds')
            ->withSum('timeEntries as total_seconds', 'duration_seconds')
            ->when(trim((string) $request->query('q')), function ($q, $s) {
                $like = '%'.addcslashes(mb_substr($s, 0, 100), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)));
            })
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('projects.index', [
            'projects' => $projects,
            'status' => $status,
            'counts' => Project::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function create(Request $request)
    {
        $project = new Project([
            'client_id' => $request->integer('client_id') ?: $request->integer('client') ?: null,
            'billing_type' => $request->query('billing_type', Project::BILLING_HOURLY),
            'billable' => true,
            'status' => 'active',
            'rounding_minutes' => 0,
            'billing_cycle_day' => 1,
        ]);

        return $this->form($project);
    }

    public function store(Request $request)
    {
        $project = Project::create($this->validated($request));

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'project' => $project->load('client:id,name'),
                'message' => 'Project created successfully.',
            ]);
        }

        return redirect()->route('projects.show', $project)->with('success', 'Project created. Track time against it from the desktop timer or the Time page.');
    }

    public function show(Project $project)
    {
        $project->load('client', 'profile');
        $entries = $project->timeEntries()->with('invoice:id,number')->latest('started_at')->paginate(25);
        $unbilled = $project->timeEntries()->unbilled();
        $totals = [
            'total' => (int) $project->timeEntries()->sum('duration_seconds'),
            'month' => (int) $project->timeEntries()->where('started_at', '>=', now()->startOfMonth())->sum('duration_seconds'),
            'unbilled' => (int) (clone $unbilled)->sum('duration_seconds'),
            'unbilled_count' => (clone $unbilled)->count(),
            'billed' => (int) $project->timeEntries()->whereNotNull('invoice_id')->sum('duration_seconds'),
        ];

        return view('projects.show', compact('project', 'entries', 'totals'));
    }

    public function edit(Project $project)
    {
        return $this->form($project);
    }

    public function update(Request $request, Project $project)
    {
        $project->update($this->validated($request, $project));

        return redirect()->route('projects.show', $project)->with('success', 'Project updated.');
    }

    public function destroy(Project $project)
    {
        if (TimeEntry::withTrashed()->where('project_id', $project->id)->exists()) {
            return back()->with('error', 'This project has tracked time and cannot be deleted. Archive it instead.');
        }
        $project->delete();

        return redirect()->route('projects.index')->with('success', 'Project deleted.');
    }

    private function form(Project $project)
    {
        $clients = Client::orderBy('name')->get(['id', 'name']);
        if ($clients->isEmpty()) {
            return redirect()->route('clients.create')->with('error', 'Add a client first. Every project belongs to a client.');
        }

        return view('projects.form', [
            'project' => $project,
            'clients' => $clients,
            'profiles' => Profile::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'profile_id' => ['nullable', 'integer', 'exists:profiles,id'],
            'name' => ['required', 'string', 'max:255',
                Rule::unique('projects')->where(fn ($q) => $q->where('client_id', $request->integer('client_id')))->ignore($project?->id)],
            'code' => ['nullable', 'string', 'max:30'],
            'billing_type' => ['required', 'string', Rule::in(array_keys(Project::BILLING_TYPES))],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'hourly_rate_overtime' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'monthly_hours' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'monthly_fee' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'fixed_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'billable' => ['boolean'],
            'rounding_minutes' => ['nullable', 'integer', Rule::in(array_keys(Project::ROUNDING))],
            'billing_cycle_day' => ['nullable', 'integer', 'between:1,'.BillingCycle::MAX_DAY],
            'budget_hours' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'description' => ['nullable', 'string', 'max:3000'],
        ], [
            'name.unique' => 'This client already has a project with this name.',
        ]);

        $data['billable'] = $request->boolean('billable');
        $data['rounding_minutes'] = (int) ($request->input('rounding_minutes', 0));
        $data['billing_cycle_day'] = (int) ($data['billing_cycle_day'] ?? 1);
        $data['hourly_rate'] = (float) ($request->input('hourly_rate', $request->input('hourly_rate_overtime', 0)));
        unset($data['hourly_rate_overtime']);
        $data['monthly_hours'] = ! empty($data['monthly_hours']) ? (float) $data['monthly_hours'] : null;
        $data['monthly_fee'] = ! empty($data['monthly_fee']) ? (float) $data['monthly_fee'] : null;
        $data['fixed_cost'] = ! empty($data['fixed_cost']) ? (float) $data['fixed_cost'] : null;
        $data['budget_hours'] = ! empty($data['budget_hours']) ? (float) $data['budget_hours'] : null;

        return $data;
    }
}

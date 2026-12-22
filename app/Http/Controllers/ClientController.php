<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\IndianStates;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        $clients = Client::withCount(['invoices' => fn ($q) => $q->withoutConvertedProformas()])
            ->withSum(['invoices as billed' => fn ($q) => $q->billable()], 'total')
            ->when(trim((string) $request->query('q')), function ($q, $s) {
                $like = '%'.addcslashes(mb_substr($s, 0, 100), '%_\\').'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('gstin', 'like', $like)
                    ->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('clients.index', compact('clients'));
    }

    public function create()
    {
        return view('clients.form', ['client' => new Client(['country' => 'India']), 'states' => IndianStates::names()]);
    }

    public function store(Request $request)
    {
        $client = Client::create($this->validated($request));

        if ($request->expectsJson()) {
            return response()->json($client);
        }

        return redirect()->route('clients.index')->with('success', 'Client created.');
    }

    public function show(Client $client)
    {
        $invoices = $client->invoices()->with('profile', 'proforma')->withoutConvertedProformas()->latest('invoice_date')->paginate(20);
        $projects = $client->projects()->withSum('timeEntries as total_seconds', 'duration_seconds')->latest()->get();

        return view('clients.show', compact('client', 'invoices', 'projects'));
    }

    public function edit(Client $client)
    {
        return view('clients.form', ['client' => $client, 'states' => IndianStates::names()]);
    }

    public function update(Request $request, Client $client)
    {
        $client->update($this->validated($request));

        return redirect()->route('clients.index')->with('success', 'Client updated.');
    }

    public function destroy(Client $client)
    {
        if ($client->invoices()->exists()) {
            return back()->with('error', 'This client has invoices and cannot be deleted.');
        }
        if ($client->projects()->exists()) {
            return back()->with('error', 'This client has projects and cannot be deleted. Archive the projects instead.');
        }
        $client->delete();

        return redirect()->route('clients.index')->with('success', 'Client deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'state' => ['nullable', 'string', Rule::in(IndianStates::names())],
            'country' => ['nullable', 'string', 'max:100'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Za-z0-9]{13}$/'],
            'pan' => ['nullable', 'string', 'max:15', 'alpha_num'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-\s\/,.]*$/'],
        ]);

        $data['gstin'] = isset($data['gstin']) ? strtoupper($data['gstin']) : null;
        $data['pan'] = isset($data['pan']) ? strtoupper($data['pan']) : null;
        $data['country'] = $data['country'] ?? 'India';
        if (empty($data['state']) && $data['gstin']) {
            $data['state'] = IndianStates::fromGstin($data['gstin']);
        }

        return $data;
    }
}

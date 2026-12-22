<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InvoiceController as WebInvoiceController;
use App\Http\Resources\InvoiceResource;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    /** Statuses the desktop app can send. "overdue" is not stored: it is a sent invoice past its due date. */
    private const API_STATUSES = ['draft', 'sent', 'paid', 'overdue', 'cancelled'];

    /** Validation messages shared by store and update. */
    private const MESSAGES = [
        'invoice_number.unique' => 'This invoice number is already used.',
        'client_name.required_without' => 'Enter the client name (or send client_id).',
    ];

    /**
     * Paginated list of invoices with search and status filters.
     * GET /api/v1/invoices?page=1&search=...&status=...
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Invoice::with('client:id,name')->latest('id');

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            $like = '%'.addcslashes(mb_substr(trim($search), 0, 100), '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('number', 'like', $like)
                    ->orWhereHas('client', fn ($clientQ) => $clientQ->where('name', 'like', $like));
            });
        }

        $status = $request->query('status');
        if ($status === 'overdue') {
            $query->billable()->whereIn('status', ['draft', 'sent'])->whereNotNull('due_date')->whereDate('due_date', '<', today());
        } elseif (is_string($status) && array_key_exists($status, Invoice::STATUSES)) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);

        return InvoiceResource::collection($query->paginate($perPage));
    }

    /**
     * Create a new invoice from the desktop client slide-over.
     * POST /api/v1/invoices
     *
     * Business: `profile_id`, or the first business when it is left out.
     * Client: `client_id`, or else `client_name` matched to an existing client (case and extra spaces ignored).
     * A name that matches no client is refused (422): clients are added on the website, with their address and GSTIN.
     */
    public function store(Request $request): JsonResponse
    {
        $firstProfile = Profile::orderBy('id')->first();
        if (! $firstProfile) {
            throw ValidationException::withMessages(['invoice_number' => 'Add a business on the website first.']);
        }
        // A bad profile_id fails its own rule below; the number check only needs a scope that matches nothing.
        $profileId = $request->filled('profile_id') ? $request->integer('profile_id') : $firstProfile->id;

        $validated = $request->validate([
            'profile_id' => ['nullable', 'integer', 'exists:profiles,id'],
            'invoice_number' => ['required', 'string', 'max:50',
                Rule::unique('invoices', 'number')->where('profile_id', $profileId)->where('type', 'invoice')],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'client_name' => ['nullable', 'required_without:client_id', 'string', 'max:255'],
            'total_amount' => ['required', 'numeric', 'min:0', 'max:'.WebInvoiceController::MAX_AMOUNT],
            'status' => ['nullable', 'string', Rule::in(self::API_STATUSES)],
            'due_date' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ], self::MESSAGES);

        $profile = isset($validated['profile_id']) ? Profile::findOrFail($validated['profile_id']) : $firstProfile;
        $client = $this->chosenClient($validated);
        $status = $this->storedStatus($validated['status'] ?? 'draft', 'sent');
        $total = round((float) $validated['total_amount'], 2);

        $invoice = Invoice::create([
            'profile_id' => $profile->id,
            'client_id' => $client->id,
            'number' => trim($validated['invoice_number']),
            'type' => 'invoice',
            'title' => Invoice::TITLES['invoice'],
            'template' => $profile->default_template ?: 'modern',
            'notes' => $profile->default_notes,
            'terms' => $profile->default_terms,
            'bank_details' => $profile->bank_details,
            'seller' => $profile->snapshot(),
            'buyer' => $client->snapshot(),
            'status' => $status,
            'paid_at' => $status === 'paid' ? today() : null,
            'invoice_date' => today(),
            'due_date' => $validated['due_date'] ?? now()->addDays(15)->toDateString(),
            'subtotal' => $total,
            'total' => $total,
        ]);

        return (new InvoiceResource($invoice->load('client')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update an invoice.
     * PUT /api/v1/invoices/{invoice}
     *
     * The client follows the same rules as store (`client_id`, else an existing name); the business cannot change here.
     */
    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'invoice_number' => ['sometimes', 'string', 'max:50',
                Rule::unique('invoices', 'number')->where('profile_id', $invoice->profile_id)->where('type', $invoice->type)->ignore($invoice->id)],
            'client_id' => ['sometimes', 'integer', 'exists:clients,id'],
            'client_name' => ['sometimes', 'string', 'max:255'],
            'total_amount' => ['sometimes', 'numeric', 'min:0', 'max:'.WebInvoiceController::MAX_AMOUNT],
            'status' => ['sometimes', 'string', Rule::in(self::API_STATUSES)],
            'due_date' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ], self::MESSAGES);

        // An invoice with line items gets its total from them (and its GST). Changing it here would break that.
        if (isset($validated['total_amount']) && round((float) $validated['total_amount'], 2) !== round($invoice->total, 2) && $invoice->items()->exists()) {
            throw ValidationException::withMessages(['total_amount' => 'This invoice has line items. Change the amount on the website.']);
        }

        // The desktop app sends the client name on every save; only a real change touches the frozen buyer details.
        $client = $this->chosenClient($validated);
        if ($client && $client->id !== (int) $invoice->client_id) {
            // The client's state sets the place of supply and the CGST/SGST or IGST split, which only the website works out.
            if ($invoice->is_gst) {
                throw ValidationException::withMessages([
                    (isset($validated['client_id']) ? 'client_id' : 'client_name') => 'This is a GST invoice. Change its client on the website, so the place of supply and the tax are worked out again.',
                ]);
            }
            $invoice->client_id = $client->id;
            $invoice->buyer = $client->snapshot();
        }
        if (isset($validated['invoice_number'])) {
            $invoice->number = trim($validated['invoice_number']);
        }
        if (isset($validated['total_amount']) && ! $invoice->items()->exists()) {
            $invoice->total = $invoice->subtotal = round((float) $validated['total_amount'], 2);
        }
        if (isset($validated['status'])) {
            $invoice->status = $this->storedStatus($validated['status'], $invoice->status);
            $invoice->paid_at = $invoice->status === 'paid' ? ($invoice->paid_at ?? today()) : null;
        }
        if (array_key_exists('due_date', $validated)) {
            $invoice->due_date = $validated['due_date'];
        }

        $invoice->save();

        return (new InvoiceResource($invoice->load('client')))->response();
    }

    /**
     * The client the request names: `client_id` first, else an existing client matching `client_name`.
     * Null when neither was sent (an update that leaves the client alone).
     *
     * @param  array{client_id?: int|string|null, client_name?: string|null}  $validated
     *
     * @throws ValidationException when the name matches no client
     */
    private function chosenClient(array $validated): ?Client
    {
        if (isset($validated['client_id'])) {
            return Client::findOrFail($validated['client_id']);
        }
        if (! isset($validated['client_name'])) {
            return null;
        }

        return Client::findByName($validated['client_name'])
            ?? throw ValidationException::withMessages([
                'client_name' => 'No client named "'.trim($validated['client_name']).'". Check the spelling, or add the client on the website first.',
            ]);
    }

    /** "overdue" keeps an unpaid invoice as it is (draft or sent); anything else becomes "sent". */
    private function storedStatus(string $status, ?string $current): string
    {
        if ($status !== 'overdue') {
            return $status;
        }

        return in_array($current, ['draft', 'sent'], true) ? $current : 'sent';
    }
}

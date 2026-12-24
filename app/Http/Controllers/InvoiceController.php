<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use App\Support\DueDate;
use App\Support\Duration;
use App\Support\IndianStates;
use App\Support\InvoiceCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    /** The largest amount a DECIMAL(14,2) column holds. */
    public const MAX_AMOUNT = 999999999999.99;

    public function index(Request $request)
    {
        $query = $this->filteredQuery($request);

        $summary = [
            'count' => (clone $query)->count(),
            // Proforma amounts are quotes, not billing: keep them out of the totals.
            'total' => (clone $query)->where('type', '!=', 'proforma')->sum('total'),
            'tax' => (clone $query)->where('type', '!=', 'proforma')->sum(DB::raw('cgst_total + sgst_total + igst_total + cess_total')),
        ];

        $invoices = $query->with('client', 'profile', 'proforma')
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return view('invoices.index', [
            'invoices' => $invoices,
            'summary' => $summary,
            'profiles' => Profile::orderBy('name')->get(['id', 'name']),
            'clients' => Client::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request)
    {
        $query = $this->filteredQuery($request)->with('client', 'profile')->orderBy('invoice_date')->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 marker so Excel shows names and symbols correctly
            $put = fn (array $row) => fputcsv($out, array_map([self::class, 'csvCell'], $row));
            $put(['Number', 'Type', 'Date', 'Due Date', 'Business', 'Client', 'Client GSTIN', 'Place of Supply',
                'Taxable', 'CGST', 'SGST', 'IGST', 'Cess', 'Total', 'Status', 'Paid On']);
            foreach ($query->lazy(200) as $inv) {
                $put([
                    $inv->number, $inv->typeLabel(), $inv->invoice_date->format('d/m/Y'), $inv->due_date?->format('d/m/Y'),
                    $inv->profile->name, $inv->buyer['name'] ?? $inv->client->name, $inv->buyer['gstin'] ?? '',
                    $inv->place_of_supply, $inv->subtotal, $inv->cgst_total, $inv->sgst_total, $inv->igst_total,
                    $inv->cess_total, $inv->total, ucfirst($inv->status), $inv->paid_at?->format('d/m/Y'),
                ]);
            }
            fclose($out);
        }, 'invoices-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stops spreadsheet formula injection: text starting with = + - @ is prefixed with a quote. */
    public static function csvCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    public function create(Request $request)
    {
        $profiles = Profile::orderBy('name')->get();
        if ($profiles->isEmpty()) {
            return redirect()->route('businesses.create')->with('error', 'Create a business profile first.');
        }

        $invoice = new Invoice([
            'type' => 'invoice',
            'invoice_date' => today(),
            'due_date' => DueDate::from(today()),
            'status' => 'draft',
            'show_signature' => true,
        ]);
        $items = [['description' => '', 'qty' => 1, 'rate' => 0, 'gst_rate' => 0, 'cess_rate' => 0, 'hsn_sac' => '']];

        // Duplicate an existing invoice as a starting point.
        if ($request->filled('from') && $source = Invoice::with('items')->find($request->integer('from'))) {
            $invoice = $source->replicate(['number', 'status', 'paid_at', 'converted_from_id']);
            $invoice->invoice_date = today();
            $invoice->due_date = DueDate::from(today());
            $invoice->status = 'draft';
            $items = $source->items->toArray();
        } else {
            $profile = $profiles->firstWhere('id', $request->integer('profile_id')) ?? $profiles->first();
            $invoice->profile_id = $profile->id;
            $invoice->template = $profile->default_template;
            $invoice->notes = $profile->default_notes;
            $invoice->terms = $profile->default_terms;
            $invoice->bank_details = $profile->bank_details;
            $invoice->title = Invoice::TITLES['invoice'];
            $invoice->client_id = $request->integer('client') ?: null;
        }
        $invoice->number = $profiles->firstWhere('id', $invoice->profile_id)->suggestedNumber($invoice->invoice_date);

        return $this->form($invoice, $items, $profiles);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        try {
            $invoice = DB::transaction(function () use ($data) {
                $profile = Profile::lockForUpdate()->findOrFail($data['profile_id']);
                $invoice = new Invoice;
                $items = $this->fill($invoice, $data, $profile);
                $invoice->save();
                $invoice->items()->createMany($items);

                // Advance the counter when the auto-suggested number was used.
                if ($data['number'] === $profile->suggestedNumber($invoice->invoice_date)) {
                    $profile->increment('next_number');
                }

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Two saves raced for the same number. Nothing was stored.
            return back()->withInput()->withErrors(['number' => 'This invoice number was just used. Pick the next number and save again.']);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', $invoice->typeLabel().' '.$invoice->number.' created.');
    }

    public function show(Invoice $invoice)
    {
        // A proforma and the invoice made from it are shown together as tabs.
        $group = $invoice->group()->each->load('client', 'profile');

        return view('invoices.show', compact('invoice', 'group'));
    }

    public function edit(Invoice $invoice)
    {
        return $this->form($invoice, $invoice->items->toArray(), Profile::orderBy('name')->get());
    }

    public function update(Request $request, Invoice $invoice)
    {
        $data = $this->validated($request, $invoice);

        try {
            DB::transaction(function () use ($invoice, $data) {
                $items = $this->fill($invoice, $data, Profile::findOrFail($data['profile_id']));
                $invoice->save();
                $invoice->items()->delete();
                $invoice->items()->createMany($items);
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['number' => 'This invoice number is already used for this business and type.']);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', $invoice->typeLabel().' '.$invoice->number.' updated.');
    }

    public function destroy(Invoice $invoice)
    {
        $label = $invoice->typeLabel().' '.$invoice->number;
        $invoice->delete();

        return redirect()->route('invoices.index')->with('success', $label.' deleted.');
    }

    public function status(Request $request, Invoice $invoice)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Invoice::STATUSES))],
            'paid_at' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ]);
        $invoice->status = $data['status'];
        $invoice->paid_at = $data['status'] === 'paid' ? ($data['paid_at'] ?? today()) : null;
        $invoice->save();

        return back()->with('success', 'Status changed to '.Invoice::STATUSES[$data['status']].'.');
    }

    /** Proforma -> final invoice, keeping the same number (as in the sample PDFs). */
    public function convert(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->type === 'proforma', 404);

        $data = $request->validate([
            'po_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
        ]);

        [$new, $existed] = $invoice->convertToFinal($data['po_number'] ?? null, $data['invoice_date'] ?? null);

        if ($existed) {
            return redirect()->route('invoices.show', $new)->with('error', 'This proforma was already converted.');
        }

        return redirect()->route('invoices.show', $new)->with('success', 'Converted to '.$new->typeLabel().' '.$new->number
            .', due '.$new->due_date->format('D, d M Y').'. Mark it as Sent once you have shared it.');
    }

    public function preview(Invoice $invoice)
    {
        return view($this->templateView($invoice), $this->renderData($invoice, false));
    }

    public function pdf(Request $request, Invoice $invoice)
    {
        $pdf = Pdf::loadView($this->templateView($invoice), $this->renderData($invoice, true))
            ->setPaper('a4')
            ->setOption([
                'defaultFont' => 'NotoSans',
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isJavascriptEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'chroot' => public_path(),
                'dpi' => 96,
                'isFontSubsettingEnabled' => true,
                'fontHeightRatio' => 0.75,
            ]);

        return $request->boolean('inline') ? $pdf->stream($invoice->fileName()) : $pdf->download($invoice->fileName());
    }

    /** JSON helper for the form: suggested number for a business + date. */
    public function nextNumber(Request $request)
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer'],
            'date' => ['nullable', 'date'],
        ]);
        $profile = Profile::findOrFail($data['profile_id']);

        return response()->json(['number' => $profile->suggestedNumber($data['date'] ?? null)]);
    }

    // ---------------------------------------------------------------------

    private function filteredQuery(Request $request)
    {
        // Every filter value is checked before it reaches the query; unknown values are ignored.
        // Array values (?type[]=x) are dropped so neither the query nor the view sees them.
        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        $search = trim((string) $request->query('q'));
        $type = array_key_exists((string) $request->query('type'), Invoice::TYPES) ? $request->query('type') : null;
        $status = in_array($request->query('status'), [...array_keys(Invoice::STATUSES), 'overdue', 'unpaid'], true) ? $request->query('status') : null;
        $date = function ($v) {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('!Y-m-d', $v)->toDateString();
            } catch (\Throwable) {
                return null;
            }
        };

        return Invoice::query()
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'like', $like)
                    ->orWhere('po_number', 'like', $like)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)));
            })
            ->when($request->integer('profile_id'), fn ($q, $v) => $q->where('profile_id', $v))
            ->when($request->integer('client_id'), fn ($q, $v) => $q->where('client_id', $v))
            ->when($type, fn ($q, $v) => $q->where('type', $v))
            // one row per deal: a converted proforma lives inside its invoice
            ->when($type !== 'proforma', fn ($q) => $q->withoutConvertedProformas())
            ->when($status, function ($q, $v) {
                match ($v) {
                    'overdue' => $q->billable()->whereIn('status', ['draft', 'sent'])
                        ->whereNotNull('due_date')->whereDate('due_date', '<', today()),
                    'unpaid' => $q->billable()->whereIn('status', ['draft', 'sent']),
                    default => $q->where('status', $v),
                };
            })
            ->when($date($request->query('from')), fn ($q, $v) => $q->whereDate('invoice_date', '>=', $v))
            ->when($date($request->query('to')), fn ($q, $v) => $q->whereDate('invoice_date', '<=', $v));
    }

    private function templateView(Invoice $invoice): string
    {
        return 'invoices.templates.'.(array_key_exists($invoice->template, Invoice::TEMPLATES) ? $invoice->template : 'modern');
    }

    private function form(Invoice $invoice, array $items, $profiles)
    {
        return view('invoices.form', [
            'invoice' => $invoice,
            'billedClock' => $invoice->exists ? $this->billedClock($invoice) : null,
            'items' => old('items', $items),
            'profiles' => $profiles,
            'clients' => Client::orderBy('name')->get(),
            'states' => IndianStates::names(),
        ]);
    }

    /** Show the tracked minutes while the quantity is unchanged, even with sub-minute logs. */
    private function billedClock(Invoice $invoice): ?string
    {
        if ($invoice->items->count() !== 1 || $invoice->items->first()->unit !== 'hrs') {
            return null;
        }

        $qty = $invoice->items->first()->qty;
        $seconds = (int) $invoice->timeEntries()->sum('duration_seconds');

        return Duration::clock($qty === Duration::hours($seconds) ? $seconds : (int) round($qty * 60) * 60);
    }

    private function renderData(Invoice $invoice, bool $forPdf): array
    {
        $invoice->loadMissing('items', 'profile', 'client');
        $fontBase = $forPdf ? str_replace('\\', '/', public_path('fonts')) : asset('fonts');

        return [
            'invoice' => $invoice,
            'billedClock' => $this->billedClock($invoice),
            'seller' => $invoice->seller ?? $invoice->profile->snapshot(),
            'buyer' => $invoice->buyer ?? $invoice->client->snapshot(),
            'logo' => Profile::dataUri($invoice->profile->logo_path),
            'signature' => $invoice->show_signature ? Profile::dataUri($invoice->profile->signature_path) : null,
            'fontBase' => $fontBase,
            'forPdf' => $forPdf,
        ];
    }

    private function validated(Request $request, ?Invoice $invoice = null): array
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer', 'exists:profiles,id'],
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'type' => ['required', Rule::in(array_keys(Invoice::TYPES))],
            'title' => ['required', 'string', 'max:100'],
            'template' => ['required', Rule::in(array_keys(Invoice::TEMPLATES))],
            'number' => ['required', 'string', 'max:50',
                Rule::unique('invoices')->where(fn ($q) => $q->where('profile_id', $request->integer('profile_id'))->where('type', (string) $request->input('type')))
                    ->ignore($invoice?->id)],
            'invoice_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date', 'before:2100-01-01'],
            'po_number' => ['nullable', 'string', 'max:100'],
            'is_gst' => ['boolean'],
            'place_of_supply' => ['nullable', 'string', Rule::in(IndianStates::names())],
            'round_off_enabled' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'terms' => ['nullable', 'string', 'max:3000'],
            'bank_details' => ['nullable', 'string', 'max:3000'],
            'remarks' => ['nullable', 'string', 'max:3000'],
            'show_signature' => ['boolean'],
            'status' => ['required', Rule::in(array_keys(Invoice::STATUSES))],
            'paid_at' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.description' => ['required', 'string', 'max:2000'],
            'items.*.hsn_sac' => ['nullable', 'string', 'max:20'],
            'items.*.qty' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.rate' => ['required', 'numeric', 'min:-999999999999', 'max:999999999999'],
            'items.*.gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.cess_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'number.unique' => 'This invoice number is already used for this business and type.',
            'items.*.description.required' => 'Every item needs a description.',
            'items.max' => 'An invoice can have at most 200 items.',
        ]);

        $data['is_gst'] = $request->boolean('is_gst');
        $data['show_signature'] = $request->boolean('show_signature');
        $data['number'] = trim($data['number']);

        // Every amount must fit its DECIMAL(14,2) column, and an invoice cannot total below zero.
        $calc = InvoiceCalculator::calculate($data['items'], $data['is_gst'], null, null, $request->boolean('round_off_enabled'));
        $amounts = [...array_column($calc['items'], 'amount'), ...array_column($calc['items'], 'total'), ...array_filter($calc['totals'], 'is_numeric')];
        if (max(array_map('abs', $amounts)) > self::MAX_AMOUNT) {
            throw ValidationException::withMessages(['items' => 'Amounts must be less than ₹1,00,000 crore. Check the quantities and rates.']);
        }
        if ($calc['totals']['total'] < 0) {
            throw ValidationException::withMessages(['items' => 'The invoice total cannot be below zero. Make the discount smaller.']);
        }

        return $data;
    }

    /** Fills invoice fields + totals and returns the calculated item rows. */
    private function fill(Invoice $invoice, array $data, Profile $profile): array
    {
        $client = Client::findOrFail($data['client_id']);
        $place = $data['is_gst'] ? (($data['place_of_supply'] ?? null) ?: $client->state) : null;

        $calc = InvoiceCalculator::calculate($data['items'], $data['is_gst'], $profile->state, $place, $data['round_off_enabled'] ?? false);

        $invoice->fill(collect($data)->except(['items', 'round_off_enabled'])->all());
        $invoice->place_of_supply = $place;
        $invoice->fill($calc['totals']);
        $invoice->paid_at = $data['status'] === 'paid' ? ($data['paid_at'] ?? $invoice->paid_at ?? today()) : null;
        $invoice->seller = $profile->snapshot();
        $invoice->buyer = $client->snapshot();

        return $calc['items'];
    }
}

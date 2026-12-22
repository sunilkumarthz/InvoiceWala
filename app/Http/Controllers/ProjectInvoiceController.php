<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Profile;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\BillingCycle;
use App\Support\DueDate;
use App\Support\Duration;
use App\Support\InvoiceCalculator;
use App\Support\TimeInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bills a project's unbilled time: creates a draft invoice with hours × rate lines
 * and marks the time entries as billed, so they never show up on a later bill.
 *
 * The page opens on the billing cycle that holds the oldest unbilled time, so after each
 * invoice it moves on to the next cycle. The hours of each line can be changed before saving.
 */
class ProjectInvoiceController extends Controller
{
    public function create(Request $request, Project $project)
    {
        $project->load('client', 'profile');
        $profiles = Profile::orderBy('name')->get();
        if ($profiles->isEmpty()) {
            return redirect()->route('businesses.create')->with('error', 'Create a business profile first.');
        }

        $request->query->replace(array_filter($request->query->all(), 'is_scalar'));
        $profile = $profiles->firstWhere('id', $request->integer('profile_id'))
            ?? $profiles->firstWhere('id', $project->profile_id) ?? $profiles->first();
        $firstUnbilled = $project->timeEntries()->unbilled()->min('started_at');
        $cycleDay = BillingCycle::day($request->integer('cycle_day') ?: ($project->billing_cycle_day ?: 1));
        $defaultCycle = BillingCycle::containing($cycleDay, $firstUnbilled ? Carbon::parse($firstUnbilled) : null);
        $from = $this->date($request->query('from')) ?? $defaultCycle->start->toDateString();
        $to = $this->date($request->query('to')) ?? $defaultCycle->end->toDateString();
        if ($to < $from) {
            $to = $from;
        }
        $options = [
            'profile_id' => $profile->id,
            'cycle_day' => $cycleDay,
            'from' => $from,
            'to' => $to,
            'grouping' => array_key_exists((string) $request->query('grouping'), TimeInvoice::GROUPING) ? $request->query('grouping') : 'task',
            'rate' => is_numeric($request->query('rate')) ? max(0, (float) $request->query('rate')) : $project->hourly_rate,
            'is_gst' => $request->has('rate') ? $request->boolean('is_gst') : filled($profile->gstin),
            'gst_rate' => is_numeric($request->query('gst_rate')) ? min(100, max(0, (float) $request->query('gst_rate'))) : 18,
            'hsn_sac' => mb_substr(trim((string) $request->query('hsn_sac')), 0, 20),
            'invoice_date' => $this->date($request->query('invoice_date')) ?? today()->toDateString(),
        ];

        $entries = $this->unbilledEntries($project, $options['from'], $options['to'])->get();
        $lines = TimeInvoice::lines($project, $entries, $options['grouping'], $options['rate'], $options['hsn_sac'], $options['is_gst'] ? $options['gst_rate'] : 0);
        $calc = InvoiceCalculator::calculate($lines, $options['is_gst'], $profile->state, $project->client->state);
        $cycle = BillingCycle::containing($cycleDay, $from);

        return view('projects.invoice', [
            'project' => $project,
            'profiles' => $profiles,
            'options' => $options,
            'entries' => $entries,
            'lines' => $lines,
            'totals' => $calc['totals'],
            'seconds' => array_sum(array_column($lines, 'seconds')),
            'fingerprint' => TimeInvoice::fingerprint($entries),
            'cycle' => $cycle,
            'cycleLinks' => [
                'previous' => $this->cycleUrl($project, $options, $cycle->previous()),
                'current' => $this->cycleUrl($project, $options, BillingCycle::containing($cycleDay)),
                'next' => $this->cycleUrl($project, $options, $cycle->next()),
                'oldest' => $firstUnbilled && Carbon::parse($firstUnbilled)->toDateString() < $from
                    ? $this->cycleUrl($project, $options, $defaultCycle) : null,
            ],
            'isWholeCycle' => $cycle->matches($from, $to),
            'outsideRange' => $project->timeEntries()->unbilled()->count() - $entries->count(),
        ]);
    }

    public function store(Request $request, Project $project)
    {
        $data = $request->validate([
            'profile_id' => ['required', 'integer', 'exists:profiles,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'grouping' => ['required', Rule::in(array_keys(TimeInvoice::GROUPING))],
            'rate' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'is_gst' => ['boolean'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'hsn_sac' => ['nullable', 'string', 'max:20'],
            'invoice_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'hours' => ['nullable', 'array', 'max:2000'],
            'hours.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'fingerprint' => ['nullable', 'string', 'size:64'],
        ], [
            'hours.*.numeric' => 'Hours must be a number, for example 12.5.',
            'hours.*.min' => 'Hours cannot be negative.',
            'hours.*.max' => 'Hours cannot be more than 99999.',
        ]);
        $isGst = $request->boolean('is_gst');

        $result = DB::transaction(function () use ($project, $data, $isGst): Invoice|string {
            $project->load('client');
            $profile = Profile::lockForUpdate()->findOrFail($data['profile_id']);
            $entries = $this->unbilledEntries($project, $data['from'], $data['to'])->lockForUpdate()->get();
            if ($entries->isEmpty()) {
                return 'There is no unbilled time for this project between those dates.';
            }
            // The page showed other time than there is now (a sync arrived, or a second tab billed it).
            if (filled($data['fingerprint'] ?? null) && ! hash_equals(TimeInvoice::fingerprint($entries), $data['fingerprint'])) {
                return 'The tracked time for these dates changed after this page was opened. Check the lines again, then create the invoice.';
            }

            $date = Carbon::createFromFormat('!Y-m-d', $data['invoice_date']);
            $lines = TimeInvoice::lines($project, $entries, $data['grouping'], (float) $data['rate'], $data['hsn_sac'] ?? null, $isGst ? (float) ($data['gst_rate'] ?? 0) : 0);
            $lines = TimeInvoice::withHours($lines, $data['hours'] ?? []);
            $place = $isGst ? $project->client->state : null;
            $calc = InvoiceCalculator::calculate($lines, $isGst, $profile->state, $place);
            $type = $isGst ? 'tax_invoice' : 'invoice';

            $invoice = new Invoice(array_merge($calc['totals'], [
                'profile_id' => $profile->id,
                'client_id' => $project->client_id,
                'type' => $type,
                'title' => Invoice::TITLES[$type],
                'template' => $profile->default_template,
                'number' => $this->freeNumber($profile, $type, $date),
                'invoice_date' => $date,
                'due_date' => DueDate::from($date),
                'is_gst' => $isGst,
                'place_of_supply' => $place,
                'notes' => $profile->default_notes,
                'terms' => $profile->default_terms,
                'bank_details' => $profile->bank_details,
                'remarks' => $this->remarks($project, $entries, $lines, $data['from'], $data['to']),
                'show_signature' => true,
                'seller' => $profile->snapshot(),
                'buyer' => $project->client->snapshot(),
                'status' => 'draft',
            ]));
            $invoice->save();
            $invoice->items()->createMany($calc['items']);
            $profile->increment('next_number');

            TimeEntry::whereKey($entries->modelKeys())->whereNull('invoice_id')->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });

        if (is_string($result)) {
            // Typed hours are not refilled: they belonged to the lines as they were before the change.
            return back()->withInput($request->except('hours'))->with('error', $result);
        }
        $invoice = $result;

        return redirect()->route('invoices.show', $invoice)->with('success', 'Draft '.$invoice->typeLabel().' '.$invoice->number
            .' created from '.Duration::clock($invoice->timeEntries()->sum('duration_seconds')).' h of time. Review it, then mark it as Sent.');
    }

    // ---------------------------------------------------------------------

    private function unbilledEntries(Project $project, string $from, string $to)
    {
        return $project->timeEntries()->unbilled()
            ->startedBetween(Carbon::parse($from)->startOfDay(), Carbon::parse($to)->addDay()->startOfDay())
            ->orderBy('started_at');
    }

    /** The profile's next suggested number, skipping any number that is already taken. */
    private function freeNumber(Profile $profile, string $type, Carbon $date): string
    {
        for ($i = 0; $i < 100; $i++) {
            $number = $profile->suggestedNumber($date);
            if (! Invoice::where('profile_id', $profile->id)->where('type', $type)->where('number', $number)->exists()) {
                return $number;
            }
            $profile->increment('next_number');
        }

        abort(409, 'Could not find a free invoice number. Check the number format of '.$profile->name.'.');
    }

    /**
     * @param  Collection<int, TimeEntry>  $entries
     * @param  list<array<string, mixed>>  $lines
     */
    private function remarks(Project $project, Collection $entries, array $lines, string $from, string $to): string
    {
        $tracked = round(array_sum(array_map(fn (array $line) => Duration::hours($line['seconds']), $lines)), 2);
        $billed = round(array_sum(array_column($lines, 'qty')), 2);
        $adjusted = abs($tracked - $billed) >= 0.005 ? ', billed as '.number_format($billed, 2).' h' : '';

        return 'Created from '.$entries->count().' time '.str('entry')->plural($entries->count()).' ('.Duration::clock((int) $entries->sum('duration_seconds')).' h tracked'.$adjusted.') on project '
            .$project->name.' for '.Carbon::parse($from)->format('d M Y').' to '.Carbon::parse($to)->format('d M Y').'.';
    }

    /** Link to this page for another billing cycle, keeping every other option. */
    private function cycleUrl(Project $project, array $options, BillingCycle $cycle): string
    {
        return route('projects.invoice', array_merge($options, [
            'project' => $project,
            'from' => $cycle->start->toDateString(),
            'to' => $cycle->end->toDateString(),
            'is_gst' => $options['is_gst'] ? 1 : 0,
        ]));
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}

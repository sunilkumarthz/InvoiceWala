<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectInvoiceRequest;
use App\Models\Invoice;
use App\Models\Profile;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\BillingCycle;
use App\Support\DueDate;
use App\Support\Duration;
use App\Support\InvoiceCalculator;
use App\Support\TimeInvoice;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Bills a project's unbilled time: creates a draft invoice with hours × rate lines
 * and marks the time entries as billed, so they never show up on a later bill.
 *
 * The page opens on the billing cycle that holds the oldest unbilled time, so after each
 * invoice it moves on to the next cycle. The hours of each line can be changed before saving.
 */
class ProjectInvoiceController extends Controller
{
    public function create(Request $request, Project $project): View|RedirectResponse
    {
        $project->load('client', 'profile');
        $profiles = Profile::orderBy('name')->get();
        if ($profiles->isEmpty()) {
            return redirect()->route('businesses.create')->with('error', 'Create a business profile first.');
        }

        $selection = $request->old('entry_ids', $request->query('entry_ids'));
        $hasSelection = $project->isHourly() && ($selection !== null || $request->query->has('entry_ids'));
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
        $grouping = (string) $request->query('grouping');
        $options = [
            'profile_id' => $profile->id,
            'cycle_day' => $cycleDay,
            'from' => $from,
            'to' => $to,
            'grouping' => $project->isHourly() ? 'project' : (isset(TimeInvoice::GROUPING[$grouping]) ? $grouping : 'task'),
            'rate' => is_numeric($request->query('rate')) ? max(0, (float) $request->query('rate')) : $project->hourly_rate,
            'is_gst' => $request->has('rate') ? $request->boolean('is_gst') : filled($profile->gstin),
            'gst_rate' => is_numeric($request->query('gst_rate')) ? min(100, max(0, (float) $request->query('gst_rate'))) : 18,
            'hsn_sac' => mb_substr(trim((string) $request->query('hsn_sac')), 0, 20),
            'invoice_date' => $this->date($request->query('invoice_date')) ?? today()->toDateString(),
        ];

        $range = $this->entriesInRange($project, $from, $to);
        $logs = $project->isHourly() ? $range->with('invoice:id,number')->get() : null;
        $available = $logs !== null ? $logs->filter->canBeBilled()->values() : $range->unbilled()->get();
        $entries = $available;
        $selectionChanged = false;
        if ($hasSelection) {
            $ids = explode(',', is_string($selection) ? $selection : '');
            $entries = $available->only($ids);
            $selectionChanged = $entries->count() !== count($ids);
            $options['entry_ids'] = $entries->implode('id', ',');
        }

        $lines = $this->invoiceLines($project, $entries, $options);
        $calc = InvoiceCalculator::calculate($lines, $options['is_gst'], $profile->state, $project->client->state);
        $totals = $calc['totals'];
        $totals['tax_total'] = $totals['cgst_total'] + $totals['sgst_total'] + $totals['igst_total'];
        $cycle = BillingCycle::containing($cycleDay, $from);

        return view('projects.invoice', [
            'project' => $project,
            'profiles' => $profiles,
            'options' => $options,
            'logs' => $logs,
            'selectionChanged' => $selectionChanged,
            'availableCount' => $available->count(),
            'entries' => $entries,
            'lines' => $lines,
            'totals' => $totals,
            'seconds' => array_sum(array_column($lines, 'seconds')),
            'fingerprint' => TimeInvoice::fingerprint($available),
            'cycle' => $cycle,
            'cycleLinks' => [
                'previous' => $this->cycleUrl($project, $options, $cycle->previous()),
                'current' => $this->cycleUrl($project, $options, BillingCycle::containing($cycleDay)),
                'next' => $this->cycleUrl($project, $options, $cycle->next()),
                'oldest' => $firstUnbilled && Carbon::parse($firstUnbilled)->toDateString() < $from
                    ? $this->cycleUrl($project, $options, $defaultCycle) : null,
            ],
            'isWholeCycle' => $cycle->matches($from, $to),
            'outsideRange' => $project->timeEntries()->unbilled()->count() - $available->count(),
        ]);
    }

    public function store(StoreProjectInvoiceRequest $request, Project $project): RedirectResponse
    {
        $data = $request->validated();
        $isGst = $request->boolean('is_gst');

        $result = DB::transaction(function () use ($project, $data, $isGst): Invoice|string {
            $project->load('client');
            $profile = Profile::lockForUpdate()->findOrFail($data['profile_id']);
            // Logs can be toggled without a page load. Verify the same pool the picker showed.
            $available = $this->entriesInRange($project, $data['from'], $data['to'])->unbilled()->lockForUpdate()->get();
            $ids = isset($data['entry_ids']) ? explode(',', $data['entry_ids']) : null;
            $entries = $ids === null ? $available : $available->only($ids);
            if ($ids !== null && $entries->count() !== count($ids)) {
                return 'Some selected logs are no longer available. Check the selection before billing.';
            }
            if ($entries->isEmpty()) {
                return 'There is no unbilled time for this project between those dates.';
            }
            // The page showed other time than there is now (a sync arrived, or a second tab billed it).
            if (filled($data['fingerprint'] ?? null) && ! hash_equals(TimeInvoice::fingerprint($available), $data['fingerprint'])) {
                return 'The tracked time for these dates changed after this page was opened. Check the lines again, then create the invoice.';
            }

            $date = Carbon::createFromFormat('!Y-m-d', $data['invoice_date']);
            $lines = $this->invoiceLines($project, $entries, $data);
            if ($project->isHourly()) {
                $edits = $data['durations'] ?? $data['hours'] ?? [];
                if (array_diff(array_keys($edits), [$lines[0]['key']])) {
                    return 'The billing format changed. Review the total hours before creating the invoice.';
                }
                $lines[0]['description'] = $data['description'] ?? $lines[0]['description'];
            }
            if (isset($data['hours'])) {
                $lines = TimeInvoice::withHours($lines, $data['hours']);
            }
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
                'remarks' => $this->remarks(
                    $project,
                    $entries,
                    $lines,
                    $ids === null ? $data['from'] : $entries->first()->started_at->toDateString(),
                    $ids === null ? $data['to'] : $entries->last()->started_at->toDateString(),
                ),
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
            return back()->withInput($request->except('hours', 'durations'))->with('error', $result);
        }
        $invoice = $result;

        return redirect()->route('invoices.show', $invoice)->with('success', 'Draft '.$invoice->typeLabel().' '.$invoice->number
            .' created from '.Duration::clock($invoice->timeEntries()->sum('duration_seconds')).' h of time. Review it, then mark it as Sent.');
    }

    // ---------------------------------------------------------------------

    private function entriesInRange(Project $project, string $from, string $to): HasMany
    {
        return $project->timeEntries()
            ->startedBetween(Carbon::parse($from)->startOfDay(), Carbon::parse($to)->addDay()->startOfDay())
            ->orderBy('started_at')->orderBy('id');
    }

    /** Use the same time conversion for the preview and the draft. */
    private function invoiceLines(Project $project, Collection $entries, array $options): array
    {
        return TimeInvoice::lines(
            $project,
            $entries,
            $project->isHourly() ? 'project' : $options['grouping'],
            (float) $options['rate'],
            $options['hsn_sac'] ?? null,
            ($options['is_gst'] ?? false) ? (float) ($options['gst_rate'] ?? 0) : 0,
            $options['durations'] ?? [],
        );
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
        $seconds = (int) $entries->sum('duration_seconds');
        $billSeconds = array_sum(array_column($lines, 'bill_seconds'));
        $billed = round(array_sum(array_column($lines, 'qty')), 2);
        $adjusted = $billSeconds !== $seconds ? ', billed as '.Duration::clock($billSeconds).' h' : '';
        if (abs(Duration::hours($billSeconds) - $billed) >= 0.005) {
            $adjusted = ', billed as '.number_format($billed, 2).' h';
        }

        return 'Created from '.$entries->count().' time '.str('entry')->plural($entries->count()).' ('.Duration::clock($seconds).' h tracked'.$adjusted.') on project '
            .$project->name.' for '.Carbon::parse($from)->format('d M Y').' to '.Carbon::parse($to)->format('d M Y').'.';
    }

    /** Link to this page for another billing cycle, keeping every other option. */
    private function cycleUrl(Project $project, array $options, BillingCycle $cycle): string
    {
        unset($options['entry_ids']);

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

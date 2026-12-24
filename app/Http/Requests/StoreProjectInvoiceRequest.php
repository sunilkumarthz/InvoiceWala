<?php

namespace App\Http\Requests;

use App\Support\Duration;
use App\Support\TimeInvoice;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'profile_id' => ['required', 'integer', 'exists:profiles,id'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'grouping' => ['required', Rule::in(array_keys(TimeInvoice::GROUPING))],
            'description' => ['sometimes', 'required', 'string', 'max:1990'],
            'entry_ids' => [
                'bail', 'sometimes', 'required', Rule::prohibitedIf(! $this->route('project')->isHourly()),
                'string', 'max:65535', 'regex:/\A[1-9]\d{0,18}(?:,[1-9]\d{0,18})*\z/',
            ],
            'rate' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'is_gst' => ['boolean'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'hsn_sac' => ['nullable', 'string', 'max:20'],
            'invoice_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'hours' => ['nullable', 'array', 'max:2000'],
            'hours.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'durations' => ['array', 'max:2000', 'prohibits:hours'],
            'durations.*' => ['bail', 'required', 'string', function (string $attribute, string $value, Closure $fail): void {
                $seconds = Duration::parseClock($value);
                if ($seconds === null || $seconds > 99999 * 3600) {
                    $fail('Enter hours and minutes up to 99999:00, for example 1:30.');
                }
            }],
            'fingerprint' => ['required_with:entry_ids', 'nullable', 'string', 'size:64'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'entry_ids.required' => 'Select at least one unbilled time entry.',
            'entry_ids.prohibited' => 'Only hourly projects support selecting individual time entries.',
            'entry_ids.regex' => 'Select valid time entries.',
            'durations.*.required' => 'Enter hours and minutes for each line, for example 1:30.',
            'hours.*.numeric' => 'Hours must be a number, for example 12.5.',
            'hours.*.min' => 'Hours cannot be negative.',
            'hours.*.max' => 'Hours cannot be more than 99999.',
        ];
    }
}

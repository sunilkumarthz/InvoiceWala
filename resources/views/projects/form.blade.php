@extends('layouts.app')
@section('title', $project->exists ? 'Edit Project' : 'New Project')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8" style="max-width: 780px;">
        <div class="card">
            <div class="card-header">{{ $project->exists ? 'Edit Project' : 'New Project' }}</div>
            <div class="card-body">
                <form method="POST" action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}">
                    @csrf
                    @if ($project->exists) @method('PUT') @endif

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label req" for="p-client">Client</label>
                            <select name="client_id" id="p-client" class="form-select @error('client_id') is-invalid @enderror" required>
                                <option value="">-- Select Client --</option>
                                @foreach ($clients as $c)
                                    <option value="{{ $c->id }}" {{ old('client_id', $project->client_id) == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                                @endforeach
                            </select>
                            @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="p-profile">Billing Business Profile</label>
                            <select name="profile_id" id="p-profile" class="form-select @error('profile_id') is-invalid @enderror">
                                <option value="">Default Profile</option>
                                @foreach ($profiles as $prof)
                                    <option value="{{ $prof->id }}" {{ old('profile_id', $project->profile_id) == $prof->id ? 'selected' : '' }}>{{ $prof->name }}</option>
                                @endforeach
                            </select>
                            @error('profile_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-8">
                            <label class="form-label req" for="p-name">Project Name</label>
                            <input type="text" name="name" id="p-name" value="{{ old('name', $project->name) }}" class="form-control @error('name') is-invalid @enderror" required maxlength="255">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="p-code">Project Code</label>
                            <input type="text" name="code" id="p-code" value="{{ old('code', $project->code) }}" class="form-control @error('code') is-invalid @enderror" placeholder="e.g. PRJ-01" maxlength="30">
                            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Billing Type Segmented Selector --}}
                    <div class="mb-4">
                        <label class="form-label req fw-semibold">Project Billing Type</label>
                        <div class="row g-2" id="billingTypeSelector">
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border cursor-pointer billing-card {{ old('billing_type', $project->billing_type ?? 'hourly') === 'hourly' ? 'border-primary bg-light' : '' }}" style="cursor: pointer;">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="radio" name="billing_type" value="hourly" class="form-check-input mt-0" {{ old('billing_type', $project->billing_type ?? 'hourly') === 'hourly' ? 'checked' : '' }} onchange="toggleBillingType(this.value)">
                                        <strong class="small">1. Hourly Billing</strong>
                                    </div>
                                    <div class="small text-muted" style="font-size: 0.78rem;">Bill every tracked hour at a fixed hourly rate.</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border cursor-pointer billing-card {{ old('billing_type', $project->billing_type) === 'monthly_hours' ? 'border-primary bg-light' : '' }}" style="cursor: pointer;">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="radio" name="billing_type" value="monthly_hours" class="form-check-input mt-0" {{ old('billing_type', $project->billing_type) === 'monthly_hours' ? 'checked' : '' }} onchange="toggleBillingType(this.value)">
                                        <strong class="small">2. Monthly Fixed Hours</strong>
                                    </div>
                                    <div class="small text-muted" style="font-size: 0.78rem;">Fixed monthly fee for set hours (e.g. 20h/mo) + overtime rate.</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card h-100 p-3 border cursor-pointer billing-card {{ old('billing_type', $project->billing_type) === 'fixed_cost' ? 'border-primary bg-light' : '' }}" style="cursor: pointer;">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <input type="radio" name="billing_type" value="fixed_cost" class="form-check-input mt-0" {{ old('billing_type', $project->billing_type) === 'fixed_cost' ? 'checked' : '' }} onchange="toggleBillingType(this.value)">
                                        <strong class="small">3. Fixed Cost</strong>
                                    </div>
                                    <div class="small text-muted" style="font-size: 0.78rem;">Total fixed project cost. Track time to measure profit & efficiency.</div>
                                </label>
                            </div>
                        </div>
                    </div>

                    {{-- Conditional Billing Inputs --}}
                    <div id="fields_hourly" class="billing-fields p-3 rounded mb-3 bg-light border">
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label req" for="p-rate">Hourly Rate (₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0" name="hourly_rate" id="p-rate" value="{{ old('hourly_rate', $project->hourly_rate ?? 0) }}" class="form-control @error('hourly_rate') is-invalid @enderror" placeholder="1500.00">
                                </div>
                                @error('hourly_rate')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    </div>

                    <div id="fields_monthly_hours" class="billing-fields p-3 rounded mb-3 bg-light border" style="display: none;">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label req" for="p-monthly-fee">Monthly Retainer Fee (₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0" name="monthly_fee" id="p-monthly-fee" value="{{ old('monthly_fee', $project->monthly_fee) }}" class="form-control" placeholder="30000.00">
                                </div>
                                <div class="form-text">Fixed monthly retainer amount</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label req" for="p-monthly-hours">Included Hours / Month</label>
                                <div class="input-group">
                                    <input type="number" step="0.5" min="0" name="monthly_hours" id="p-monthly-hours" value="{{ old('monthly_hours', $project->monthly_hours) }}" class="form-control" placeholder="20.0">
                                    <span class="input-group-text">hrs</span>
                                </div>
                                <div class="form-text">Hours included in the retainer</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="p-overtime-rate">Extra / Overtime Rate (₹/hr)</label>
                                <div class="input-group">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0" name="hourly_rate_overtime" id="p-overtime-rate" value="{{ old('hourly_rate', $project->hourly_rate) }}" class="form-control" placeholder="1500.00">
                                </div>
                                <div class="form-text">Billed for hours exceeding monthly quota</div>
                            </div>
                        </div>
                    </div>

                    <div id="fields_fixed_cost" class="billing-fields p-3 rounded mb-3 bg-light border" style="display: none;">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label req" for="p-fixed-cost">Total Fixed Project Cost (₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text">₹</span>
                                    <input type="number" step="0.01" min="0" name="fixed_cost" id="p-fixed-cost" value="{{ old('fixed_cost', $project->fixed_cost) }}" class="form-control" placeholder="150000.00">
                                </div>
                                <div class="form-text">Agreed total project budget/quote</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="p-budget-hours">Estimated Hours (Budget)</label>
                                <div class="input-group">
                                    <input type="number" step="0.5" min="0" name="budget_hours" id="p-budget-hours" value="{{ old('budget_hours', $project->budget_hours) }}" class="form-control" placeholder="80.0">
                                    <span class="input-group-text">hrs</span>
                                </div>
                                <div class="form-text">Tracked hours are compared against this budget</div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label req" for="p-status">Status</label>
                            <select name="status" id="p-status" class="form-select @error('status') is-invalid @enderror" required>
                                @foreach (\App\Models\Project::STATUSES as $k => $label)
                                    <option value="{{ $k }}" {{ old('status', $project->status ?? 'active') === $k ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="p-rounding">Billing Rounding</label>
                            <select name="rounding_minutes" id="p-rounding" class="form-select @error('rounding_minutes') is-invalid @enderror">
                                @foreach (\App\Models\Project::ROUNDING as $mins => $label)
                                    <option value="{{ $mins }}" {{ old('rounding_minutes', $project->rounding_minutes ?? 0) == $mins ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Round up time when billed</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="p-cycle">Billing Cycle Starts On</label>
                            <select name="billing_cycle_day" id="p-cycle" class="form-select @error('billing_cycle_day') is-invalid @enderror">
                                @foreach (\App\Support\BillingCycle::dayOptions() as $day => $label)
                                    <option value="{{ $day }}" {{ (int) old('billing_cycle_day', $project->billing_cycle_day ?? 1) === $day ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('billing_cycle_day')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Default dates when you bill time</div>
                        </div>
                        <div class="col-md-3 d-flex align-items-center">
                            <div class="form-check pt-3">
                                <input type="checkbox" name="billable" value="1" id="p-billable" class="form-check-input" {{ old('billable', $project->billable ?? true) ? 'checked' : '' }}>
                                <label class="form-check-label fw-medium" for="p-billable">Time Tracking Active</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="p-desc">Description & Scope</label>
                        <textarea name="description" id="p-desc" class="form-control @error('description') is-invalid @enderror" rows="3" placeholder="Optional notes about the project scope, deliverables, or contract terms...">{{ old('description', $project->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="d-flex justify-content-between pt-2">
                        <a href="{{ route('projects.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Save Project</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('head')
<script>
function toggleBillingType(type) {
    document.querySelectorAll('.billing-fields').forEach(function(el) {
        el.style.display = 'none';
        el.querySelectorAll('input, select').forEach(function(inp) {
            inp.disabled = true;
        });
    });
    var target = document.getElementById('fields_' + type);
    if (target) {
        target.style.display = 'block';
        target.querySelectorAll('input, select').forEach(function(inp) {
            inp.disabled = false;
        });
    }
    document.querySelectorAll('.billing-card').forEach(function(card) {
        var radio = card.querySelector('input[type="radio"]');
        if (radio && radio.value === type) {
            card.classList.add('border-primary', 'bg-light');
            radio.checked = true;
        } else {
            card.classList.remove('border-primary', 'bg-light');
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    var checked = document.querySelector('input[name="billing_type"]:checked');
    var initial = checked ? checked.value : 'hourly';
    toggleBillingType(initial);
});
</script>
@endpush
@endsection

@extends('layouts.app')
@section('title', $entry->exists ? 'Edit Time Entry' : 'Log Time')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-8" style="max-width: 680px;">
        <div class="card">
            <div class="card-header">{{ $entry->exists ? 'Edit Time Entry' : 'Log Time' }}</div>
            <div class="card-body">
                <form method="POST" action="{{ $entry->exists ? route('time.update', $entry) : route('time.store') }}">
                    @csrf
                    @if ($entry->exists) @method('PUT') @endif

                    <div class="mb-3">
                        <label class="form-label req" for="t-project">Project</label>
                        <select name="project_id" id="t-project" class="form-select @error('project_id') is-invalid @enderror" required>
                            <option value="">-- Select Project --</option>
                            @foreach ($projects as $p)
                                <option value="{{ $p->id }}" {{ old('project_id', $entry->project_id) == $p->id ? 'selected' : '' }}>
                                    {{ $p->client?->name ? $p->client->name.' · ' : '' }}{{ $p->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label req" for="t-task">Task Description</label>
                        <input type="text" name="task" id="t-task" value="{{ old('task', $entry->task) }}" class="form-control @error('task') is-invalid @enderror" placeholder="What did you work on?" required maxlength="255">
                        @error('task')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-sm-4">
                            <label class="form-label req" for="t-date">Date</label>
                            <input type="date" name="date" id="t-date" value="{{ old('date', $entry->started_at?->toDateString() ?? today()->toDateString()) }}" class="form-control @error('date') is-invalid @enderror" required>
                            @error('date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label req" for="t-start">Start Time</label>
                            <input type="time" name="start" id="t-start" value="{{ old('start', $entry->started_at?->format('H:i') ?? '09:00') }}" class="form-control @error('start') is-invalid @enderror" required>
                            @error('start')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label req" for="t-end">End Time</label>
                            <input type="time" name="end" id="t-end" value="{{ old('end', $entry->ended_at?->format('H:i') ?? '10:00') }}" class="form-control @error('end') is-invalid @enderror" required>
                            @error('end')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="t-notes">Notes (Optional)</label>
                        <textarea name="notes" id="t-notes" class="form-control @error('notes') is-invalid @enderror" rows="3" placeholder="Additional details, tickets or commits">{{ old('notes', $entry->notes) }}</textarea>
                        @error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-4 form-check">
                        <input type="checkbox" name="billable" value="1" id="t-billable" class="form-check-input" {{ old('billable', $entry->billable ?? true) ? 'checked' : '' }}>
                        <label class="form-check-label" for="t-billable">This time is billable to the client</label>
                    </div>

                    <div class="d-flex justify-content-between">
                        <a href="{{ route('time.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Save Time Entry</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

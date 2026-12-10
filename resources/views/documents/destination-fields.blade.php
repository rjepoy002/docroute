@php
    $destinationErrors = $destinationErrors ?? new \Illuminate\Support\MessageBag;
    $restoreDestination = $restoreDestination ?? true;
@endphp
<div class="space-y-4">
    <div>
        <label for="department_id" class="block text-sm font-medium">Destination department</label>
        <select id="department_id" name="department_id" required data-routing-reset=""
            @if($destinationErrors->has('department_id')) aria-invalid="true" aria-describedby="department-error" @endif class="mt-2 w-full rounded-lg border-slate-300">
            <option value="">Select department</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected($restoreDestination && in_array(old('department_id'), [$department->id, (string) $department->id], true))>{{ $department->display_name }}</option>@endforeach
        </select>
        @if($destinationErrors->has('department_id'))<p id="department-error" class="mt-1 text-sm text-red-800">{{ $destinationErrors->first('department_id') }}</p>@endif
    </div>
    @include('documents.recipient-picker', [
        'recipientField' => 'forward-recipient',
        'recipientClass' => 'mt-2 w-full rounded-lg border-slate-300',
        'selectedRecipient' => $restoreDestination ? old('recipient_id') : null,
    ])
</div>

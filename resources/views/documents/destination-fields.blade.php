@php
    $destinationErrors = $destinationErrors ?? new \Illuminate\Support\MessageBag;
    $restoreDestination = $restoreDestination ?? true;
@endphp
<div x-data="{ department: @js($restoreDestination ? (string) old('department_id', '') : ''), recipient: @js($restoreDestination ? (string) old('recipient_id', '') : ''), users: @js($recipients) }" class="space-y-4">
    <div>
        <label for="department_id" class="block text-sm font-medium">Destination department</label>
        <select id="department_id" name="department_id" x-model="department" @change="recipient = ''" required data-routing-reset=""
            @if($destinationErrors->has('department_id')) aria-invalid="true" aria-describedby="department-error" @endif class="mt-2 w-full rounded-lg border-slate-300">
            <option value="">Select department</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->display_name }}</option>@endforeach
        </select>
        @if($destinationErrors->has('department_id'))<p id="department-error" class="mt-1 text-sm text-red-800">{{ $destinationErrors->first('department_id') }}</p>@endif
    </div>
    <div>
        <label for="recipient_id" class="block text-sm font-medium">Recipient employee</label>
        <select id="recipient_id" name="recipient_id" x-model="recipient" :disabled="!department" required data-routing-reset=""
            @if($destinationErrors->has('recipient_id')) aria-invalid="true" aria-describedby="recipient-error" @endif class="mt-2 w-full rounded-lg border-slate-300 disabled:bg-slate-100">
            <option value="">Select recipient</option><template x-for="user in users.filter(user => String(user.department_id) === department)" :key="user.id"><option :value="String(user.id)" x-text="user.name"></option></template>
        </select>
        @if($destinationErrors->has('recipient_id'))<p id="recipient-error" class="mt-1 text-sm text-red-800">{{ $destinationErrors->first('recipient_id') }}</p>@endif
        <p class="mt-2 text-xs text-slate-500">Only active employees and administrators in the selected active department are available.</p>
    </div>
</div>

@php
    $recipientError = ($destinationErrors ?? null)?->first('recipient_id');
@endphp
<div data-recipient-picker class="min-w-0">
    <label for="{{ $recipientField }}" class="block text-sm font-medium">Recipient employee</label>
    <input type="hidden" name="recipient_id" data-selected="{{ is_scalar($selectedRecipient ?? null) ? $selectedRecipient : '' }}">
    <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 grid place-items-center text-slate-500"><x-docroute-icon name="search" class="h-4 w-4" /></span>
        <input id="{{ $recipientField }}" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
            aria-controls="{{ $recipientField }}-options" placeholder="Select a department first" autocomplete="off" required disabled
            @if($recipientError) aria-invalid="true" aria-describedby="{{ $recipientField }}-error" @endif
            class="{{ $recipientClass }} pl-9 pr-11 placeholder:text-slate-600 disabled:bg-slate-100">
        <button type="button" data-recipient-toggle tabindex="-1" aria-label="Toggle recipient options" aria-controls="{{ $recipientField }}-options"
            class="absolute inset-y-0 right-0 grid w-11 place-items-center text-slate-600 disabled:text-slate-400" disabled>
            <x-docroute-icon name="chevron-right" class="h-4 w-4 rotate-90" />
        </button>
        <div data-recipient-popup popover="manual" hidden class="fixed inset-auto z-20 m-0 rounded-lg border border-slate-200 bg-white p-0 shadow-lg">
            <ul id="{{ $recipientField }}-options" role="listbox" aria-label="Recipient employees" class="max-h-56 overflow-y-auto overscroll-contain py-1"></ul>
            <p data-recipient-empty role="status" hidden class="px-3 py-2 text-sm text-slate-600">No matching recipients</p>
        </div>
    </div>
    @if($recipientError)<p id="{{ $recipientField }}-error" class="mt-1 text-sm text-red-800">{{ $recipientError }}</p>@endif
    <template data-recipient-options>
        @foreach($recipients as $recipient)
            <option value="{{ $recipient->id }}" data-department="{{ $recipient->department_id }}">{{ $recipient->name }}</option>
        @endforeach
    </template>
</div>

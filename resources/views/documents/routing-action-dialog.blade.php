@php
    [$icon, $prompt, $confirm, $loading] = $actionDetails[$action];
    $reopen = $failedAction === $action && $routingErrors->any();
    $fieldErrors = $reopen ? $routingErrors : new \Illuminate\Support\MessageBag;
    $parameters = ['document' => $document] + ($route ? [] : ['action' => $action]) + $returnContext + ['routing_modal' => '1'];
@endphp
<dialog id="routing-{{ $action }}" data-routing-dialog @if($reopen) data-routing-reopen @endif
    aria-labelledby="routing-{{ $action }}-title" aria-describedby="routing-{{ $action }}-prompt"
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] {{ $action === 'forward' ? 'max-w-xl' : 'max-w-md' }} overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-xl backdrop:bg-slate-950/50">
    <form method="POST" data-routing-form action="{{ route($route ? 'documents.'.$action : 'documents.historical.action', $parameters) }}" class="space-y-4 p-4 sm:p-6">
        @csrf @method('PUT')
        @if($route)
            <input type="hidden" name="route_id" value="{{ $route->id }}">
        @else
            <input type="hidden" name="version" value="{{ $projection->version }}">
            <input type="hidden" name="association_id" value="{{ $association }}">
        @endif
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 id="routing-{{ $action }}-title" class="flex items-center gap-2 text-lg font-bold text-slate-950"><x-docroute-icon :name="$icon" class="h-5 w-5 text-blue-800" /> {{ ucfirst($action) }} document</h2>
                <p id="routing-{{ $action }}-prompt" class="mt-1 text-sm text-slate-600">{{ $prompt }}</p>
            </div>
            <button type="button" data-routing-cancel aria-label="Close dialog" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700"><x-docroute-icon name="close" /></button>
        </div>
        <div class="rounded-lg bg-slate-50 p-3">
            <p class="break-all text-xs font-semibold text-blue-800">{{ $document->tracking_number }}</p>
            <p class="break-words text-sm font-medium text-slate-900">{{ $document->title }}</p>
        </div>
        @foreach(\Illuminate\Support\Arr::except($fieldErrors->messages(), ['department_id', 'recipient_id', 'title', 'reason', 'remarks']) as $messages)
            @foreach($messages as $message)<p role="alert" class="text-sm text-red-800">{{ $message }}</p>@endforeach
        @endforeach
        @if($action === 'forward')
            @include('documents.destination-fields', ['destinationErrors' => $fieldErrors, 'restoreDestination' => $reopen])
            <div>
                <label for="routing-title" class="block text-sm font-medium">Document title (optional change)</label>
                <input id="routing-title" name="title" value="{{ $reopen ? old('title', $document->title) : $document->title }}" data-routing-reset="{{ $document->title }}" maxlength="255"
                    @if($fieldErrors->has('title')) aria-invalid="true" aria-describedby="routing-title-error" @endif class="mt-1 w-full rounded-lg border-slate-300">
                @if($fieldErrors->has('title'))<p id="routing-title-error" class="mt-1 text-sm text-red-800">{{ $fieldErrors->first('title') }}</p>@endif
            </div>
        @endif
        @if($action !== 'receive')
            @php
                $field = $action === 'decline' ? 'reason' : 'remarks';
                $required = $action === 'decline' || ($action === 'close' && !$route);
                $id = "routing-$action-$field";
            @endphp
            <div>
                <label for="{{ $id }}" class="block text-sm font-medium">{{ $action === 'decline' ? 'Decline reason' : ucfirst($action).' remarks' }} {{ $required ? '(required)' : '(optional)' }}</label>
                <textarea id="{{ $id }}" name="{{ $field }}" rows="3" maxlength="5000" @required($required) @if($action === 'decline') autofocus placeholder="Enter your reason for declining this document" @endif
                    @if($fieldErrors->has($field)) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif data-routing-reset="" class="mt-1 w-full rounded-lg border-slate-300">{{ $reopen ? old($field) : '' }}</textarea>
                @if($fieldErrors->has($field))<p id="{{ $id }}-error" class="mt-1 text-sm text-red-800">{{ $fieldErrors->first($field) }}</p>@endif
            </div>
        @endif
        <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4 text-sm font-semibold">
            <button type="button" data-routing-cancel @if($action === 'receive') autofocus @endif
                class="min-h-11 rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700 disabled:opacity-60">Cancel</button>
            <button type="submit" data-routing-submit
                class="inline-flex min-h-11 items-center gap-2 rounded-lg px-4 py-2 text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700 disabled:cursor-not-allowed disabled:opacity-60 {{ $action === 'decline' ? 'bg-red-700 hover:bg-red-800' : ($action === 'close' ? 'bg-slate-800 hover:bg-slate-900' : 'bg-blue-700 hover:bg-blue-800') }}">
                <span data-routing-idle>{{ $confirm }}</span>
                <span data-routing-busy-label role="status" hidden><span class="mr-1 inline-block h-3 w-3 rounded-full border-2 border-white border-r-transparent motion-safe:animate-spin" aria-hidden="true"></span>{{ $loading }}&hellip;</span>
            </button>
        </div>
    </form>
</dialog>

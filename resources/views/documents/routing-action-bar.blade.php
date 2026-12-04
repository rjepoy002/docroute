@php
    $routingErrors = $errors->getBag('routing_action');
    $failedAction = session('routing_modal');
    $actionDetails = [
        'receive' => ['completed', 'Are you sure you want to receive this document?', 'Confirm receipt', 'Receiving'],
        'decline' => ['close', 'Provide a reason for declining and returning this document to its previous sender.', 'Confirm decline', 'Declining'],
        'forward' => ['outgoing', 'Forward this document to the selected recipient.', 'Forward document', 'Forwarding'],
        'close' => ['completed', 'Close this document? It cannot be routed again.', 'Confirm close', 'Closing'],
    ];
@endphp

@if($routingErrors->any() && !in_array($failedAction, $actions, true))
    <div role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
        @foreach($routingErrors->all() as $message)<p>{{ $message }}</p>@endforeach
    </div>
@endif

@if($hasActions)
    <footer class="sticky bottom-0 z-20 mt-3 flex flex-wrap items-center justify-end gap-1.5 rounded-xl border border-slate-200 bg-white px-2 py-1.5 pb-[max(.375rem,env(safe-area-inset-bottom))] md:px-3" aria-label="Document actions">
            @foreach($actions as $action)
                <button type="button" data-routing-open="routing-{{ $action }}" aria-haspopup="dialog" aria-controls="routing-{{ $action }}"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 py-1.5 text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700 motion-reduce:transition-none md:min-h-10 {{ match ($action) {
                        'decline' => 'border-red-300 bg-white text-red-800 hover:bg-red-50',
                        'close' => 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50',
                        default => 'border-blue-700 bg-blue-700 text-white hover:bg-blue-800',
                    } }}">
                    <x-docroute-icon :name="$actionDetails[$action][0]" class="h-4 w-4" /> {{ ucfirst($action) }}
                </button>
            @endforeach
    </footer>
@endif

@foreach($actions as $action)
    @include('documents.routing-action-dialog')
@endforeach

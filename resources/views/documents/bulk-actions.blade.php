@php
    $bulkActionStyles = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-50';
    $bulkActions = [
        'receive' => ['Received', 'double-check', 'bg-emerald-700 text-white hover:bg-emerald-800'],
        'decline' => ['Declined', 'close', 'border border-red-600 text-red-800 hover:bg-red-50'],
        'forward' => ['Forwarded', 'arrow-right-circle', 'bg-blue-700 text-white hover:bg-blue-800'],
        'close' => ['Closed', 'completed', 'bg-slate-800 text-white hover:bg-slate-900'],
    ];
    $bulkReturn = ['return_to' => request()->getRequestUri()];
@endphp
@if($bulkResult)
    @php($verb = $bulkActions[$bulkResult['action']][0])
    <section role="status" class="mb-4 rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-800">
        <p class="font-semibold">Bulk {{ $bulkResult['action'] }} completed.</p>
        <dl class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
            <div><dt class="inline">{{ $verb }}</dt> <dd class="inline font-semibold">{{ $bulkResult['processed'] }}</dd></div>
            <div><dt class="inline">Skipped</dt> <dd class="inline font-semibold">{{ $bulkResult['skipped'] }}</dd></div>
            <div><dt class="inline">Failed</dt> <dd class="inline font-semibold">{{ $bulkResult['failed'] }}</dd></div>
        </dl>
        @if($bulkIssues->isNotEmpty())
            <ul class="mt-2 max-h-40 list-disc space-y-1 overflow-y-auto pl-5 text-slate-700">
                @foreach($bulkIssues as $id => $tracking)
                    <li class="[overflow-wrap:anywhere]"><strong>{{ $tracking }}</strong> &middot; {{ $bulkResult['issues'][$id] }}</li>
                @endforeach
            </ul>
        @endif
    </section>
@endif

@if($bulkSelections)
    <div data-bulk-controls data-batch-limit="{{ config('document-routing.bulk_max_documents') }}">
        <div data-bulk-toolbar hidden>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white p-2 sm:px-3">
                <div class="flex flex-wrap items-center gap-2">
                    <p data-bulk-count role="status" class="px-1 text-sm font-semibold"></p>
                    <button type="button" data-bulk-clear class="{{ $bulkActionStyles }} text-slate-700 hover:bg-slate-100">Clear selection</button>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach($bulkActions as $action => [, $icon, $styles])
                        <div data-bulk-action-option hidden>
                            <button type="button" data-bulk-action="{{ $action }}" data-endpoint="{{ route('documents.bulk-'.$action, $bulkReturn) }}" aria-haspopup="dialog" class="{{ $bulkActionStyles }} {{ $styles }}"><x-docroute-icon :name="$icon" class="h-4 w-4" /> {{ ucfirst($action) }} selected</button>
                        </div>
                    @endforeach
                </div>
                <p id="bulk-eligibility" role="status" hidden class="basis-full px-1 text-sm text-slate-700"></p>
            </div>
        </div>
        <div class="mb-2 md:hidden">
            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 px-1 text-sm font-medium text-slate-700">
                <input type="checkbox" data-bulk-select-all disabled class="h-4 w-4 rounded border-slate-400 text-blue-700 focus:ring-2 focus:ring-blue-600">
                Select all eligible documents on this page
            </label>
        </div>

        <dialog data-bulk-dialog aria-labelledby="bulk-dialog-title" aria-describedby="bulk-dialog-prompt"
            class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-xl backdrop:bg-slate-950/50">
            <form method="POST" data-bulk-form class="space-y-4 p-4 sm:p-6">
                @csrf
                <div>
                    <h2 id="bulk-dialog-title" class="text-lg font-bold text-slate-950"></h2>
                    <p id="bulk-dialog-prompt" class="mt-1 text-sm text-slate-600"></p>
                </div>
                <div class="rounded-lg bg-slate-50 p-3">
                    <p data-bulk-dialog-count class="mb-2 text-sm font-semibold"></p>
                    <ul data-bulk-preview class="max-h-44 divide-y divide-slate-200 overflow-y-auto text-sm"></ul>
                </div>
                <fieldset data-bulk-destination hidden disabled class="space-y-3">
                    <div>
                        <label for="bulk-department" class="block text-sm font-medium">Destination department</label>
                        <select id="bulk-department" name="department_id" required class="mt-1 w-full rounded-lg border-slate-300">
                            <option value="">Select department</option>
                            @foreach($bulkDestinations['departments'] ?? [] as $department)
                                <option value="{{ $department->id }}">{{ $department->display_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('documents.recipient-picker', [
                        'recipientField' => 'bulk-recipient',
                        'recipientClass' => 'mt-1 w-full rounded-lg border-slate-300',
                        'recipients' => $bulkDestinations['recipients'] ?? [],
                    ])
                </fieldset>
                <div data-bulk-remarks hidden>
                    <label for="bulk-remarks" class="block text-sm font-medium"></label>
                    <textarea id="bulk-remarks" name="remarks" rows="3" maxlength="5000" aria-describedby="bulk-dialog-error" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </div>
                <div data-bulk-reason hidden>
                    <label for="bulk-decline-reason" class="block text-sm font-medium">Decline reason (required)</label>
                    <textarea id="bulk-decline-reason" name="reason" rows="3" maxlength="5000" aria-describedby="bulk-dialog-error" class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </div>
                <p id="bulk-dialog-error" role="alert" hidden class="text-sm text-red-800"></p>
                <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-bulk-cancel autofocus class="{{ $bulkActionStyles }} border border-slate-300 hover:bg-slate-50">Cancel</button>
                    <button type="submit" data-bulk-confirm class="{{ $bulkActionStyles }} text-white focus-visible:outline-blue-700 data-[action=receive]:bg-emerald-700 data-[action=decline]:bg-red-700 data-[action=forward]:bg-blue-700 data-[action=close]:bg-slate-800">
                        <span data-bulk-confirm-label></span>
                        <span data-bulk-busy role="status" hidden><span class="mr-1 inline-block h-3 w-3 rounded-full border-2 border-white border-r-transparent motion-safe:animate-spin" aria-hidden="true"></span>Processing&hellip;</span>
                    </button>
                </div>
            </form>
        </dialog>
    </div>
@endif

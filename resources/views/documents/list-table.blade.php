@php
    $bulkIncoming = $folder === 'incoming';
    $checkboxClass = 'h-4 w-4 rounded border-slate-400 text-blue-700 focus:ring-2 focus:ring-blue-600 disabled:opacity-50';
@endphp
<table class="block w-full text-left text-sm md:table md:table-fixed md:rounded-xl md:border md:border-slate-200 md:bg-white">
    <caption class="sr-only">{{ $heading }}</caption>
    <thead class="sticky top-0 z-10 hidden bg-slate-100 text-xs font-semibold text-slate-700 md:table-header-group">
        <tr>
            @if($bulkIncoming)
                <th scope="col" class="w-10 px-2 py-3 text-center">
                    <input type="checkbox" data-bulk-select-all aria-label="Select all eligible documents on this page" disabled class="{{ $checkboxClass }}">
                </th>
            @endif
            <th scope="col" class="w-[52px] px-1 py-3 text-center text-slate-600">No.</th>
            <th scope="col" class="{{ $bulkIncoming ? 'w-[24%]' : 'w-[26%]' }} px-3 py-3">Document</th>
            <th scope="col" class="{{ $bulkIncoming ? 'w-[15%]' : 'w-[16%]' }} px-3 py-3">Sender / originating department</th>
            <th scope="col" class="{{ $bulkIncoming ? 'w-[15%]' : 'w-[16%]' }} px-3 py-3">Current holder / department</th>
            <th scope="col" class="{{ $bulkIncoming ? 'w-[16%]' : 'w-[17%]' }} px-3 py-3">Dates (Manila)</th>
            <th scope="col" class="px-3 py-3">Status</th>
            <th scope="col" class="w-8"><span class="sr-only">Open document</span></th>
        </tr>
    </thead>
    <tbody class="grid gap-3 md:table-row-group">
        @foreach($documents as $document)
            @php
                $route = $document->currentRoute;
                $projection = $route ? null : $document->routingProjection;
                $unseen = isset($unseenIds[$document->id]);
                $holder = $route?->recipient->name ?? ($projection?->holderName() ?: '—');
                $department = $route?->toDepartment->display_name ?? $projection?->holder_department;
                $tracking = route('documents.show', ['document' => $document, 'return_to' => request()->getRequestUri()]);
                $selection = $bulkSelections[$document->id] ?? null;
            @endphp
            <tr data-document-row class="grid cursor-pointer gap-x-2 gap-y-2 rounded-xl border border-slate-200 px-3 py-3 align-top transition-colors hover:bg-blue-100/70 focus-within:bg-blue-50 active:bg-blue-100 md:table-row md:rounded-none md:border-0 md:border-t {{ $bulkIncoming ? 'grid-cols-[auto_auto_minmax(0,1fr)_auto] data-[bulk-selected=true]:ring-1 data-[bulk-selected=true]:ring-inset data-[bulk-selected=true]:ring-blue-300' : 'grid-cols-[auto_minmax(0,1fr)_auto]' }} {{ $unseen ? 'bg-blue-50/60' : 'bg-white data-[bulk-selected=true]:bg-sky-50' }}">
                @if($bulkIncoming)
                    <td class="px-1 text-center md:px-2 md:py-3">
                        @if($selection)
                            <label class="inline-flex min-h-8 min-w-7 cursor-pointer items-center justify-center md:min-h-0 md:min-w-0">
                                <span class="sr-only">Select {{ $document->tracking_number }}</span>
                                <input type="checkbox" data-bulk-document value="{{ $selection['token'] }}" data-title="{{ $document->title }}" data-tracking="{{ $document->tracking_number }}"
                                    @foreach($selection['actions'] as $action) data-can-{{ $action }} @endforeach
                                    @if($bulkResult && in_array($bulkResult['action'], $selection['actions'], true) && in_array($selection['token'], $bulkResult['retry'], true)) data-bulk-retry @endif
                                    disabled class="{{ $checkboxClass }}">
                            </label>
                        @endif
                    </td>
                @endif
                <td class="px-1 text-center text-xs leading-5 tabular-nums text-slate-600 md:py-3">{{ $documents->firstItem() + $loop->index }}</td>
                <td class="col-span-2 min-w-0 md:px-3 md:py-3">
                    <div class="flex items-start gap-2">
                        <x-docroute-icon class="mt-0.5 h-4 w-4 shrink-0 {{ $unseen ? 'text-blue-700' : 'text-slate-500' }}" />
                        <div class="min-w-0">
                            <a data-document-tracking href="{{ $tracking }}" class="block rounded-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700">
                                <span class="block [overflow-wrap:anywhere] {{ $unseen ? 'font-bold' : ($bulkIncoming ? 'font-normal' : 'font-semibold') }} text-slate-950">@if($unseen)<span class="mr-1 inline-block h-2 w-2 rounded-full bg-blue-600" aria-hidden="true"></span><span class="sr-only">Unseen </span>@endif{{ $document->title }}</span>
                                <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="min-w-0 break-all text-xs font-semibold text-blue-800">{{ $document->tracking_number }}</span>
                                    <x-document-priority :priority="$document->effectivePriority()" />
                                    @if($document->legacy_document_id !== null)
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">Legacy</span>
                                    @endif
                                </span>
                            </a>
                            @if($document->legacy_document_id !== null && $document->original_tracking_number !== $document->tracking_number)
                                <span class="block break-all text-xs text-slate-600">Original {{ $document->original_tracking_number }}</span>
                            @endif
                        </div>
                    </div>
                </td>
                <td class="{{ $bulkIncoming ? 'col-span-4' : 'col-span-3' }} break-words md:px-3 md:py-3">
                    <span class="mr-1 font-medium text-slate-600 md:hidden">From</span>{{ $route?->sender->name ?? $document->creator->name }}
                    <span class="block text-xs text-slate-600">{{ $route?->fromDepartment->display_name ?? $document->creator->department?->display_name }}</span>
                </td>
                <td class="{{ $bulkIncoming ? 'col-span-4' : 'col-span-3' }} break-words md:px-3 md:py-3">
                    <span class="mr-1 font-medium text-slate-600 md:hidden">Holder</span>{{ $holder }}
                    @if($department)<span class="block text-xs text-slate-600">{{ $projection ? 'Snapshot '.$department : $department }}</span>@endif
                    @if($folder !== 'all' && $projection?->linked_employee && ($projection->linked_employee !== $holder || $projection->employee_department !== $department))
                        <span class="block text-xs text-slate-600">{{ $projection->linked_employee }}@if($projection->employee_department) &middot; {{ $projection->employee_department }}@endif</span>
                    @endif
                </td>
                <td class="{{ $bulkIncoming ? 'col-span-4' : 'col-span-3' }} text-xs leading-5 text-slate-600 md:px-3 md:py-3">
                    @if($route && $folder !== 'all')<span class="block">Sent {{ $route->sent_at->timezone('Asia/Manila')->format('M d, Y g:i A') }}</span>@endif
                    <span class="block">Created {{ $document->created_at->timezone('Asia/Manila')->format('M d, Y') }}</span>
                    <span class="block">Activity {{ $document->updated_at->timezone('Asia/Manila')->format('M d, Y g:i A') }}</span>
                </td>
                <td class="{{ $bulkIncoming ? 'col-span-3' : 'col-span-2' }} min-w-0 self-center md:px-3 md:py-3">
                    <x-document-status :status="$document->effectiveStatus()" />
                    @if(auth()->user()->can('receive', $document) || auth()->user()->can('forward', $document))
                        <details class="mt-2">
                            <summary class="w-fit cursor-pointer rounded-sm text-xs font-semibold text-blue-800 focus-visible:outline focus-visible:outline-blue-700">Routing options</summary>
                            <div class="relative z-[1] mt-2 md:absolute md:min-w-60 md:rounded-lg md:border md:border-slate-200 md:bg-white md:p-3">@include('documents.actions', ['returnContext' => ['return_to' => request()->getRequestUri()]])</div>
                        </details>
                    @endif
                </td>
                <td class="self-center text-slate-500 md:pr-2" aria-hidden="true"><x-docroute-icon name="chevron-right" class="h-4 w-4" /></td>
            </tr>
        @endforeach
    </tbody>
</table>

@php
    $creation = $legacy ? null : ($registryOnly
        ? $timeline->first(fn ($entry) => ($entry['event'] ?? null)?->event_type === 'created')['event'] ?? null
        : $document->events->firstWhere('event_type', 'created'));
    $archiveAuthor = $registryOnly ? trim(($archive->fname ?? '').' '.($archive->lname ?? '')) : '';
@endphp
<section class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5" aria-labelledby="overview-heading">
    <h2 id="overview-heading" class="flex items-center gap-2 font-semibold text-slate-950"><x-docroute-icon class="h-4 w-4 text-blue-800" /> Document overview</h2>
    <dl class="mt-3 grid gap-x-6 gap-y-4 break-words border-t border-slate-100 pt-3 text-sm sm:grid-cols-2">
        <div>
            <dt class="text-xs font-medium text-slate-600">Original sender</dt>
            <dd class="mt-1 font-semibold">{{ $archiveAuthor ?: $document->creator->name }}</dd>
            @if($legacy && filled($archive?->department))
                <dd class="text-xs text-slate-600">Originating department snapshot &middot; {{ $archive->department }}</dd>
            @elseif(filled($creation?->context['from_department'] ?? null))
                <dd class="text-xs text-slate-600">{{ $creation->context['from_department'] }}</dd>
            @elseif(!$legacy && $document->creator->department)
                <dd class="text-xs text-slate-600">Sender’s current department &middot; {{ $document->creator->department->display_name }}</dd>
            @endif
        </div>
        <div>
            <dt class="text-xs font-medium text-slate-600">Latest activity (Manila)</dt>
            <dd class="mt-1 font-semibold">{{ $document->updated_at->timezone('Asia/Manila')->format('M d, Y g:i A') }}</dd>
        </div>
        @if($route)
            <div>
                <dt class="text-xs font-medium text-slate-600">Current holder</dt>
                <dd class="mt-1 font-semibold">{{ $route->recipient->name }}</dd>
                <dd class="text-xs text-slate-600">{{ $route->toDepartment->display_name }}</dd>
            </div>
            @unless($registryOnly)
            <div>
                <dt class="text-xs font-medium text-slate-600">Assignment seen</dt>
                <dd class="mt-1">{{ $route->seen_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? 'Not yet viewed by the recipient' }}</dd>
            </div>
            @if($route->closed_at)
                <div>
                    <dt class="text-xs font-medium text-slate-600">Closed by</dt>
                    <dd class="mt-1 font-semibold">{{ $route->recipient->name }}</dd>
                    <dd class="text-xs text-slate-600">{{ $route->closed_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} &middot; Manila</dd>
                </div>
            @endif
            @endunless
        @elseif($projection?->holder_id)
            <div>
                <dt class="text-xs font-medium text-slate-600">Historical holder</dt>
                <dd class="mt-1 font-semibold">{{ $projection->holderName() }}</dd>
                @if(filled($projection->holder_department))<dd class="text-xs text-slate-600">Holder department snapshot &middot; {{ $projection->holder_department }}</dd>@endif
            </div>
            @if(!$registryOnly && $projection->linked_employee)
                <div>
                    <dt class="text-xs font-medium text-slate-600">Current linked employee</dt>
                    <dd class="mt-1 font-semibold">{{ $projection->linked_employee }}</dd>
                    @if($projection->employee_department)<dd class="text-xs text-slate-600">{{ $projection->employee_department }}</dd>@endif
                </div>
            @endif
        @endif
    </dl>
    @if($legacy && !$registryOnly)
        <details class="group mt-4 rounded-lg border border-slate-200">
            <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-lg px-3 text-sm font-semibold text-slate-800 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700">
                <x-docroute-icon name="archive" class="h-4 w-4 text-slate-600" /> Historical record information
                <x-docroute-icon name="chevron-right" class="ml-auto h-4 w-4 group-open:rotate-90" />
            </summary>
            <dl class="grid gap-x-6 gap-y-3 break-words border-t border-slate-200 px-3 py-3 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-slate-600">Legacy reference</dt><dd class="font-medium">#{{ $document->legacy_document_id }}</dd></div>
                @if($document->original_tracking_number)<div><dt class="text-xs text-slate-600">Original tracking number</dt><dd class="break-all font-medium">{{ $document->original_tracking_number }}</dd></div>@endif
                @if($archive)<div><dt class="text-xs text-slate-600">Original status</dt><dd class="font-medium">{{ ucfirst($archive->status) }}</dd></div>@endif
                @if($projection?->holder_id)
                    <div><dt class="text-xs text-slate-600">Assignment seen</dt><dd>{{ $projection->seen_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? ($projection->delivered_at ? 'Not yet viewed by the recipient' : 'Unknown for imported assignment') }}</dd></div>
                @endif
            </dl>
        </details>
    @endif
</section>

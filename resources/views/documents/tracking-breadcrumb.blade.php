<nav aria-label="Breadcrumb" class="mb-2">
    <ol class="flex flex-wrap items-center gap-x-2 text-sm">
        <li>
            <a href="{{ $returnTo }}" @if($returnContext) data-document-list-return data-viewer="{{ auth()->id() }}" @endif
                class="inline-flex min-h-11 items-center gap-1.5 rounded font-medium text-blue-800 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700 sm:min-h-9">
                <x-docroute-icon :name="$documentOrigin === 'historical' ? 'archive' : $documentOrigin" class="h-4 w-4" />
                {{ $originLabel }}
            </a>
        </li>
        <li aria-hidden="true"><x-docroute-icon name="chevron-right" class="h-4 w-4 text-slate-500" /></li>
        <li aria-current="page" class="min-w-0 text-slate-600 [overflow-wrap:anywhere]">{{ $document->tracking_number }}</li>
    </ol>
</nav>

@extends('layouts.docroute')
@php
    $tabs = ['incoming' => 'Incoming', 'outgoing' => 'Outgoing', 'pending' => 'Pending', 'unseen' => 'Unseen', 'index' => 'All Documents', 'historical' => 'Historical Records'];
    $activeTab = $folder === 'all' ? 'index' : $folder;
    $heading = in_array($activeTab, ['index', 'historical']) ? $tabs[$activeTab] : $tabs[$activeTab].' Documents';
    $listUrl = route('documents.'.$activeTab);
    $advanced = array_filter(\Illuminate\Support\Arr::only($filters, ['status', 'department_id', 'from', 'to']), 'filled');
    $search = $filters['search'] ?? '';
    $preferences = ['sort' => $sort, 'per_page' => $pageSize];
    $counts = $documentCounts + ['index' => (int) $workspace->all_count, 'historical' => (int) $workspace->historical_count];
@endphp
@section('title', $heading)
@section('content')
<div data-document-list data-viewer="{{ auth()->id() }}" class="min-w-0">
    <header class="mb-5 flex flex-wrap items-center justify-between gap-4">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-700"><x-docroute-icon :name="$folder === 'historical' ? 'archive' : $activeTab" /></span>
            <div><h1 class="text-2xl font-bold tracking-tight text-slate-950">{{ $heading }}</h1><p class="mt-1 text-sm text-slate-600">{{ $folder === 'all' && auth()->user()->isAdmin() ? 'Monitor documents across the organization.' : 'Documents within your authorized workspace.' }}</p></div>
        </div>
        @can('create', \App\Models\Document::class)
            <a href="{{ route('documents.create') }}" class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-800"><span aria-hidden="true">+</span> Create document</a>
        @endcan
    </header>

    <nav aria-label="Document categories" class="mb-4 flex max-w-full gap-1 overflow-x-auto whitespace-nowrap border-b border-slate-200">
        @foreach($tabs as $key => $label)
            <a data-list-navigation href="{{ route('documents.'.$key) }}" @if($key === $activeTab) aria-current="page" @endif
                class="inline-flex min-h-11 items-center gap-2 border-b-2 px-3 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 {{ $key === $activeTab ? 'border-blue-700 text-blue-800' : 'border-transparent text-slate-600 hover:text-blue-800' }}">
                {{ $label }} <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs tabular-nums text-slate-700">{{ number_format($counts[$key]) }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ $listUrl }}" data-list-form class="mb-4 flex flex-wrap items-center gap-2">
        @foreach($advanced + ['per_page' => $pageSize] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <div class="relative flex min-w-0 basis-full items-center sm:min-w-56 sm:flex-1">
            <label for="document-search" class="sr-only">Tracking number, title or author</label>
            <x-docroute-icon name="search" class="pointer-events-none absolute left-3 h-4 w-4 text-slate-500" />
            <input id="document-search" name="search" value="{{ $search }}" maxlength="100" placeholder="Search tracking number, title or author" class="min-h-11 w-full rounded-lg border-slate-300 py-2 pl-9 pr-20 text-sm">
            @if(filled($search))
                <a data-list-navigation href="{{ route('documents.'.$activeTab, $advanced + $preferences) }}" aria-label="Clear search" class="absolute right-12 rounded p-1.5 text-slate-600 hover:bg-slate-100">×</a>
            @endif
            <button type="submit" class="absolute right-1 rounded-md px-2 py-1.5 text-xs font-semibold text-blue-800 hover:bg-blue-50">Search</button>
        </div>
        <button type="button" data-open-document-filters aria-haspopup="dialog" aria-controls="document-filters" class="inline-flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm font-semibold {{ $advanced ? 'border-blue-200 bg-blue-50 text-blue-800' : 'border-slate-300 bg-white text-slate-700' }}">
            <x-docroute-icon name="filter" class="h-4 w-4" /> {{ $advanced ? 'Filter ('.count($advanced).')' : 'Filter' }}
        </button>
        <label class="flex min-h-11 items-center gap-1 rounded-lg border border-slate-300 bg-white pl-3 text-sm text-slate-700">
            <span class="font-semibold">Sort</span>
            <select name="sort" data-list-select class="rounded-lg border-0 bg-transparent py-2 pl-1 pr-8 text-sm">
                @foreach(['activity' => 'Latest activity', 'newest' => 'Newest first', 'oldest' => 'Oldest first', 'title_asc' => 'Title A–Z', 'title_desc' => 'Title Z–A'] as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <a data-list-navigation data-list-refresh href="{{ request()->fullUrl() }}" title="Refresh document list" aria-label="Refresh document list" class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-blue-50"><x-docroute-icon name="refresh" class="h-4 w-4" /></a>
    </form>
    @error('search')<p class="mb-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror

    @include('documents.list-filters')

    <p data-list-loading role="status" hidden class="mb-3 text-sm font-medium text-blue-800">Updating document list…</p>
    <div data-list-results>
        @if($documents->isNotEmpty())
            @include('documents.list-table')
        @else
            <section class="rounded-xl border border-slate-200 bg-white px-6 py-12 text-center">
                <x-docroute-icon name="archive" class="mx-auto mb-3 h-7 w-7 text-blue-700" />
                @if(filled($search) || $advanced)
                    <h2 class="font-semibold text-slate-950">No matching documents</h2>
                    <p class="mt-1 text-sm text-slate-600">Try changing your search or adjusting the applied filters.</p>
                    <a data-list-navigation href="{{ route('documents.'.$activeTab, $preferences) }}" class="mt-4 inline-block font-semibold text-blue-800 hover:underline">Clear search and filters</a>
                @else
                    <h2 class="font-semibold text-slate-950">{{ $activeTab === 'index' ? 'No documents' : 'No '.strtolower($heading) }}</h2>
                    <p class="mt-1 text-sm text-slate-600">There are currently no documents in this category.</p>
                @endif
            </section>
        @endif
    </div>
    <footer class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-slate-600">
        <p>Showing {{ number_format($documents->firstItem() ?? 0) }}–{{ number_format($documents->lastItem() ?? 0) }} of {{ number_format($documents->total()) }} documents</p>
        <form method="GET" action="{{ $listUrl }}" data-list-form>
            @foreach($advanced + ['search' => $search, 'sort' => $sort] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label class="font-medium">Rows per page
                <select name="per_page" data-list-select class="ml-1 rounded-lg border-slate-300 py-2 text-sm">
                    @foreach([10, 25, 50, 100] as $size)<option value="{{ $size }}" @selected($size === $pageSize)>{{ $size }}</option>@endforeach
                </select>
            </label>
            <noscript><button type="submit" class="ml-2 text-blue-800">Apply</button></noscript>
        </form>
        <div data-list-pagination class="w-full">{{ $documents->links() }}</div>
    </footer>
</div>
@endsection

@extends('layouts.docroute')
@section('title', 'Legacy Documents')

@section('content')
<div class="space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-slate-900">Legacy Documents</h1>
        <a class="font-medium text-blue-700 hover:underline" href="{{ route('admin.legacy-documents.exceptions') }}">Orphan logs</a>
    </header>
    <div class="grid gap-4 sm:grid-cols-3">
        @foreach(['Total Documents' => $counts->total, 'Open Documents' => $counts->open_count, 'Closed Documents' => $counts->closed_count] as $label => $count)
            <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">{{ $label }}</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ number_format((int) $count) }}</p>
            </div>
        @endforeach
    </div>
    <form method="GET" action="{{ route('admin.legacy-documents.index') }}" class="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 xl:grid-cols-4">
        <label class="block text-sm font-medium sm:col-span-2">Tracking number, title or author
            <input name="q" value="{{ request('q') }}" maxlength="150" class="mt-1 block w-full rounded-lg border-slate-300">
        </label>
        <label class="block text-sm font-medium">Department
            <select name="department" class="mt-1 block w-full rounded-lg border-slate-300">
                <option value="">All departments</option>
                @foreach($departments as $department)
                    <option value="{{ $department }}" @selected(request('department') === $department)>{{ $department }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm font-medium">Historical status
            <select name="status" class="mt-1 block w-full rounded-lg border-slate-300">
                <option value="">All statuses</option>
                @foreach(['open', 'closed'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm font-medium">Created from
            <input type="date" name="from" value="{{ request('from') }}" class="mt-1 block w-full rounded-lg border-slate-300">
        </label>
        <label class="block text-sm font-medium">Created through
            <input type="date" name="to" value="{{ request('to') }}" class="mt-1 block w-full rounded-lg border-slate-300">
        </label>
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="flex flex-wrap items-end gap-3">
            <button class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800">Filter</button>
            <a href="{{ route('admin.legacy-documents.index') }}" class="rounded-lg px-3 py-2 text-sm text-blue-700 hover:bg-blue-50">Clear</a>
        </div>
        @if($errors->any())
            <ul class="text-sm text-red-700 sm:col-span-2" role="alert">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
    </form>
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-100 text-slate-700">
                <tr>
                    @foreach(['tracking' => 'Tracking Number', 'title' => 'Document Title', 'author' => 'Author', 'department' => 'Department', 'date' => 'Date Created', 'status' => 'Historical Status'] as $key => $label)
                        <th scope="col" class="whitespace-nowrap p-4" @if($key === $sort) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            <a class="hover:underline" href="{{ request()->fullUrlWithQuery(['sort' => $key, 'direction' => $sort === $key && $direction === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">
                                {{ $label }} @if($key === $sort)<span aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>@endif
                            </a>
                        </th>
                    @endforeach
                    <th scope="col" class="p-4"><span class="sr-only">View</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
                @forelse($documents as $document)
                    <tr class="align-top">
                        <td class="whitespace-nowrap p-4 font-medium">{{ $document->id_track }}</td>
                        <td class="min-w-48 p-4 break-words">{{ $document->title }}</td>
                        <td class="min-w-40 p-4">{{ trim($document->author_name ?? '') ?: (trim(implode(' ', array_filter([$document->fname, $document->mname, $document->lname]))) ?: '#'.$document->author) }}</td>
                        <td class="p-4">{{ $document->department ?? 'Unknown' }}</td>
                        <td class="whitespace-nowrap p-4">{{ $document->datecreated }}</td>
                        <td class="p-4">{{ ucfirst($document->status) }}</td>
                        <td class="p-3"><a href="{{ route('admin.legacy-documents.show', $document->id) }}" title="View historical document" aria-label="View historical document {{ $document->id_track }}" class="inline-flex rounded-lg p-2 text-blue-700 hover:bg-blue-50"><x-docroute-icon name="view" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-6 text-center text-slate-600">No matching historical documents.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $documents->links() }}
</div>
@endsection

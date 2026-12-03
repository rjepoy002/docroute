@extends('layouts.docroute')
@section('title', 'Legacy Account Conflicts')
@section('content')
<h1 class="text-2xl font-bold">Legacy Account Conflicts</h1>
<p class="mt-2">{{ $unresolved }} unresolved</p>
<form method="GET" class="my-4 flex flex-wrap items-end gap-3">
    <label>Search<input name="search" value="{{ request('search') }}" class="ml-2 rounded-lg"></label>
    <label>Status<select name="status" class="ml-2 rounded-lg">
        <option value="">All</option>
        @foreach(['unresolved', 'resolved', 'dismissed'] as $status)
            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
        @endforeach
    </select></label>
    <button class="rounded-lg bg-slate-900 px-4 py-2 text-white">Filter</button>
</form>
<div class="divide-y rounded-xl border bg-white">
    @forelse($rows as $row)
        <a class="flex flex-wrap justify-between gap-2 p-4 hover:bg-slate-50" href="{{ route('admin.legacy-conflicts.show', $row->id) }}">
            <span><strong>{{ $row->fname }} {{ $row->lname }}</strong><span class="block text-sm">{{ $row->requester_name }} / {{ $row->holder_name }}</span></span>
            <span class="text-sm">{{ ucfirst($row->status) }} · {{ $row->last_detected_at }}</span>
        </a>
    @empty<p class="p-4">No matching conflicts.</p>@endforelse
</div>
<div class="mt-4">{{ $rows->links() }}</div>
@endsection

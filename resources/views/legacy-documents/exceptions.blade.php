@extends('layouts.docroute')
@section('title', 'Legacy Orphan Logs')

@section('content')
<div class="space-y-5">
    <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('admin.legacy-documents.index') }}">Back to Legacy Documents</a>
    <h1 class="text-2xl font-bold">Orphan logs</h1>
    <p class="text-sm text-slate-600">These logs have no matching legacy document. Timestamps are displayed as originally recorded.</p>
    @include('legacy-documents.timeline', ['entries' => $logs, 'empty' => 'No orphan logs.'])
    {{ $logs->links() }}
</div>
@endsection

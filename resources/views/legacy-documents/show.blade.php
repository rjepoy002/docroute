@extends('layouts.docroute')
@section('title', 'Legacy Document')

@section('content')
<div class="space-y-6">
    <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('admin.legacy-documents.index') }}">Back to Legacy Documents</a>
    <section class="rounded-xl border border-slate-200 bg-white p-5">
        <p class="text-sm font-medium text-slate-600">{{ $document->id_track }} · Record #{{ $document->id }}</p>
        <h1 class="mt-2 break-words text-2xl font-bold">{{ $document->title }}</h1>
        <div class="mt-2"><x-document-priority :priority="null" show-all /></div>
        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="font-semibold">Author</dt><dd>{{ trim($document->author_name ?? '') ?: (trim(implode(' ', array_filter([$document->fname, $document->mname, $document->lname]))) ?: '#'.$document->author) }} · #{{ $document->author }} @if($document->designation) · {{ $document->designation }} @endif</dd></div>
            <div><dt class="font-semibold">Historical department</dt><dd>{{ $document->department ?? 'Unknown' }}</dd></div>
            <div><dt class="font-semibold">Date created</dt><dd>{{ $document->datecreated }}</dd></div>
            <div><dt class="font-semibold">Historical status</dt><dd>{{ $document->status }}</dd></div>
            <div class="sm:col-span-2"><dt class="font-semibold">Description</dt><dd class="whitespace-pre-wrap break-words">{{ $document->description }}</dd></div>
        </dl>
    </section>
    <p class="text-sm text-slate-600">Timestamps are displayed as recorded in the legacy database.</p>
    <section aria-labelledby="history">
        <h2 id="history" class="mb-3 text-lg font-semibold">Historical routing timeline</h2>
        @include('legacy-documents.timeline', ['entries' => $logs, 'empty' => 'No routing logs verified for this document.'])
    </section>
    @if($document->tracking_conflict)
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-5" aria-labelledby="shared">
            <h2 id="shared" class="text-lg font-semibold text-amber-950">Unverified shared history</h2>
            <p class="mb-4 mt-2 text-sm text-amber-950">Multiple documents share this tracking number. These entries could belong to any of those records.</p>
            @include('legacy-documents.timeline', ['entries' => $sharedLogs, 'empty' => 'No shared logs recorded.'])
        </section>
    @endif
</div>
@endsection

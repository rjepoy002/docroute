@extends('layouts.docroute')
@section('title', $document->tracking_number)
@section('content')
@php
    $route = $document->currentRoute;
    $projection = $route ? null : $document->routingProjection;
    $legacy = $document->legacy_document_id !== null;
    $status = $document->effectiveStatus();
    $projectedActions = $association && $projection ? $projection->routingActions() : [];
    $actions = $registryOnly ? [] : array_filter(['decline', 'close', 'receive', 'forward'], fn ($action) =>
        $route ? auth()->user()->can($action, $document) : in_array($action, $projectedActions, true)
    );
    $hasActions = $actions !== [];

@endphp

@include('documents.tracking-breadcrumb')
<header class="mb-5 flex flex-wrap items-start justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
    <div class="flex min-w-0 items-start gap-3">
        <span class="rounded-lg bg-blue-50 p-2.5 text-blue-800"><x-docroute-icon /></span>
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="break-all text-sm font-semibold text-blue-800">{{ $document->tracking_number }}</span>
                @if($legacy)<span class="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">Legacy</span>@endif
            </div>
            <h1 class="mt-1 break-words text-2xl font-bold text-slate-950">{{ $document->title }}</h1>
            <p class="mt-1 text-sm text-slate-600">Created {{ $document->created_at->timezone('Asia/Manila')->format('M d, Y · g:i A') }} &middot; Manila</p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <x-document-status :status="$status" />
        <x-document-priority :priority="$document->effectivePriority()" show-all />
    </div>
</header>

<div class="grid min-w-0 items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <div class="min-w-0 space-y-4">
        @include('documents.tracking-overview')
        @if($registryOnly)
            <p class="text-sm text-slate-600">Read-only tracking.</p>
        @endif
        @unless($registryOnly)
        <section class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5" aria-labelledby="description-heading">
            <h2 id="description-heading" class="flex items-center gap-2 font-semibold text-slate-950"><x-docroute-icon class="h-4 w-4 text-blue-800" /> Description</h2>
            <p class="mt-3 whitespace-pre-wrap border-t border-slate-100 pt-3 text-sm leading-relaxed [overflow-wrap:anywhere]">{{ filled($document->description) ? $document->description : 'No description provided.' }}</p>
            @if($links)
                <h3 class="mt-4 text-sm font-semibold text-slate-950">Document links</h3>
                <ul class="mt-2 divide-y divide-slate-100 rounded-lg border border-slate-200">
                    @foreach($links as $link)
                        <li><a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer"
                            class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg px-3 py-2 text-sm text-blue-800 hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700">
                            <span class="min-w-0"><span class="block font-semibold">{{ $link['label'] }}</span><span class="break-all text-xs text-slate-600">{{ $link['host'] }}</span></span>
                            <span class="shrink-0 font-medium">Open link <span aria-hidden="true">↗</span><span class="sr-only"> in a new tab</span></span>
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </section>
        @include('documents.attachments')
        @if($status === 'review')
            <p class="rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700">Migration review record. Historical details and tracking are read-only.</p>
        @elseif(!$hasActions && $status === 'closed')
            <p class="text-sm text-slate-600">This document is closed.</p>
        @elseif(!$hasActions && $route)
            <p class="text-sm text-slate-600">Only the current recipient can act on this assignment.</p>
        @endif
        @if($legacy && auth()->user()->isAdmin())
            <a class="inline-block text-sm font-medium text-blue-800 hover:underline" href="{{ route('admin.migration-review.show', $document) }}">Open Migration Review</a>
        @endif
        @endunless
    </div>
    @include('documents.tracking-timeline')
</div>

@unless($registryOnly)
    @include('documents.routing-action-bar')
@endunless
@endsection

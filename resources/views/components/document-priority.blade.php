@props(['priority', 'showAll' => false])
@php
    $label = $priority?->value ?? 'Not specified';
    $style = match ($priority) {
        \App\Support\DocumentPriority::Urgent => 'bg-red-50 text-red-800 ring-red-600/20',
        \App\Support\DocumentPriority::High => 'bg-amber-50 text-amber-800 ring-amber-600/20',
        default => 'bg-slate-100 text-slate-700 ring-slate-500/20',
    };
@endphp
@if($showAll || $priority !== null)
    <span data-document-priority="{{ $priority?->value ?? '' }}" class="inline-flex shrink-0 items-center rounded-md px-1.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $style }}"><span class="sr-only">Priority: </span>{{ $label }}</span>
@endif

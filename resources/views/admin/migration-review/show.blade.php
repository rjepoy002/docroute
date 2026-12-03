@extends('layouts.docroute')
@section('title', 'Review Document')
@section('content')
<div class="space-y-6">
    <a class="text-blue-700 hover:underline" href="{{ route('admin.migration-review.index') }}">Back to Migration Review</a>
    <h1 class="text-2xl font-bold">{{ $document->tracking_number }} · {{ $document->title }}</h1>
    <p>Original tracking number {{ $document->original_tracking_number }} · Legacy document #{{ $archive->id }} · Original status {{ $archive->status }} · {{ ucfirst($document->effectiveStatus()) }}</p>
    @include('admin.migration-review.feedback')
    @if($document->routingProjection?->unresolved_reason)
        <p class="text-sm">Reconstruction reason {{ str_replace('_', ' ', $document->routingProjection->unresolved_reason) }}.</p>
    @endif
    <section class="rounded-lg border bg-white p-4">
        <h2 class="font-semibold">Associated log evidence</h2>
        @forelse($logs as $log)
            <p class="mt-1 break-words text-sm">#{{ $log->id }} · {{ $log->date }} · {{ $log->status }} · Sender #{{ $log->sender }} · Receiver #{{ $log->receiver }} · {{ $log->remarks }}</p>
        @empty
            <p class="text-sm">No associated logs.</p>
        @endforelse
    </section>
    @if($shared->isNotEmpty())
        <section class="rounded-lg border border-amber-300 bg-amber-50 p-4">
            <h2 class="font-semibold">Unverified shared logs</h2>
            <form method="POST" action="{{ route('admin.migration-review.associate', $document) }}" class="mt-3 grid gap-3">
                @csrf
                <label class="text-sm">Shared log<select class="mt-1 w-full rounded-lg border-slate-300" name="log_id" required>
                    @foreach($shared as $log)
                        <option value="{{ $log->id }}">#{{ $log->id }} · {{ $log->date }} · {{ $log->status }} · sender #{{ $log->sender }} · receiver #{{ $log->receiver }}</option>
                    @endforeach
                </select></label>
                @include('admin.migration-review.confirmation', ['button' => 'Confirm association', 'label' => 'Document association evidence reference'])
            </form>
        </section>
    @endif
    @if($document->effectiveStatus() === 'review' && $logs->isNotEmpty())
        <section class="rounded-lg border bg-white p-4">
            <h2 class="font-semibold">Resolve current routing</h2>
            <p class="mt-1 text-sm">Select the corresponding log IDs and independently verified departments. A pending state requires the assignment log, received adds the receipt, and closed adds the closure.</p>
            <form method="POST" action="{{ route('admin.migration-review.resolve', $document) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm">Verified status<select class="mt-1 w-full rounded-lg border-slate-300" name="state"><option>pending</option><option>received</option><option>closed</option></select></label>
                @foreach(['sent_log_id' => 'Assignment log ID', 'receipt_log_id' => 'Receipt log ID', 'close_log_id' => 'Closure log ID'] as $name => $label)
                    <label class="text-sm">{{ $label }}<input class="mt-1 w-full rounded-lg border-slate-300" name="{{ $name }}" type="number" min="1" @required($name === 'sent_log_id')></label>
                @endforeach
                @foreach(['from_department_id' => 'Verified sender department', 'to_department_id' => 'Verified recipient department'] as $name => $label)
                    <label class="text-sm">{{ $label }}<select class="mt-1 w-full rounded-lg border-slate-300" name="{{ $name }}" required><option value="">Select a department</option>
                        @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->code }}</option>@endforeach
                    </select></label>
                @endforeach
                @include('admin.migration-review.confirmation', ['button' => 'Confirm routing resolution', 'label' => 'Current holder, status and department evidence reference'])
            </form>
        </section>
    @endif
</div>
@endsection

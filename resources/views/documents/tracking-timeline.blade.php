<section id="tracking-history" aria-labelledby="history-heading"
    class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 sm:p-5 xl:sticky xl:top-4">
    <h2 id="history-heading" class="flex items-center gap-2 font-semibold text-slate-950"><x-docroute-icon name="pending" class="h-4 w-4 text-blue-800" /> Tracking history</h2>
    <p class="mt-1 text-xs text-slate-600">Document activity &middot; Manila time</p>
    @php($days = $timeline->groupBy(fn ($entry) => $entry['date']?->copy()->timezone('Asia/Manila')->format('Y-m-d') ?? ''))
    <div class="mt-3 space-y-4">
        @forelse($days as $day => $entries)
            <div>
                <h3 class="mb-2 flex items-center gap-2 text-xs font-semibold text-slate-600">
                    @if($day)
                        <time datetime="{{ $day }}" data-tracking-date>{{ $entries->first()['date']->copy()->timezone('Asia/Manila')->format('d F Y') }}</time>
                    @else
                        <span data-tracking-date>Date unavailable</span>
                    @endif
                    <span aria-hidden="true" class="h-px flex-1 bg-slate-200"></span>
                </h3>
                <ol class="space-y-2">
                    @foreach($entries as $entry)
                        @include('documents.tracking-event')
                    @endforeach
                </ol>
            </div>
        @empty
            <p class="flex items-center gap-2 text-sm text-slate-600"><x-docroute-icon name="pending" class="h-4 w-4 text-slate-500" /> No tracking history available.</p>
        @endforelse
    </div>
</section>

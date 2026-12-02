<ol class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">
    @forelse($entries as $entry)
        <li class="space-y-2 p-4 text-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <span class="font-semibold">{{ $entry->status }}</span>
                <span class="tabular-nums text-slate-600">{{ $entry->date }} · Log #{{ $entry->id }}</span>
            </div>
            <dl class="grid gap-2 sm:grid-cols-2">
                @foreach(['sender' => 'Sender', 'receiver' => 'Receiver'] as $field => $label)
                    <div>
                        <dt class="font-medium text-slate-600">{{ $label }}</dt>
                        <dd>{{ trim($entry->{$field.'_name'} ?? '') ?: trim(implode(' ', array_filter([$entry->{$field.'_first'}, $entry->{$field.'_middle'}, $entry->{$field.'_last'}]))) }} (#{{ $entry->{$field} }})</dd>
                    </div>
                @endforeach
                @if($entry->match_status === 'orphan')
                    <div><dt class="font-medium text-slate-600">Tracking number</dt><dd>{{ $entry->id_track }}</dd></div>
                @endif
                @if($entry->temp_department !== null)
                    <div><dt class="font-medium text-slate-600">Recorded department</dt><dd>{{ $entry->temp_department }}</dd></div>
                @endif
            </dl>
            @if(filled($entry->remarks))<p class="whitespace-pre-wrap break-words">{{ $entry->remarks }}</p>@endif
        </li>
    @empty
        <li class="p-4 text-sm text-slate-600">{{ $empty }}</li>
    @endforelse
</ol>

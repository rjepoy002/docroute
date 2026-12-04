<section id="tracking-history" tabindex="0" aria-labelledby="history-heading"
    class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-700 sm:p-5 xl:sticky xl:top-4 xl:max-h-[calc(100dvh-9rem)] xl:overflow-y-auto">
    <h2 id="history-heading" class="flex items-center gap-2 font-semibold text-slate-950"><x-docroute-icon name="pending" class="h-4 w-4 text-blue-800" /> Tracking history</h2>
    <p class="mt-1 text-xs text-slate-600">Chronological audit trail &middot; Manila time</p>
    <ol class="mt-4 space-y-3">
        @forelse($timeline as $entry)
            @php
                $log = $entry['log'] ?? null;
                $event = $entry['event'] ?? null;
                $context = $event?->context ?? [];
                $kind = strtolower($log?->status ?? $event->event_type);
                [$marker, $markerStyle, $titleStyle] = match ($kind) {
                    'pending' => ['pending', 'bg-amber-50 text-amber-800', 'text-amber-900'],
                    'received' => ['completed', 'bg-blue-50 text-blue-800', 'text-blue-900'],
                    'forwarded', 'sent' => ['arrow-right', 'bg-indigo-50 text-indigo-800', 'text-indigo-900'],
                    'declined' => ['close', 'bg-red-50 text-red-800', 'text-red-900'],
                    'returned' => ['arrow-left', 'bg-orange-50 text-orange-800', 'text-orange-900'],
                    'closed' => ['completed', 'bg-emerald-50 text-emerald-800', 'text-emerald-900'],
                    'seen' => ['view', 'bg-slate-100 text-slate-600', 'text-slate-900'],
                    'created' => ['document', 'bg-slate-100 text-slate-600', 'text-slate-900'],
                    default => ['pending', 'bg-slate-100 text-slate-600', 'text-slate-900'],
                };
                $sender = $log ? trim("$log->sender_first $log->sender_last")." (#{$log->sender})" : ($context['sender'] ?? '');
                $recipient = $log ? trim("$log->receiver_first $log->receiver_last")." (#{$log->receiver})" : ($context['recipient'] ?? '');
                $remarks = $log?->remarks ?? $event?->remarks;
                $transfer = filled($sender) && filled($recipient)
                    && (in_array($kind, ['pending', 'sent', 'forwarded', 'returned'], true) || ($log && $kind === 'declined'));
            @endphp
            <li class="relative min-w-0 break-words pl-8 before:absolute before:-bottom-6 before:left-[11px] before:top-3 before:w-px before:bg-slate-200 last:before:hidden">
                <span class="absolute left-0 top-0 flex h-6 w-6 items-center justify-center rounded-full ring-2 ring-white {{ $markerStyle }}"><x-docroute-icon :name="$marker" class="h-3.5 w-3.5" /></span>
                <p class="text-sm font-semibold {{ $titleStyle }}">{{ $log?->status ?? ucwords(str_replace('_', ' ', $event->event_type)) }}</p>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600">
                    <time datetime="{{ $entry['date']->toIso8601String() }}">{{ $entry['date']->copy()->timezone('Asia/Manila')->format('M d, Y g:i:s A') }}</time>
                    @if($log)<span>Legacy &middot; #{{ $log->id }}</span>
                    @elseif($legacy)<span>DocRoute v2</span>@endif
                </div>
                @if(filled($context['actor'] ?? null))
                    <p class="mt-2 text-xs text-slate-600">Actor <span class="font-medium text-slate-800">{{ $context['actor'] }}</span>@if(filled($context['actor_department'] ?? null)) &middot; {{ $context['actor_department'] }}@endif</p>
                @endif
                @if(filled($sender) || filled($recipient))
                    <div class="mt-2 grid min-w-0 items-center gap-1.5 rounded-lg bg-slate-50 p-2 text-xs [overflow-wrap:anywhere] {{ $transfer ? 'sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]' : (filled($sender) && filled($recipient) ? 'sm:grid-cols-2' : '') }}">
                        @if(filled($sender))<dl class="min-w-0"><dt class="text-slate-600">From</dt><dd class="mt-0.5 font-medium">{{ $sender }}</dd>@if(filled($context['from_department'] ?? null))<dd class="text-slate-600">{{ $context['from_department'] }}</dd>@endif</dl>@endif
                        @if($transfer)<x-docroute-icon name="arrow-right" class="h-4 w-4 rotate-90 text-slate-500 sm:rotate-0" />@endif
                        @if(filled($recipient))<dl class="min-w-0"><dt class="text-slate-600">To</dt><dd class="mt-0.5 font-medium">{{ $recipient }}</dd>@if(filled($context['to_department'] ?? null))<dd class="text-slate-600">{{ $context['to_department'] }}</dd>@endif</dl>@endif
                    </div>
                @endif
                @if($event?->event_type === 'title_changed')
                    <p class="mt-2 text-xs"><span class="text-slate-600">Previous title</span> {{ $event->previous_value['title'] }}<br><span class="text-slate-600">New title</span> {{ $event->new_value['title'] }}</p>
                @endif
                @if(filled($remarks))<p class="mt-2 whitespace-pre-wrap text-sm leading-5 [overflow-wrap:anywhere]">{{ $remarks }}</p>@endif
            </li>
        @empty
            <li class="text-sm text-slate-600">No verified tracking history.</li>
        @endforelse
    </ol>
</section>

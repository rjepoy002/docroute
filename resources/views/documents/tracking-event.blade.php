@php
    $log = $entry['log'] ?? null;
    $event = $entry['event'] ?? null;
    $context = $event?->context ?? [];
    $time = $entry['date']?->copy()->timezone('Asia/Manila');
    $title = $log?->status ?? ucwords(str_replace('_', ' ', $event?->event_type ?? ''));
    $kind = strtolower($title);
    [$marker, $background, $text] = match ($kind) {
        'pending' => ['pending', 'bg-amber-50', 'text-amber-800'],
        'received' => ['completed', 'bg-blue-50', 'text-blue-800'],
        'forwarded', 'sent' => ['arrow-right-circle', 'bg-violet-50', 'text-violet-800'],
        'declined' => ['close-circle', 'bg-red-50', 'text-red-800'],
        'returned' => ['arrow-left', 'bg-orange-50', 'text-orange-800'],
        'closed' => ['double-check', 'bg-emerald-50', 'text-emerald-800'],
        'seen' => ['view', 'bg-slate-100', 'text-slate-600'],
        'created' => ['file-plus', 'bg-slate-100', 'text-slate-600'],
        default => ['circle', 'bg-slate-100', 'text-slate-600'],
    };
    $sender = $log ? trim(($log->sender_first ?? '').' '.($log->sender_last ?? '')) : ($context['sender'] ?? '');
    $recipient = $log ? trim(($log->receiver_first ?? '').' '.($log->receiver_last ?? '')) : ($context['recipient'] ?? '');
    $receivedBy = $kind === 'received' ? ($log ? $recipient : (filled($context['actor'] ?? null) ? $context['actor'] : $recipient)) : null;
    $remarks = $registryOnly ? null : ($log?->remarks ?? $event?->remarks);
    $fromDepartment = $registryOnly ? ($log?->from_department ?? $context['from_department'] ?? null) : null;
    $toDepartment = $registryOnly ? ($log?->to_department ?? $context['to_department'] ?? null) : null;
    $transfer = filled($sender) && filled($recipient)
        && (in_array($kind, ['pending', 'sent', 'forwarded', 'returned'], true) || ($log && $kind === 'declined'));
@endphp
<li data-tracking-event class="relative min-w-0 pl-8 before:absolute before:-bottom-5 before:left-[11px] before:top-3 before:w-px before:bg-slate-200 last:before:hidden">
    <span class="absolute left-0 top-0 flex h-6 w-6 items-center justify-center rounded-full ring-2 ring-white {{ $background }} {{ $text }}"><x-docroute-icon :name="$marker" class="h-4 w-4" /></span>
    <div class="flex min-h-6 items-center justify-between gap-2">
        <p data-tracking-title class="min-w-0 text-sm font-semibold leading-snug [overflow-wrap:anywhere] {{ $text }}">{{ filled($title) ? $title : 'Unknown event' }}</p>
        @if($time)
            <time datetime="{{ $time->toIso8601String() }}" class="shrink-0 whitespace-nowrap text-xs tabular-nums text-slate-600">{{ $time->format('g:i A') }}</time>
        @endif
    </div>
    @if(filled($receivedBy))
        <p class="mt-0.5 text-sm leading-snug text-slate-700 [overflow-wrap:anywhere]">Received by <span class="font-medium">{{ $receivedBy }}</span></p>
    @elseif(filled($sender) || filled($recipient))
        <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-sm leading-snug text-slate-700 [overflow-wrap:anywhere]">
            @if(filled($sender))<span class="min-w-0 font-medium"><span class="sr-only">Sender </span>{{ $sender }}</span>@endif
            @if($transfer)<x-docroute-icon name="arrow-right" data-tracking-transfer class="h-3.5 w-3.5 text-slate-500" />@endif
            @if(filled($recipient) && ($transfer || $recipient !== $sender))<span class="min-w-0 font-medium"><span class="sr-only">Recipient </span>{{ $recipient }}</span>@endif
        </p>
    @endif
    @if(filled($fromDepartment) || filled($toDepartment))
        <p class="mt-0.5 text-xs text-slate-600 [overflow-wrap:anywhere]">
            {{ implode(' ? ', array_filter([$fromDepartment, $toDepartment], 'filled')) }}
        </p>
    @endif
    @if(filled($remarks))
        <p data-tracking-remarks class="mt-0.5 whitespace-pre-wrap text-xs italic leading-snug text-slate-500 [overflow-wrap:anywhere]">{{ $remarks }}</p>
    @endif
</li>

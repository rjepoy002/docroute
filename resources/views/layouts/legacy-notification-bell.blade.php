@php($unread = \App\Http\Controllers\LegacyNotificationController::visible(auth()->user())->whereNull('read_at')->count())
<a href="{{ route('notifications.index') }}" class="relative rounded-lg border border-slate-200 p-3 text-slate-700" aria-label="Notifications ({{ $unread }} unread)">
    <x-docroute-icon name="bell" />
    @if($unread)<span class="absolute -right-1 -top-1 rounded-full bg-blue-700 px-1.5 text-xs text-white">{{ $unread }}</span>@endif
</a>

@extends('layouts.docroute')
@section('title', 'Notifications')
@section('content')
<h1 class="mb-4 text-2xl font-bold">Notifications</h1>
<div class="space-y-3">
    @forelse($notifications as $item)
        <article class="rounded-xl border bg-white p-4">
            <h2 class="font-semibold">{{ $item->data['title'] }}</h2>
            <p class="my-2 text-sm">{{ $item->data['message'] }}</p>
            <p class="text-xs text-slate-500">{{ $item->created_at }}</p>
            <div class="mt-2 flex items-center gap-4">
                <a class="text-sm text-blue-700 underline" href="{{ route($item->data['route'], $item->data['parameter'] === null ? [] : [$item->data['parameter']]) }}">{{ $item->data['label'] }}</a>
                @if(!$item->read_at)
                    <form method="POST" action="{{ route('notifications.read', $item->id) }}">@csrf<button class="text-sm text-blue-700 underline">Mark as read</button></form>
                @endif
            </div>
        </article>
    @empty<p>No notifications.</p>@endforelse
</div>
<div class="mt-4">{{ $notifications->links() }}</div>
@endsection

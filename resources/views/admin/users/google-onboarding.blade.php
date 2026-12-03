@extends('layouts.docroute')
@section('title', 'Google Onboarding Review')
@section('content')
<div class="space-y-8">
    <h1 class="text-2xl font-bold">Google Onboarding Review</h1>
    @include('admin.migration-review.feedback')
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Onboarding request history</h2>
        @forelse($requests as $item)
            @php($profile = json_decode($item->profile, true))
            <article class="space-y-2 rounded-xl border bg-white p-4">
                <h3 class="font-semibold">{{ $profile['first_name'] }} {{ $profile['middle_initial'] ?? '' }} {{ $profile['last_name'] }}</h3>
                <p class="text-sm">{{ $item->email }} · {{ $profile['designation'] }} · {{ $departments[$profile['department_id']] ?? 'Unknown department' }} · {{ ucfirst($item->status) }}</p>
                @if($item->legacy_user_id)
                    <p class="text-sm">Historical identity #{{ $item->legacy_user_id }} · {{ $item->fname }} {{ $item->mname }} {{ $item->lname }} · {{ $item->designation }} · {{ $item->department }}</p>
                @else
                    <p class="text-sm">New employee registration</p>
                @endif
            </article>
        @empty
            <p class="text-sm">No onboarding requests.</p>
        @endforelse
        {{ $requests->links() }}
    </section>
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Historical associations</h2>
        @forelse($associations as $association)
            <article class="space-y-2 rounded-xl border bg-white p-4">
                <h3 class="font-semibold">{{ $association->name }} · {{ $association->email }}</h3>
                <p class="text-sm">{{ $association->is_active ? 'Active employee' : 'Inactive employee' }} · {{ $association->fname }} {{ $association->mname }} {{ $association->lname }} · {{ ucfirst($association->status) }}</p>
                @if(in_array($association->status, ['linked', 'confirmed'], true))
                    <div x-data="{ confirmation: '', reason: '' }">
                        <button type="button" @click="$refs.correction.showModal()" class="cursor-pointer text-sm text-red-700">Unlink and Reset Account</button>
                        <dialog x-ref="correction" class="profile-dialog" aria-label="Unlink and Reset Account?">
                        <h3 class="font-semibold">Unlink and Reset Account?</h3>
                        <p class="mt-2 text-sm">The previous account association and employee profile details will be cleared. Google sign-in and existing documents will be preserved.</p>
                        <form method="POST" action="{{ route('admin.users.legacy-associations.correct', $association->id) }}" class="mt-3 grid gap-3" data-auth-form>
                            @csrf
                            <label class="text-sm">Type UNLINK to confirm<input name="unlink_confirmation" x-model="confirmation" required class="mt-1 block w-full rounded-lg"></label>
                            <label class="text-sm">Your administrator password<input type="password" name="current_password" autocomplete="current-password" required class="mt-1 block w-full rounded-lg border-slate-300"></label>
                            <label class="text-sm">Correction reason<textarea name="evidence" x-model="reason" required minlength="10" maxlength="1000" class="mt-1 block w-full rounded-lg"></textarea></label>
                            <div><button type="button" @click="$refs.correction.close()" class="rounded-lg border px-3 py-2">Cancel</button>
                                <button data-loading-label="Resetting..." :disabled="confirmation !== 'UNLINK' || reason.trim().length < 10" disabled class="rounded-lg bg-red-700 px-3 py-2 text-white disabled:opacity-50">Unlink and Reset Account</button></div>
                        </form>
                        </dialog>
                    </div>
                @endif
            </article>
        @empty
            <p class="text-sm">No historical associations.</p>
        @endforelse
        {{ $associations->links() }}
    </section>
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Association audit history</h2>
        @forelse($history as $event)
            @php($details = json_decode($event->details, true))
            <div class="rounded-lg border bg-white p-3 text-sm">
                <p>{{ $event->action }} · {{ $event->created_at }} · Actor #{{ $event->actor_id ?? 'Onboarding' }}</p>
                <p>Employee #{{ $details['user_id'] ?? 'Pending' }} · Historical identity #{{ $details['legacy_user_id'] ?? 'None' }} · Reference #{{ $details['reference'] }}</p>
                <p>{{ $details['previous_status'] ?? 'New' }} to {{ $details['status'] }}</p>
                @if($details['evidence'])<p class="break-words">{{ $details['evidence'] }}</p>@endif
            </div>
        @empty
            <p class="text-sm">No association activity.</p>
        @endforelse
        {{ $history->links() }}
    </section>
</div>
@endsection

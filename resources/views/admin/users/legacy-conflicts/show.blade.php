@extends('layouts.docroute')
@section('title', 'Legacy Account Conflict')
@section('content')
<a class="text-blue-700 hover:underline" href="{{ route('admin.legacy-conflicts.index') }}">Back to conflicts</a>
<h1 class="my-4 text-2xl font-bold">Legacy Account Conflict #{{ $row->id }}</h1>
@include('admin.migration-review.feedback')
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <section class="rounded-xl border bg-white p-4">
        <h2 class="font-semibold">Historical account</h2>
        <p>{{ $legacy->fname }} {{ $legacy->mname }} {{ $legacy->lname }}</p>
        <p>{{ $legacy->designation }} · {{ $legacy->department }}</p>
        <p>{{ $legacy->isgroup ? 'Group' : 'Individual' }} · Legacy #{{ $legacy->id }}</p>
    </section>
    <section class="rounded-xl border bg-white p-4">
        <h2 class="font-semibold">Associated account</h2>
        <p>{{ $holder->name }}</p><p class="break-all">{{ $holder->email }}</p>
        <p>{{ $holder->designation }} · {{ $holder->department?->name }}</p>
        <p>{{ $holder->is_active ? 'Active' : 'Inactive' }} · Associated {{ $association->linked_at }}</p>
    </section>
    <section class="rounded-xl border bg-white p-4">
        <h2 class="font-semibold">Requesting account</h2>
        <p>{{ $requester->name }}</p><p class="break-all">{{ $requester->email }}</p>
        <p>Submitted {{ $profile['first_name'] ?? '' }} {{ $profile['middle_initial'] ?? '' }} {{ $profile['last_name'] ?? '' }}</p>
        <p>{{ $profile['designation'] ?? '' }} · {{ $submittedDepartment }}</p>
        <p>{{ $row->attempts }} attempts · First {{ $row->first_detected_at }} · Latest {{ $row->last_detected_at }}</p>
    </section>
</div>
<section class="my-5 rounded-xl border bg-white p-4">
    <h2 class="font-semibold">Resolution · {{ ucfirst($row->status) }}</h2>
    @if($row->resolved_at)<p>{{ $row->resolution_method }} · {{ $row->resolved_at }} · {{ $row->reason }}</p>@endif
    @if($row->status === 'unresolved')
        <p class="mt-2 text-sm">Review the evidence before changing the association.</p>
        <div class="mt-4 flex flex-wrap gap-3" x-data="{ reason: '', confirmation: '', password: '' }">
            <button type="button" class="rounded-lg bg-red-700 px-4 py-2 text-white" @click="$refs.reset.showModal()">{{ $holder->isAdmin() ? 'Unlink Previous Records' : 'Unlink and Reset Account' }}</button>
            <dialog x-ref="reset" class="profile-dialog" aria-labelledby="reset-conflict-title">
                <h3 class="text-lg font-semibold" id="reset-conflict-title">{{ $holder->isAdmin() ? 'Unlink Previous Records?' : 'Unlink and Reset Account?' }}</h3>
                <p class="my-3 text-sm">
                    @if($holder->isAdmin())
                        This action releases the previous DocRoute account for linking.
                    @else
                        This action releases the previous DocRoute account and resets the employee profile details.
                    @endif
                </p>
                <form method="POST" action="{{ route('admin.legacy-conflicts.reset', $row->id) }}" class="space-y-3" data-auth-form>
                    @csrf
                    <label class="block">Reason<textarea name="reason" x-model="reason" required maxlength="1000" class="block w-full rounded-lg"></textarea></label>
                    <label class="block">Type UNLINK to confirm<input name="unlink_confirmation" x-model="confirmation" placeholder="Type UNLINK" required class="block w-full rounded-lg"></label>
                    <label class="block">Administrator password<input name="current_password" x-model="password" type="password" autocomplete="current-password" required class="block w-full rounded-lg"></label>
                    <button type="button" @click="$refs.reset.close()" class="rounded-lg border px-3 py-2">Cancel</button>
                    <button type="submit" data-loading-label="Resetting..." :disabled="confirmation !== 'UNLINK' || !reason.trim() || !password" disabled class="rounded-lg bg-red-700 px-3 py-2 text-white disabled:opacity-50">{{ $holder->isAdmin() ? 'Unlink Previous Records' : 'Unlink and Reset Account' }}</button>
                </form>
            </dialog>
            <form method="POST" action="{{ route('admin.legacy-conflicts.dismiss', $row->id) }}" data-auth-form class="flex flex-wrap items-end gap-2">
                @csrf<label>Dismissal reason<input name="reason" required maxlength="1000" class="block rounded-lg"></label>
                <button data-loading-label="Dismissing..." class="rounded-lg border px-3 py-2">Dismiss Conflict</button>
            </form>
        </div>
    @endif
</section>
<h2 class="font-semibold">Association history</h2>
@forelse($history as $event)
    <p class="mt-1 text-sm">{{ $event->created_at }} · {{ $event->action }} · Actor #{{ $event->actor_id ?? 'System' }}</p>
@empty<p class="text-sm">No recorded events for this association.</p>@endforelse
@endsection

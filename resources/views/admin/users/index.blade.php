@extends('layouts.docroute')
@section('title', 'Users')
@section('content')
<x-management-heading title="Users" :create-route="route('admin.users.create')" />
<a class="mb-4 inline-block text-sm font-medium text-blue-700 hover:underline" href="{{ route('admin.users.google-onboarding') }}">Google Onboarding Review</a>
<a class="mb-4 ml-3 inline-block text-sm font-medium text-blue-700 hover:underline" href="{{ route('admin.legacy-conflicts.index') }}">Legacy Account Conflicts</a>
<form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
    <label class="text-sm">Search accounts<input class="mt-1 block rounded-lg border-slate-300" name="search" value="{{ $search }}"></label>
    <label class="text-sm">Authentication status<select class="mt-1 block rounded-lg border-slate-300" name="transition">
        <option value="">All statuses</option>
        @foreach(['legacy' => 'Legacy Login', 'pending' => 'Email Pending', 'verified' => 'Email Verified', 'google' => 'Google Linked', 'inactive' => 'Inactive', 'review' => 'Requires Review'] as $value => $label)
            <option value="{{ $value }}" @selected($transition === $value)>{{ $label }}</option>
        @endforeach
    </select></label>
    <label class="text-sm">Previous records<select name="previous" class="mt-1 block rounded-lg border-slate-300"><option value="">All users</option>
@foreach(['linked' => 'Linked', 'unlinked' => 'Not linked', 'conflict' => 'Unresolved conflict', 'incomplete' => 'Profile incomplete'] as $value => $label)
<option value="{{ $value }}" @selected(request('previous') === $value)>{{ $label }}</option>
@endforeach</select></label>
<button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Filter</button>
</form>
<div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
<table class="w-full text-left text-sm"><caption class="sr-only">Employee and administrator accounts</caption><thead class="bg-slate-100 text-slate-600"><tr><th class="p-4">Account</th><th class="p-4">Department</th><th class="p-4">Role</th><th class="p-4">Status</th><th class="p-4">Previous Records</th><th class="p-4">Actions</th></tr></thead><tbody class="divide-y divide-slate-100">
@forelse($users as $user)
<tr><td class="p-4"><p class="font-medium">{{ $user->name }}</p><p class="text-slate-500">{{ $user->hasPlaceholderEmail() ? 'Email unset' : $user->email }}</p></td><td class="p-4">{{ $user->department?->display_name ?? 'Unassigned' }} @if($user->department && !$user->department->is_active)<span class="text-xs text-slate-500">(inactive)</span>@endif</td><td class="p-4">{{ ucfirst($user->role) }}</td><td class="p-4"><x-status-badge :active="$user->is_active" />
@if($user->google_id)<p class="mt-1 text-xs text-slate-600">Google Linked</p>
@elseif($user->email_pending)<p class="mt-1 text-xs text-slate-600">Email Pending</p>
@elseif($user->legacy_enabled)<p class="mt-1 text-xs text-slate-600">Legacy Login</p>
@elseif($user->hasPlaceholderEmail())<p class="mt-1 text-xs text-slate-600">Requires Review</p>
@elseif($user->email_verified_at)<p class="mt-1 text-xs text-slate-600">Email Verified</p>@endif</td><td class="p-4"><span>{{ $user->previous_linked ? 'Linked' : 'Not Linked' }}</span>
@if($user->previous_conflicts)<span class="block text-xs text-amber-800">Conflict</span>@endif
@if(!$user->hasCompleteProfile())<span class="block text-xs text-slate-600">Profile Incomplete</span>@endif
</td><td class="p-4"><a href="{{ route('admin.users.edit', $user) }}" class="inline-block rounded-lg px-3 py-3 font-medium text-blue-700 hover:bg-blue-50" aria-label="Edit {{ $user->name }}">Edit</a></td></tr>
@empty<tr><td colspan="6" class="p-10 text-center text-slate-500">No accounts found.</td></tr>@endforelse
</tbody></table></div><div class="mt-5">{{ $users->links() }}</div>
@endsection

@extends('layouts.docroute')
@section('title', 'Migration Review')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Migration Review</h1>
        <a class="text-blue-700 hover:underline" href="{{ route('admin.legacy-documents.exceptions') }}">Orphan logs</a>
    </div>
    @include('admin.migration-review.feedback')
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Documents requiring review</h2>
        @forelse($documents as $document)
            <a class="block rounded-lg border bg-white p-3 text-blue-700 hover:underline" href="{{ route('admin.migration-review.show', $document) }}">{{ $document->tracking_number }} · {{ $document->title }}</a>
        @empty
            <p>No documents require routing review.</p>
        @endforelse
        {{ $documents->links() }}
    </section>
    <section class="space-y-3">
        <h2 class="text-lg font-semibold">Historical identities</h2>
        @foreach($identities as $identity)
            <article class="rounded-lg border bg-white p-4">
                <h3 class="font-semibold">#{{ $identity->id }} {{ $identity->fname }} {{ $identity->mname }} {{ $identity->lname }}</h3>
                <p class="text-sm">{{ $identity->department }} · {{ $identity->designation }} · {{ $identity->status }} · {{ ucfirst($identity->state) }}</p>
                <p class="text-sm">PALECO ID {{ $identity->paleco_user_id }} · {{ $identity->paleco_username }} · v2 account #{{ $identity->user_id }}</p>
                @if($identity->state === 'unverified' && !$identity->legacy_login_enabled && !$identity->legacy_credential_migrated_at && \App\Services\LegacyAuthentication::eligibleStatus($identity->status))
                    <details class="mt-2">
                        <summary class="cursor-pointer text-blue-700">Review employee mapping</summary>
                        <form method="POST" action="{{ route('admin.migration-review.identity', $identity->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                            @csrf
                            <label class="text-sm">Verified employee email<input class="mt-1 w-full rounded-lg border-slate-300" type="email" name="email" required></label>
                            <label class="text-sm">Action<select class="mt-1 w-full rounded-lg border-slate-300" name="mode"><option value="link">Link existing account</option><option value="provision">Provision this employee</option></select></label>
                            <label class="text-sm">Administrator password for provisioning<input class="mt-1 w-full rounded-lg border-slate-300" type="password" name="current_password" autocomplete="current-password"></label>
                            <label class="text-sm"><input type="checkbox" name="verified_ownership" value="1"> I independently verified email ownership for provisioning.</label>
                            @include('admin.migration-review.confirmation', ['button' => 'Approve identity', 'label' => 'Authoritative employee evidence reference'])
                        </form>
                    </details>
                @elseif($identity->legacy_login_enabled || $identity->legacy_credential_migrated_at)
                    <a class="mt-2 inline-block text-sm text-blue-700 underline" href="{{ route('admin.users.edit', $identity->user_id) }}">Manage authentication transition</a>
                @endif
            </article>
        @endforeach
        {{ $identities->links() }}
    </section>
</div>
@endsection

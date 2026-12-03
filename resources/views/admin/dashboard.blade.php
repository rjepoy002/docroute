@extends('layouts.docroute')
@section('title', 'Dashboard')
@section('content')
    <div class="mb-8">
        <p class="text-xs font-semibold uppercase tracking-widest text-blue-600">Administration workspace</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Administrator Dashboard</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">Welcome, <span data-current-user-name>{{ auth()->user()->name }}</span>. Here's an overview of your organization.</p>
    </div>
    <section aria-labelledby="organization-heading">
        <h2 id="organization-heading" class="mb-4 text-base font-semibold text-slate-900">Organization Overview</h2>
        <div class="grid gap-4 sm:grid-cols-3 lg:gap-6">
            @foreach([['Total Users', $totalUsers, 'users'], ['Active Users', $activeUsers, 'completed'], ['Total Departments', $totalDepartments, 'building'], ['Identities awaiting mapping', $awaitingIdentity, 'users']] as [$label, $count, $icon])
                <article class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex items-center justify-between gap-3"><h3 class="text-sm font-medium text-slate-500">{{ $label }}</h3><span class="rounded-lg bg-blue-50 p-2.5 text-blue-600"><x-docroute-icon :name="$icon" /></span></div>
                    <p class="mt-4 text-3xl font-bold tabular-nums text-slate-900">{{ number_format($count) }}</p>
                </article>
            @endforeach
        </div>
    </section>
    <section class="mt-8" aria-labelledby="organization-documents-heading">
        <h2 id="organization-documents-heading" class="mb-4 text-base font-semibold">Organization Document Overview</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach(['Total Documents' => $organizationDocuments->total, 'Open Documents' => $organizationDocuments->open_count, 'Closed Documents' => $organizationDocuments->closed_count, 'Documents Requiring Review' => $organizationDocuments->review_count] as $label => $count)
                <article class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h3 class="text-sm font-medium text-slate-500">{{ $label }}</h3>
                    <p class="mt-3 text-3xl font-bold tabular-nums">{{ number_format((int) $count) }}</p>
                </article>
            @endforeach
        </div>
    </section>
    <section class="mt-8" aria-labelledby="historical-routing-heading">
        <h2 id="historical-routing-heading" class="mb-4 font-semibold">Outstanding historical routing</h2>
        <table class="w-full rounded-lg bg-white text-left text-sm">
            <thead><tr><th class="p-3">State</th><th>Linked</th><th>Unlinked</th><th>Source inactive</th></tr></thead>
            <tbody>
                @foreach(['pending', 'received', 'returned'] as $state)
                    @php($queue = $historicalRouting->get($state))
                    <tr class="border-t"><th class="p-3">{{ ucfirst($state) }}</th><td>{{ (int) $queue?->linked }}</td><td>{{ (int) $queue?->total - (int) $queue?->linked }}</td><td>{{ (int) $queue?->source_inactive }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </section>
    @include('dashboard.document-overview')
    @include('dashboard.recent-documents')
@endsection

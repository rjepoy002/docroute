    <section class="mt-5 space-y-4 border-t border-slate-200 pt-4" aria-labelledby="connected-accounts-heading">
        <h3 id="connected-accounts-heading" class="font-semibold">Connected Accounts</h3>
        @if($profileUser->google_id)
            <div class="flex items-start gap-3">
                <x-google-icon />
                <div class="min-w-0"><h4 class="text-sm font-semibold">Google Account</h4>
                    <p class="break-all text-sm text-slate-600">{{ $profileUser->email }}</p>
                    <p class="text-xs font-medium text-slate-600">{{ $profileUser->email_verified_at ? 'Verified' : 'Verification required' }}</p>
                </div>
            </div>
        @endif
        <div class="flex items-start gap-3">
            <x-docroute-icon name="archive" />
            <div class="min-w-0"><h4 class="text-sm font-semibold">Previous DocRoute Records</h4>
                @if($connectedLegacy)
                    <p class="text-sm font-semibold">{{ $historicalName }}</p>
                    <p class="text-xs text-slate-600">{{ $connectedLegacy->designation }} · {{ $historicalDepartment }}</p>
                    <p class="mt-1 text-xs font-medium text-emerald-700">Linked</p>
                    <p class="mt-1 text-sm text-slate-600">Your previous documents and routing history are linked to your current DocRoute account.</p>
                    <button type="button" data-open-unlink-records class="mt-2 inline-flex items-center gap-2 rounded-lg border border-red-200 px-3 py-2 text-sm font-medium text-red-800 hover:bg-red-50"><x-docroute-icon name="unlink" />Unlink Previous Records</button>
                @else
                    <p class="text-xs font-medium text-slate-600">Not linked</p>
                    <p class="mt-1 text-sm text-slate-600">Find and confirm your previous DocRoute account.</p>
                    <a data-legacy-picker aria-controls="profile-legacy-suggestions" aria-expanded="false" class="mt-2 inline-block rounded-lg border px-3 py-2 text-sm font-medium text-blue-700" href="{{ route('profile.legacy-picker') }}">Link Account</a>
                    <div id="profile-legacy-suggestions" class="mt-3" hidden></div>
                @endif
            </div>
        </div>
    </section>

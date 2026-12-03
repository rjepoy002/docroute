@if($connectedLegacy)
    <dialog class="profile-dialog" aria-labelledby="unlink-records-heading" data-unlink-records>
        <h2 id="unlink-records-heading" class="text-xl font-bold">Unlink Previous Records?</h2>
        <div class="mt-4 space-y-1 rounded-lg bg-slate-100 p-3 text-sm">
            <p class="font-semibold">{{ $historicalName }}</p>
            <p>{{ $historicalDepartment }}</p>
            <p>{{ $connectedLegacy->designation }}</p>
        </div>
        <div class="mt-4 space-y-2 text-sm text-slate-700">
            <p>You are about to unlink your previous DocRoute records from your current account.</p>
            <p>Your previous documents and transaction history will no longer be associated with your current account.</p>
            <p>Your Google Sign-In, current profile, and newly created documents will not be affected. No historical records will be deleted.</p>
        </div>
        <form method="POST" action="{{ route('profile.legacy-unlink') }}" class="mt-4 space-y-4">
            @csrf
            <label class="block text-sm font-medium" for="unlink-confirmation">Type UNLINK to confirm.</label>
            <input class="w-full rounded-lg border-slate-300" id="unlink-confirmation" name="unlink_confirmation" placeholder="Type UNLINK" autocomplete="off" required>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" data-cancel-unlink class="rounded-lg border px-4 py-2 text-sm">Cancel</button>
                <button type="submit" class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" disabled>Unlink Records</button>
            </div>
        </form>
    </dialog>
@endif

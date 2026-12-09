<x-guest-layout>
    @fragment('legacy-suggestions')
        <section aria-labelledby="legacy-suggestions-heading">
            <h2 id="legacy-suggestions-heading" class="text-sm font-semibold">Suggested previous DocRoute accounts</h2>
            <x-input-error :messages="$errors->get('candidate')" />
            @if($candidates->isEmpty())
                <p class="mt-2 text-sm text-slate-600" role="status">No matching previous DocRoute accounts found. Please check the last name in your Profile Settings.</p>
            @else
                <form method="POST" action="{{ route('profile.legacy-claim') }}" class="mt-2 space-y-3">
                    @csrf
                    <div class="auth-field">
                        <label for="legacy-candidate">Previous DocRoute account</label>
                        <select id="legacy-candidate" name="candidate" required>
                            <option value="">Choose an account</option>
                            @foreach($candidates as $token => $account)
                                @php($details = array_filter([
                                    trim(implode(' ', array_filter([$account->fname, $account->mname, $account->lname]))),
                                    $departmentNames[$account->department] ?? $account->department,
                                    $account->designation,
                                ], fn ($value) => filled($value)))
                                <option value="{{ $token }}">{{ implode(' ? ', $details) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <p class="text-xs text-slate-600">By linking, you confirm that the selected account belongs to you.</p>
                    <button type="submit" class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white">Confirm and link</button>
                </form>
            @endif
        </section>
    @endfragment
    <a class="auth-link mt-3 block" href="{{ route('dashboard', ['profile' => 'settings']) }}">Back to Profile Settings</a>
</x-guest-layout>

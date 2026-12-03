<div class="grid gap-3">
    @foreach($projection->state === 'pending' ? ['receive', 'decline'] : ['forward', 'close'] as $action)
        <form method="POST" action="{{ route('documents.historical.action', [$document, $action]) }}"
            x-data="{ sending: false }"
            @submit="if (sending || ({{ $action === 'receive' ? 'false' : 'true' }} && !confirm('Continue with this action?'))) { $event.preventDefault() } else { sending = true }"
            class="space-y-3 rounded-lg border border-slate-200 p-3">
            @csrf
            @method('PUT')
            <input type="hidden" name="version" value="{{ $projection->version }}">
            <input type="hidden" name="association_id" value="{{ $association }}">
            @if($action === 'forward')
                @include('documents.destination-fields')
                <label class="block text-sm">Document title <input name="title" value="{{ old('title', $document->title) }}" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300"></label>
            @endif
            @if($action !== 'receive')
                <label class="block text-sm">{{ $action === 'decline' ? 'Decline reason' : ucfirst($action).' remarks' }}
                    <textarea name="{{ $action === 'decline' ? 'reason' : 'remarks' }}" rows="2" maxlength="5000" @required($action !== 'forward') class="mt-1 w-full rounded-lg border-slate-300"></textarea>
                </label>
            @endif
            <button :disabled="sending" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">
                <span x-show="!sending">{{ ucfirst($action) }}</span><span x-cloak x-show="sending">Saving…</span>
            </button>
        </form>
    @endforeach
</div>

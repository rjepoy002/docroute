@php($filterErrors = $errors->hasAny(['status', 'department_id', 'from', 'to', 'priority']))
<dialog id="document-filters" aria-labelledby="document-filter-title" aria-describedby="document-filter-description"
    @if($filterErrors) data-filter-errors @endif
    class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-xl backdrop:bg-slate-950/45">
    <form method="GET" action="{{ $listUrl }}" data-list-form class="p-5 sm:p-6">
        @foreach($preferences + ['search' => $search] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <div class="mb-5 flex items-start justify-between gap-4">
            <div><h2 id="document-filter-title" class="text-lg font-bold">Filter documents</h2><p id="document-filter-description" class="mt-1 text-sm text-slate-600">Refine your document list.</p></div>
            <button type="button" data-cancel-document-filters aria-label="Close filters" class="rounded-lg px-3 py-2 text-lg text-slate-600 hover:bg-slate-100">×</button>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="document-filter-status" class="text-sm font-medium">Status</label>
                <select autofocus id="document-filter-status" name="status" data-applied-value="{{ $advanced['status'] ?? '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    @foreach(['pending', 'received', 'returned', 'closed', 'review'] as $status)
                        <option value="{{ $status }}" @selected(old('status', $advanced['status'] ?? '') === $status)>{{ $status === 'review' ? 'Migration review' : ucfirst($status) }}</option>
                    @endforeach
                </select>
                @error('status')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="document-filter-department" class="text-sm font-medium">Department</label>
                <select id="document-filter-department" name="department_id" data-applied-value="{{ $advanced['department_id'] ?? '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All departments</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected(old('department_id', $advanced['department_id'] ?? '') == $department->id)>{{ $department->display_name }}</option>
                    @endforeach
                </select>
                @error('department_id')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            @foreach(['from' => 'Created from (Manila)', 'to' => 'Created through (Manila)'] as $key => $label)
                <div>
                    <label for="document-filter-{{ $key }}" class="text-sm font-medium">{{ $label }}</label>
                    <input id="document-filter-{{ $key }}" name="{{ $key }}" type="date" data-applied-value="{{ $advanced[$key] ?? '' }}" value="{{ old($key, $advanced[$key] ?? '') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error($key)<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div>
                <label for="document-filter-priority" class="text-sm font-medium">Priority</label>
                <select id="document-filter-priority" name="priority" data-applied-value="{{ $advanced['priority'] ?? '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    <option value="">All priorities</option>
                    @foreach(\App\Support\DocumentPriority::cases() as $priority)
                        <option value="{{ $priority->value }}" @selected(old('priority', $advanced['priority'] ?? '') === $priority->value)>{{ $priority->value }}</option>
                    @endforeach
                </select>
                @error('priority')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4 text-sm font-semibold">
            <a data-list-navigation data-reset-document-filters href="{{ route('documents.'.$category, $preferences + ['search' => $search]) }}" class="rounded-lg px-2 py-2 text-blue-800 hover:bg-blue-50">Reset filters</a>
            <div class="flex gap-2">
                <button type="button" data-cancel-document-filters class="rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50">Cancel</button>
                <button type="submit" data-filter-submit class="rounded-lg bg-blue-700 px-3 py-2 text-white hover:bg-blue-800 disabled:opacity-60">Apply filters</button>
            </div>
        </div>
    </form>
</dialog>

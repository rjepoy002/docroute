@if($document->attachments->isNotEmpty())
    <section class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5" aria-labelledby="attachments-heading">
        <h2 id="attachments-heading" class="font-semibold text-slate-950">Attachments</h2>
        <ul class="mt-2 divide-y divide-slate-100">
            @foreach($document->attachments as $attachment)
                <li class="flex min-w-0 items-center gap-2 py-2 sm:gap-3">
                    <span class="rounded-lg bg-blue-50 p-2 text-blue-800"><x-docroute-icon /></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium [overflow-wrap:anywhere]">{{ $attachment->original_filename }}</p>
                        <p class="text-xs text-slate-600">{{ number_format($attachment->size_bytes / 1024, 1) }} KB</p>
                    </div>
                    <a href="{{ route('documents.attachments.preview', [$document, $attachment]) }}" data-preview-attachment data-preview-mime="{{ $attachment->mime_type }}"
                       data-preview-name="{{ $attachment->original_filename }}" aria-label="Preview {{ $attachment->original_filename }}"
                       class="inline-flex min-h-11 items-center rounded-lg border border-slate-200 px-2 text-blue-800 hover:bg-blue-50 sm:px-3"><x-docroute-icon name="view" /></a>
                    <a href="{{ route('documents.attachments.download', [$document, $attachment]) }}" aria-label="Download {{ $attachment->original_filename }}"
                       class="inline-flex min-h-11 items-center rounded-lg border border-slate-200 px-2 text-blue-800 hover:bg-blue-50 sm:px-3"><x-docroute-icon name="incoming" /></a>
                </li>
            @endforeach
        </ul>
    </section>
    @include('documents.attachment-preview')
@endif


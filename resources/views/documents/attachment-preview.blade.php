<dialog data-attachment-preview aria-labelledby="attachment-preview-title" class="m-auto w-[calc(100%-2rem)] max-w-4xl rounded-xl bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-950/50">
    <div class="mb-3 flex items-start justify-between gap-3">
        <h2 id="attachment-preview-title" data-preview-title class="min-w-0 self-center font-semibold [overflow-wrap:anywhere]">Attachment preview</h2>
        <form method="dialog">
            <button aria-label="Close preview" class="inline-flex min-h-11 items-center rounded-lg border border-slate-200 px-3 text-slate-800 hover:bg-slate-50" autofocus><x-docroute-icon name="close" /></button>
        </form>
    </div>
    <div data-preview-content></div>
    <a data-preview-open class="mt-3 inline-block text-sm font-medium text-blue-800 hover:underline" target="_blank" rel="noopener">Open in a new tab</a>
</dialog>


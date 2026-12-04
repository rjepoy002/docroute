@extends('layouts.docroute')
@section('title', 'Create Document')
@section('content')
@php
    $field = 'mt-1 block min-h-11 w-full min-w-0 rounded-lg border-slate-300 text-sm';
    $panel = 'space-y-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-5';
    $secondary = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50';
    $primary = 'inline-flex min-h-11 items-center justify-center rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60';
    $accept = implode(',', config('document-attachments.mime_types'));
@endphp
<header class="mb-5">
    <h1 class="text-2xl font-bold">Create document</h1>
    <p class="mt-1 text-sm text-slate-600">Prepare and route a document to a PALECO employee.</p>
</header>
<form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="max-w-4xl space-y-4"
      data-paperless-create data-max-files="{{ config('document-attachments.max_files') }}"
      data-max-file-bytes="{{ config('document-attachments.max_file_kib') * 1024 }}"
      data-max-total-bytes="{{ config('document-attachments.max_total_kib') * 1024 }}"
      data-mime-types="{{ $accept }}">
    @csrf
    <input type="hidden" name="creation_token" value="{{ old('creation_token', (string) \Illuminate\Support\Str::uuid()) }}">
    <section class="{{ $panel }}" aria-labelledby="document-info-heading">
        <h2 id="document-info-heading" class="font-semibold">Document information</h2>
        <label class="block text-sm font-medium">Document title
            <input name="title" value="{{ old('title') }}" required maxlength="255" class="{{ $field }}">
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block text-sm font-medium">Document type <span class="font-normal text-slate-500">(optional)</span>
                <select name="document_type" class="{{ $field }}">
                    <option value="">Select type</option>
                    @foreach(['Memorandum', 'Letter', 'Request', 'Report', 'Others'] as $type)
                        <option @selected(old('document_type') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-medium">Priority
                <select name="priority" class="{{ $field }}">
                    @foreach(['Normal', 'High', 'Urgent'] as $priority)
                        <option @selected(old('priority', 'Normal') === $priority)>{{ $priority }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <label class="block text-sm font-medium">Description <span class="font-normal text-slate-500">(optional)</span>
            <textarea name="description" rows="2" maxlength="10000" class="{{ $field }}">{{ old('description') }}</textarea>
        </label>
    </section>

    <section class="{{ $panel }}" aria-labelledby="create-attachments-heading">
        <h2 id="create-attachments-heading" class="font-semibold">Attachments <span class="text-sm font-normal text-slate-500">(optional)</span></h2>
        <p class="text-sm text-slate-600">You may send a document without attachments.</p>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-take-photo class="{{ $secondary }}"><x-docroute-icon name="camera" /> Take Photo</button>
            <button type="button" data-pick-files class="{{ $secondary }}"><x-docroute-icon name="outgoing" /> Upload File</button>
            <input type="file" data-files hidden multiple accept="{{ $accept }},.pdf,.jpeg,.jpg,.png,.webp">
            <input type="file" data-camera-fallback hidden accept="image/*" capture="environment">
        </div>
        <p hidden data-attachment-message role="status" class="text-sm text-slate-700"></p>
        <p hidden data-attachment-count aria-live="polite" class="text-sm font-medium"></p>
        <ul data-attachment-list class="divide-y divide-slate-100"></ul>
        <template data-attachment-row>
            <li class="flex min-w-0 items-center gap-2 py-2 sm:gap-3">
                <span data-file-icon class="rounded-lg bg-blue-50 p-2 text-blue-800"><x-docroute-icon /></span>
                <img data-file-thumbnail hidden class="h-9 w-9 rounded-lg object-cover" alt="">
                <span class="min-w-0 flex-1">
                    <span data-file-name class="block text-sm font-medium [overflow-wrap:anywhere]"></span>
                    <span data-file-size class="block text-xs text-slate-600"></span>
                </span>
                <button type="button" data-file-preview aria-label="Preview attachment" class="{{ $secondary }}"><x-docroute-icon name="view" /></button>
                <button type="button" data-file-remove aria-label="Remove attachment" class="{{ $secondary }}"><x-docroute-icon name="close" /></button>
            </li>
        </template>
    </section>

    <section class="{{ $panel }}" aria-labelledby="routing-info-heading">
        <h2 id="routing-info-heading" class="font-semibold">Routing information</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="min-w-0">
                <label for="department_id" class="block text-sm font-medium">Destination department</label>
                <select id="department_id" name="department_id" required class="{{ $field }}">
                    <option value="">Select department</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected(in_array(old('department_id'), [$department->id, (string) $department->id], true))>{{ $department->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div data-recipient-picker class="min-w-0">
                <label for="recipient_name" class="block text-sm font-medium">Recipient employee</label>
                <input type="hidden" name="recipient_id" data-selected="{{ is_scalar(old('recipient_id')) ? old('recipient_id') : '' }}">
                <div class="relative">
                    <input id="recipient_name" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false"
                           aria-controls="recipient-options" placeholder="Select recipient" autocomplete="off" required
                           class="{{ $field }} pr-11 placeholder:text-slate-600 disabled:bg-slate-100" disabled>
                    <button type="button" data-recipient-toggle tabindex="-1" aria-label="Toggle recipient options" aria-controls="recipient-options"
                            class="absolute inset-y-0 right-0 grid w-11 place-items-center text-slate-600 disabled:text-slate-400" disabled>
                        <x-docroute-icon name="chevron-right" class="h-4 w-4 rotate-90" />
                    </button>
                    <div data-recipient-popup hidden class="absolute inset-x-0 top-full z-20 mt-1 rounded-lg border border-slate-200 bg-white shadow-lg">
                        <ul id="recipient-options" role="listbox" aria-label="Recipient employees" class="max-h-56 overflow-y-auto overscroll-contain py-1"></ul>
                        <p data-recipient-empty role="status" hidden class="px-3 py-2 text-sm text-slate-600">No matching employees</p>
                    </div>
                </div>
                <template data-recipient-options>
                    @foreach($recipients as $recipient)
                        <option value="{{ $recipient->id }}" data-department="{{ $recipient->department_id }}">{{ $recipient->name }}</option>
                    @endforeach
                </template>
            </div>
        </div>
        <label class="block text-sm font-medium">Sending remarks <span class="font-normal text-slate-500">(optional)</span>
            <textarea name="remarks" rows="2" maxlength="5000" class="{{ $field }}">{{ old('remarks') }}</textarea>
        </label>
    </section>

    <div data-send-errors role="alert" tabindex="-1" @if($errors->isEmpty()) hidden @endif class="rounded-lg bg-red-50 p-3 text-sm text-red-800">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
    <div class="flex flex-wrap gap-2">
        <button class="{{ $primary }}">Send Document</button>
        <a href="{{ route('documents.outgoing') }}" class="{{ $secondary }}">Cancel</a>
    </div>
    <noscript><p class="text-sm text-slate-700">Enable JavaScript to select a recipient and confirm sending.</p></noscript>
</form>
<dialog data-send-dialog aria-labelledby="confirm-send-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-xl bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-950/50 sm:p-5">
    <h2 id="confirm-send-heading" class="font-semibold">Confirm document routing</h2>
    <dl class="mt-3 grid grid-cols-[auto,minmax(0,1fr)] gap-x-4 gap-y-1 text-sm">
        <dt class="text-slate-600">Document</dt><dd data-summary="title" class="font-medium [overflow-wrap:anywhere]"></dd>
        <dt class="text-slate-600">Department</dt><dd data-summary="department_id" class="font-medium [overflow-wrap:anywhere]"></dd>
        <dt class="text-slate-600">Recipient</dt><dd data-summary="recipient_id" class="font-medium [overflow-wrap:anywhere]"></dd>
        <dt class="text-slate-600">Priority</dt><dd data-summary="priority" class="font-medium"></dd>
        <dt data-summary-count-label class="text-slate-600">Attachments</dt><dd data-summary-count class="font-medium"></dd>
    </dl>
    <div class="mt-4 flex flex-wrap justify-end gap-2">
        <button type="button" data-cancel-send class="{{ $secondary }}" autofocus>Cancel</button>
        <button type="button" data-confirm-send class="{{ $primary }}">Confirm &amp; Send</button>
    </div>
</dialog>
<dialog data-camera-dialog aria-labelledby="camera-heading" class="m-auto w-[calc(100%-2rem)] max-w-2xl rounded-xl bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-950/50">
    <div class="mb-3 flex items-center justify-between gap-2">
        <h2 id="camera-heading" class="font-semibold">Capture a document page</h2>
        <button type="button" data-close-camera aria-label="Close camera" class="{{ $secondary }}"><x-docroute-icon name="close" /></button>
    </div>
    <p data-camera-status aria-live="polite" class="mb-2 text-sm text-slate-600"></p>
    <div data-live-camera hidden class="relative overflow-hidden rounded-lg bg-slate-900">
        <video muted playsinline class="block max-h-[55dvh] w-full object-contain"></video>
        <div aria-hidden="true" class="pointer-events-none absolute inset-[10%] rounded border-2 border-dashed border-white/80"></div>
    </div>
    <img data-captured-photo hidden alt="Captured document page" class="mx-auto max-h-[55dvh] max-w-full rounded-lg object-contain">
    <div class="mt-3 flex flex-wrap justify-end gap-2">
        <button type="button" data-native-camera class="{{ $secondary }}">Use device camera or photo library</button>
        <button type="button" data-switch-camera hidden class="{{ $secondary }}">Switch Camera</button>
        <button type="button" data-capture hidden class="{{ $primary }}">Capture</button>
        <button type="button" data-retake hidden class="{{ $secondary }}">Retake</button>
        <button type="button" data-use-photo hidden class="{{ $primary }}">Use Photo</button>
    </div>
</dialog>
@include('documents.attachment-preview')
@endsection

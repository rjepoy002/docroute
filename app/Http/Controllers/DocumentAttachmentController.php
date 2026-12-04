<?php

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentAttachmentController extends Controller
{
    public function preview(Document $document, string $attachment): StreamedResponse
    {
        return $this->serve($document, $attachment, 'inline');
    }

    public function download(Document $document, string $attachment): StreamedResponse
    {
        return $this->serve($document, $attachment, 'attachment');
    }

    private function serve(Document $document, string $id, string $disposition): StreamedResponse
    {
        Gate::authorize('view', $document);
        $attachment = $document->attachments()->whereKey($id)->firstOrFail();
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->storage_path), 404);

        return $disk->response($attachment->storage_path, $attachment->original_filename, [
            'Content-Type' => $attachment->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $disposition);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentAttachment;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class DocumentAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private array $payload;

    private User $sender;

    private User $recipient;

    private User $outsider;

    private array $temporaryUploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $department = Department::create(['name' => 'Office', 'code' => 'OFF', 'is_active' => true]);
        [$this->sender, $this->recipient, $this->outsider] = User::factory()->count(3)->create(['department_id' => $department->id]);
        $this->payload = [
            'title' => 'Office memorandum', 'priority' => 'High',
            'department_id' => $department->id, 'recipient_id' => $this->recipient->id,
            'creation_token' => (string) Str::uuid(),
        ];
    }

    private function pdf(): UploadedFile
    {
        return $this->file('office.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
    }

    private function file(string $name, string $contents): UploadedFile
    {
        $file = UploadedFile::fake()->createWithContent($name, $contents);
        $this->temporaryUploads[] = $file;

        return new UploadedFile($file->getPathname(), $name, 'application/pdf', null, true);
    }

    private function submit(array $extra)
    {
        return $this->actingAs($this->sender)->post(route('documents.store'), array_replace($this->payload, $extra), ['Accept' => 'application/json']);
    }

    public function test_private_attachments_follow_document_access_and_duplicate_requests_reuse_the_document(): void
    {
        for ($submission = 0; $submission < 2; $submission++) {
            $this->submit(['attachments' => [$this->pdf()]])->assertOk()->assertJsonStructure(['redirect']);
        }
        $document = Document::sole();
        $attachment = $document->attachments()->sole();
        $this->assertSame('High', $document->priority);
        $this->assertNull($document->document_type);
        Storage::disk('local')->assertExists($attachment->storage_path);
        $this->actingAs($this->outsider)->get(route('documents.show', $document))->assertOk()
            ->assertViewHas('registryOnly', true)->assertDontSee($attachment->original_filename)
            ->assertDontSee(route('documents.attachments.preview', [$document, $attachment]), false);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        foreach (['preview', 'download'] as $action) {
            $url = route('documents.attachments.'.$action, [$document, $attachment]);
            $this->actingAs($this->outsider)->get($url)->assertForbidden();
            $this->getJson($url)->assertForbidden()->assertDontSee($attachment->original_filename);
            $this->actingAs($this->recipient)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $this->assertNull($document->currentRoute->fresh()->seen_at);
        $second = app(DocumentWorkflow::class)->create($this->sender, array_replace($this->payload, ['creation_token' => null]));
        $this->actingAs($this->sender)->get(route('documents.attachments.preview', [$second, $attachment]))->assertNotFound();
        $this->get(route('documents.show', $second))->assertDontSee('attachments-heading');

        $workflow = app(DocumentWorkflow::class);
        $workflow->transition($this->recipient, $document, 'receive', ['route_id' => $document->current_route_id]);
        $workflow->transition($this->recipient, $document->fresh(), 'forward', [
            'route_id' => $document->fresh()->current_route_id, 'department_id' => $this->outsider->department_id,
            'recipient_id' => $this->outsider->id,
        ]);
        $this->actingAs($this->outsider)->get(route('documents.show', $document))->assertOk()->assertSee('office.pdf');
        $this->get(route('documents.attachments.download', [$document, $attachment]))->assertOk()->assertDownload('office.pdf');
        $this->assertDatabaseCount('document_attachments', 1);
        $this->assertSame(Storage::disk('local')->get($attachment->storage_path), $this->pdf()->get());
    }

    public function test_mixed_uploads_preserve_source_order_and_detect_mime_from_content(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/sZsAAAAASUVORK5CYII=');
        $this->submit([
            'attachments' => [$this->pdf(), $this->file('one.png', $png), $this->file('two.png', $png)],
            'attachment_sources' => ['upload', 'camera', 'upload'],
            'attachment_count' => 3,
        ])->assertOk();
        $files = Document::sole()->attachments;
        $this->assertSame(['application/pdf', 'image/png', 'image/png'], $files->pluck('mime_type')->all());
        $this->assertSame(['upload', 'camera', 'upload'], $files->pluck('source')->all());
        $this->assertSame([1, 2, 3], $files->pluck('display_order')->all());
    }

    public function test_unsupported_oversized_excess_and_incomplete_uploads_are_rejected(): void
    {
        $this->submit(['attachments' => [$this->file('forged.pdf', "<?php echo 'not a PDF';")]])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        config(['document-attachments.max_file_kib' => 1]);
        $this->submit(['attachments' => [UploadedFile::fake()->createWithContent('large.pdf', "%PDF-1.4\n".str_repeat(' ', 2048))]])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        config(['document-attachments.max_total_kib' => 1]);
        $this->submit(['attachments' => [
            UploadedFile::fake()->createWithContent('one.pdf', "%PDF-1.4\n".str_repeat(' ', 600)),
            UploadedFile::fake()->createWithContent('two.pdf', "%PDF-1.4\n".str_repeat(' ', 600)),
        ]])->assertUnprocessable()->assertJsonValidationErrors('attachments');
        config(['document-attachments.max_files' => 1]);
        $this->submit(['attachments' => [$this->pdf(), $this->pdf()]])->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->submit(['attachment_count' => 1])->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_attachment_database_failure_rolls_back_routing_and_removes_staged_files(): void
    {
        DocumentAttachment::creating(fn () => throw new RuntimeException('Attachment database failure'));
        try {
            app(DocumentWorkflow::class)->create($this->sender, $this->payload + ['attachments' => [$this->pdf()]]);
            $this->fail('Expected attachment persistence to fail.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Attachment database failure', $failure->getMessage());
        } finally {
            DocumentAttachment::flushEventListeners();
            DocumentAttachment::clearBootedModels();
        }
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseCount('document_events', 0);
        $this->assertDatabaseCount('document_attachments', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_storage_failure_removes_files_staged_before_the_failure(): void
    {
        $disk = Storage::disk('local');
        $failingDisk = \Mockery::mock($disk);
        $failingDisk->shouldReceive('putFileAs')->once()->andReturnUsing(fn (...$args) => $disk->putFileAs(...$args));
        $failingDisk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::set('local', $failingDisk);
        try {
            app(DocumentWorkflow::class)->create($this->sender, $this->payload + ['attachments' => [$this->pdf(), $this->pdf()]]);
            $this->fail('Expected private storage to fail.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Could not store the document attachment.', $failure->getMessage());
        }
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseCount('document_attachments', 0);
        $this->assertSame([], $disk->allFiles());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentEvent;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class BulkDocumentRoutingTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;

    private User $recipient;

    protected function setUp(): void
    {
        parent::setUp();
        $department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        [$this->sender, $this->recipient] = User::factory()->count(2)->create(['department_id' => $department->id]);
    }

    private function send(string $title, ?User $recipient = null): Document
    {
        $recipient ??= $this->recipient;

        return app(DocumentWorkflow::class)->create($this->sender, [
            'title' => $title, 'department_id' => $recipient->department_id, 'recipient_id' => $recipient->id,
        ]);
    }

    private function token(Document $document): string
    {
        return "native:{$document->id}:route:{$document->current_route_id}";
    }

    public function test_incoming_selects_only_eligible_rows_on_its_page_and_create_remains_in_the_sidebar(): void
    {
        $offPage = $this->send('Earlier memo');
        foreach (range(1, 10) as $number) {
            $this->send("Memo $number");
        }
        $alreadyReceived = $this->send('Already received');
        app(DocumentWorkflow::class)->transition($this->recipient, $alreadyReceived, 'receive', ['route_id' => $alreadyReceived->current_route_id]);

        $firstPage = $this->actingAs($this->recipient)->get(route('documents.incoming', ['per_page' => 10, 'sort' => 'activity']))->assertOk();
        $firstPage->assertSee('data-bulk-select-all', false)->assertSee('data-bulk-toolbar hidden', false)
            ->assertSee($alreadyReceived->tracking_number)->assertDontSee($this->token($alreadyReceived))
            ->assertDontSee($this->token($offPage));
        $this->assertSame(9, substr_count($firstPage->getContent(), 'data-bulk-document value='));
        $this->get(route('documents.incoming', ['per_page' => 10, 'page' => 2, 'sort' => 'activity']))
            ->assertOk()->assertSee($this->token($offPage));
        $this->assertNull($offPage->currentRoute->fresh()->seen_at);

        foreach (['index', 'incoming', 'outgoing', 'pending', 'historical'] as $folder) {
            $response = $this->get(route('documents.'.$folder))->assertOk();
            $this->assertSame(1, substr_count($response->getContent(), 'href="'.route('documents.create').'"'));
            if ($folder !== 'incoming') {
                $response->assertDontSee('data-bulk-document', false)->assertDontSee('data-bulk-toolbar', false);
            }
        }
        $this->get(route('documents.create'))->assertOk()->assertSee('Send Document');
    }

    public function test_bulk_receive_is_partial_and_replays_cannot_duplicate_history_or_disclose_unauthorized_records(): void
    {
        $stale = $this->send('Stale memo');
        $first = $this->send('Ready memo A');
        $second = $this->send('Ready memo B');
        $outsider = User::factory()->create(['department_id' => $this->recipient->department_id]);
        $restricted = $this->send('Private memo', $outsider);
        $workflow = app(DocumentWorkflow::class);
        $workflow->transition($this->recipient, $stale, 'receive', ['route_id' => $stale->current_route_id]);
        $context = '/documents/incoming?search=memo&sort=oldest&per_page=10&page=1';
        $endpoint = route('documents.bulk-receive', ['return_to' => $context]);
        $selection = array_map($this->token(...), [$stale, $first, $restricted, $second]);

        $this->actingAs($this->recipient)->postJson($endpoint, ['documents' => $selection])
            ->assertOk()->assertExactJson(['redirect' => url($context)])
            ->assertSessionHas('document_bulk_result', fn ($result) => $result['processed'] === 2 && $result['skipped'] === 2 && $result['failed'] === 0);
        $this->get($context)->assertOk()->assertSee('Bulk receive completed.')->assertSee('The assignment changed')
            ->assertDontSee($restricted->tracking_number)->assertDontSee($restricted->title)
            ->assertViewHas('documentCounts', fn ($counts) => $counts['pending'] === 0 && $counts['unseen'] === 3);
        $this->postJson($endpoint, ['documents' => $selection])->assertOk()
            ->assertSessionHas('document_bulk_result', fn ($result) => $result['processed'] === 0 && $result['skipped'] === 4);

        foreach ([$stale, $first, $second] as $document) {
            $this->assertSame('received', $document->currentRoute->fresh()->status);
            $this->assertNull($document->currentRoute->fresh()->seen_at);
            $this->assertSame(1, $document->events()->where('event_type', 'received')->count());
        }
        $this->assertSame('pending', $restricted->currentRoute->fresh()->status);
    }

    public function test_bulk_decline_requires_one_reason_records_it_for_each_document_and_redirects_from_an_empty_page(): void
    {
        $first = $this->send('Memo first');
        $second = $this->send('Memo second');
        foreach (range(1, 10) as $number) {
            $this->send("Memo $number");
        }
        $this->actingAs($this->recipient);
        $context = '/documents/incoming?search=Memo&status=pending&sort=activity&per_page=10&page=2';
        $endpoint = route('documents.bulk-decline', ['return_to' => $context]);
        $documents = [$this->token($first), $this->token($second)];
        foreach ([null, " \t ", str_repeat('a', 5001)] as $invalid) {
            $this->postJson($endpoint, ['documents' => $documents, 'reason' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        $reason = 'Return for an updated signature';
        $this->postJson($endpoint, ['documents' => $documents, 'reason' => $reason])
            ->assertOk()->assertJsonPath('redirect', url($context));
        $adjusted = route('documents.incoming', ['search' => 'Memo', 'status' => 'pending', 'sort' => 'activity', 'per_page' => 10, 'page' => 1]);
        $this->get($context)->assertRedirect($adjusted);
        $this->get($adjusted)->assertOk()->assertSee('Bulk decline completed.')
            ->assertViewHas('documents', fn ($page) => $page->currentPage() === 1 && $page->total() === 10)
            ->assertViewHas('documentCounts', fn ($counts) => $counts['incoming'] === 10 && $counts['pending'] === 10);
        foreach ([$first, $second] as $document) {
            $this->assertSame('declined', $document->currentRoute->fresh()->status);
            $this->assertSame($this->sender->id, $document->fresh()->currentRoute->to_user_id);
            $this->assertSame([$reason, $reason], $document->events()->whereIn('event_type', ['declined', 'returned'])->pluck('remarks')->all());
            $this->get(route('documents.show', $document))->assertOk()->assertSee($reason);
        }
        $this->postJson($endpoint, ['documents' => $documents, 'reason' => $reason])->assertOk()
            ->assertSessionHas('document_bulk_result.skipped', 2);
        $this->assertSame(1, $first->events()->where('event_type', 'declined')->count());
    }

    public function test_batch_validation_requires_auth_csrf_size_and_unique_typed_identifiers(): void
    {
        $document = $this->send('Memo');
        $token = $this->token($document);
        $endpoint = route('documents.bulk-receive');
        $this->postJson($endpoint, ['documents' => [$token]])->assertUnauthorized();
        $this->actingAs($this->recipient);
        $this->postJson($endpoint, ['documents' => []])->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->postJson($endpoint, ['documents' => ['archive:1:route:1']])->assertUnprocessable()->assertJsonValidationErrors('documents.0');
        $this->postJson($endpoint, ['documents' => [$token, $token]])->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->postJson($endpoint, ['documents' => [$token, "native:{$document->id}:route:999"]])
            ->assertUnprocessable()->assertJsonValidationErrors('documents');
        config(['document-routing.bulk_max_documents' => 1]);
        $this->postJson($endpoint, ['documents' => [$token, 'legacy:1:projection:1:1']])
            ->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->assertSame('pending', $document->currentRoute->fresh()->status);

        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->postJson($endpoint, ['documents' => [$token]])->assertStatus(419);
        $this->assertSame('pending', $document->currentRoute->fresh()->status);
    }

    public function test_failed_transition_rolls_back_and_only_the_still_eligible_failed_item_is_reselected(): void
    {
        $first = $this->send('Failed memo');
        $second = $this->send('Ready memo');
        DocumentEvent::creating(function (DocumentEvent $event) use ($first): void {
            if ((int) $event->document_id === $first->id && $event->event_type === 'received') {
                throw new RuntimeException('Private simulated persistence failure');
            }
        });
        $this->actingAs($this->recipient)->postJson(route('documents.bulk-receive'), [
            'documents' => [$this->token($first), $this->token($second)],
        ])->assertOk()->assertSessionHas('document_bulk_result', fn ($result) => $result['processed'] === 1 && $result['failed'] === 1);

        $this->assertSame('pending', $first->currentRoute->fresh()->status);
        $this->assertSame(0, $first->events()->where('event_type', 'received')->count());
        $this->assertSame('received', $second->currentRoute->fresh()->status);
        $response = $this->get(route('documents.incoming'))->assertOk()
            ->assertSee('Processing failed.')->assertDontSee('Private simulated persistence failure')
            ->assertSee($this->token($first))->assertDontSee($this->token($second));
        $this->assertSame(1, substr_count($response->getContent(), 'data-bulk-retry'));
    }
}

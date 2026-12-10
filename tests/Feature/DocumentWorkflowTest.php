<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentEvent;
use App\Models\DocumentRoute;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\TrackingNumberAllocator;
use App\Support\DocumentOverview;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Department $origin;

    private Department $destination;

    private User $sender;

    private User $recipient;

    private User $next;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->origin = Department::create(['name' => 'Origin', 'code' => 'ORG', 'is_active' => true]);
        $this->destination = Department::create(['name' => 'Destination', 'code' => 'DST', 'is_active' => true]);
        $this->sender = User::factory()->create(['department_id' => $this->origin->id]);
        $this->recipient = User::factory()->create(['department_id' => $this->destination->id]);
        $this->next = User::factory()->create(['department_id' => $this->origin->id]);
        $this->admin = User::factory()->create(['department_id' => $this->origin->id, 'role' => 'admin']);
    }

    private function payload(array $extra = []): array
    {
        return array_replace(['title' => 'Office memorandum', 'description' => 'Please review.', 'department_id' => $this->destination->id, 'recipient_id' => $this->recipient->id], $extra);
    }

    private function send(): Document
    {
        return app(DocumentWorkflow::class)->create($this->sender, $this->payload());
    }

    private function act(User $actor, Document $document, string $action, array $extra = [])
    {
        return $this->actingAs($actor)->put(route('documents.'.$action, $document), array_replace(['route_id' => $document->fresh()->current_route_id], $extra));
    }

    public function test_registry_expands_discovery_without_exposing_document_contents_or_personal_queues(): void
    {
        $document = app(DocumentWorkflow::class)->create($this->recipient, $this->payload([
            'title' => 'Registry tracking fixture', 'description' => 'Private fixture description https://private.example/scan',
            'department_id' => $this->origin->id, 'recipient_id' => $this->sender->id, 'remarks' => 'Private fixture remark',
        ]));
        $search = ['search' => $document->tracking_number];
        $this->get(route('documents.index', $search))->assertRedirect(route('login'));
        $this->get(route('documents.historical', $search))->assertRedirect(route('login'));

        $this->actingAs($this->next)->get(route('documents.historical', $search))
            ->assertRedirect(route('documents.index', $search));
        foreach (['incoming', 'outgoing', 'pending'] as $category) {
            $this->get(route('documents.'.$category, $search))->assertOk()
                ->assertViewHas('documents', fn ($page) => $page->total() === 0)
                ->assertDontSee($document->title)->assertDontSee($document->description);
        }
        $this->get(route('documents.index', $search))->assertOk()->assertSee($document->title)
            ->assertSee('Search and track documents across PALECO.')
            ->assertSee($this->destination->name)->assertSee($this->origin->name)
            ->assertViewHas('documents', fn ($page) => $page->total() === 1)
            ->assertDontSee('data-bulk-document', false);
        foreach (['Private fixture description', 'Private fixture remark', 'private.example'] as $term) {
            $this->get(route('documents.index', ['search' => $term]))->assertOk()
                ->assertViewHas('documents', fn ($page) => $page->total() === 0);
        }
        $tracking = route('documents.show', ['document' => $document, 'return_to' => '/documents?search=Registry']);
        $this->getJson($tracking)->assertOk()->assertViewHas('registryOnly', true)
            ->assertSee($document->title)->assertSee($this->recipient->name)->assertSee($this->sender->name)
            ->assertSee('Tracking history')->assertSee('href="/documents?search=Registry"', false)
            ->assertDontSee('Private fixture description')->assertDontSee('Private fixture remark')
            ->assertDontSee('private.example')->assertDontSee('Assignment seen')
            ->assertDontSee('data-routing-open=', false)->assertDontSee('attachments-heading');
        foreach (['receive', 'decline', 'forward', 'close'] as $action) {
            $this->act($this->next, $document, $action, [
                'reason' => 'Test authorization', 'department_id' => $this->origin->id, 'recipient_id' => $this->next->id,
            ])->assertForbidden();
        }
        $this->assertFalse($this->next->fresh()->can('view', $document));
        $this->actingAs($this->recipient)->get(route('documents.show', $document))->assertOk()
            ->assertViewHas('registryOnly', false)->assertSee('Private fixture description')->assertSee('Private fixture remark');
        $eventsBefore = $document->events()->pluck('event_type')->all();
        $this->actingAs($this->admin)->get(route('documents.index', $search))->assertOk()
            ->assertSee('Search and track documents across PALECO.')->assertSee($document->title)
            ->assertViewHas('documents', fn ($page) => $page->total() === 1);
        $this->get(route('documents.show', ['document' => $document, 'return_to' => '/documents']))
            ->assertOk()->assertDontSee('data-routing-open=', false);
        $this->assertNull($document->currentRoute->fresh()->seen_at);
        $this->assertSame($eventsBefore, $document->events()->pluck('event_type')->all());
    }

    public function test_registry_requires_a_verified_active_account_with_a_completed_profile(): void
    {
        $document = $this->send();
        foreach ([
            ['email_verified_at' => null], ['profile_completed_at' => null],
        ] as $attributes) {
            $employee = User::factory()->create($attributes + ['department_id' => $this->origin->id]);
            $this->actingAs($employee)->getJson(route('documents.index'))->assertForbidden();
            $this->getJson(route('documents.show', $document))->assertForbidden();
        }
        $inactive = User::factory()->create(['is_active' => false, 'department_id' => $this->origin->id]);
        $this->actingAs($inactive)->get(route('documents.index'))->assertRedirect(route('login'));
        $this->actingAs($inactive)->get(route('documents.show', $document))->assertRedirect(route('login'));
    }

    public function test_document_creation_records_initial_assignment_and_events_atomically(): void
    {
        $this->actingAs($this->sender)->post(route('documents.store'), $this->payload())->assertSessionHasNoErrors()->assertRedirect();
        $document = Document::firstOrFail();
        $this->assertMatchesRegularExpression('/^DR-'.now('Asia/Manila')->year.'-\d{6,}$/', $document->tracking_number);
        $this->assertSame($this->sender->id, $document->created_by);
        $this->assertNull($document->document_type);
        $this->assertSame('Normal', $document->priority);
        $this->assertSame('pending', $document->currentRoute->status);
        $this->assertSame($this->recipient->id, $document->currentRoute->to_user_id);
        $this->assertSame($this->destination->id, $document->currentRoute->to_department_id);
        $this->assertNull($document->currentRoute->seen_at);
        $this->assertSame(['created', 'sent'], $document->events->pluck('event_type')->all());
        $this->assertDatabaseCount('document_routes', 1);
    }

    public function test_tracking_reservations_are_unique_and_use_database_identity_not_row_counts(): void
    {
        $first = $this->send();
        $second = $this->send();
        $this->assertNotSame($first->tracking_number, $second->tracking_number);
        $reservation = app(TrackingNumberAllocator::class)->reserve();
        $third = $this->send();
        $this->assertGreaterThan($reservation['document_number_id'], $third->document_number_id);
        $this->expectException(QueryException::class);
        DB::table('documents')->where('id', $third->id)->update(['tracking_number' => $first->tracking_number]);
    }

    public function test_year_comes_from_manila_time_and_sequence_does_not_restart_each_year(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 15:59:59', 'UTC'));
        $first = app(TrackingNumberAllocator::class)->reserve();
        $this->travelTo(Carbon::parse('2026-12-31 16:00:01', 'UTC'));
        $second = app(TrackingNumberAllocator::class)->reserve();
        $this->assertStringStartsWith('DR-2026-', $first['tracking_number']);
        $this->assertStringStartsWith('DR-2027-', $second['tracking_number']);
        $this->assertSame($first['document_number_id'] + 1, $second['document_number_id']);
    }

    public function test_initial_route_failure_rolls_back_document_but_consumes_reserved_number(): void
    {
        DocumentRoute::creating(fn () => throw new \RuntimeException('Simulated route failure'));
        try {
            $this->send();
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated route failure', $exception->getMessage());
        } finally {
            DocumentRoute::flushEventListeners();
        }
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseCount('document_events', 0);
        $reservedId = DB::table('document_numbers')->value('id');
        $this->assertNotNull($reservedId);
        $this->assertGreaterThan($reservedId, $this->send()->document_number_id);
    }

    public function test_initial_audit_failure_also_rolls_back_document_and_assignment(): void
    {
        DocumentEvent::creating(fn () => throw new \RuntimeException('Simulated audit failure'));
        try {
            $this->send();
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated audit failure', $exception->getMessage());
        } finally {
            DocumentEvent::flushEventListeners();
            DocumentEvent::clearBootedModels();
        }
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseCount('document_events', 0);
        $this->assertDatabaseCount('document_numbers', 1);
    }

    public function test_creation_validates_title_department_recipient_and_ignores_forged_sender(): void
    {
        $this->actingAs($this->sender)->post(route('documents.store'), $this->payload(['title' => '', 'recipient_id' => $this->next->id]))->assertSessionHasErrors(['title', 'recipient_id']);
        $this->post(route('documents.store'), $this->payload(['created_by' => $this->admin->id, 'status' => 'closed', 'current_route_id' => 999]))->assertSessionHasNoErrors();
        $this->assertSame($this->sender->id, Document::firstOrFail()->created_by);
        $this->assertSame('pending', Document::firstOrFail()->currentRoute->status);
    }

    public function test_inactive_recipients_and_departments_are_rejected(): void
    {
        $this->recipient->update(['is_active' => false]);
        $this->actingAs($this->sender)->post(route('documents.store'), $this->payload())->assertSessionHasErrors('recipient_id');
        $this->recipient->update(['is_active' => true]);
        $this->destination->update(['is_active' => false]);
        $this->post(route('documents.store'), $this->payload())->assertSessionHasErrors('department_id');
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_recipient_is_revalidated_inside_transaction_after_form_validation(): void
    {
        $this->recipient->update(['is_active' => false]);
        $this->expectException(ValidationException::class);
        $this->send();
    }

    public function test_receive_removes_pending_count_without_closing_or_marking_seen(): void
    {
        $document = $this->send();
        $this->assertSame(1, app(DocumentOverview::class)->forUser($this->recipient)['pending']);
        $this->act($this->recipient, $document, 'receive')->assertSessionHasNoErrors();
        $route = $document->fresh()->currentRoute;
        $this->assertSame('received', $route->status);
        $this->assertNotNull($route->received_at);
        $this->assertNull($route->closed_at);
        $this->assertNull($route->seen_at);
        $counts = app(DocumentOverview::class)->forUser($this->recipient);
        $this->assertSame(0, $counts['pending']);
        $this->assertSame(1, $counts['incoming']);
        $this->assertSame(1, $counts['unseen']);
    }

    public function test_details_mark_only_current_recipient_assignment_seen_once_while_still_pending(): void
    {
        $document = $this->send();
        $this->actingAs($this->recipient)->get(route('documents.show', $document))->assertOk()->assertSee('Tracking history');
        $this->get(route('documents.show', $document))->assertOk();
        $counts = app(DocumentOverview::class)->forUser($this->recipient);
        $this->assertSame(0, $counts['unseen']);
        $this->assertSame(1, $counts['pending']);
        $this->assertSame(1, $document->events()->where('event_type', 'seen')->count());
    }

    public function test_sender_and_monitoring_admin_do_not_mark_recipient_assignment_seen(): void
    {
        $document = $this->send();
        foreach ([$this->sender, $this->admin] as $viewer) {
            $this->actingAs($viewer)->get(route('documents.show', $document))->assertOk();
        }
        $this->assertNull($document->fresh()->currentRoute->seen_at);
        $this->assertSame(0, $document->events()->where('event_type', 'seen')->count());
        $this->actingAs($this->admin)->get(route('documents.index'))->assertOk()->assertSee($document->tracking_number);
    }

    public function test_decline_requires_reason_and_returns_new_unseen_pending_assignment(): void
    {
        $document = $this->send();
        $oldRoute = $document->currentRoute;
        $this->act($this->recipient, $document, 'decline')->assertSessionHasErrors('reason');
        $this->assertSame($oldRoute->id, $document->fresh()->current_route_id);
        $this->act($this->recipient, $document, 'decline', ['reason' => 'Incorrect recipient.'])->assertSessionHasNoErrors();
        $this->assertSame('declined', $oldRoute->fresh()->status);
        $this->assertNotNull($oldRoute->fresh()->declined_at);
        $returned = $document->fresh()->currentRoute;
        $this->assertSame($this->sender->id, $returned->to_user_id);
        $this->assertSame($this->recipient->id, $returned->from_user_id);
        $this->assertSame('pending', $returned->status);
        $this->assertNull($returned->seen_at);
        $this->assertSame(['created', 'sent', 'declined', 'returned'], $document->events()->pluck('event_type')->all());
    }

    public function test_decline_returns_to_forwarder_rather_than_original_creator(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'receive');
        $this->act($this->recipient, $document, 'forward', ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id])->assertSessionHasNoErrors();
        $this->act($this->next, $document, 'decline', ['reason' => 'Return for clarification'])->assertSessionHasNoErrors();
        $this->assertSame($this->recipient->id, $document->fresh()->currentRoute->to_user_id);
    }

    public function test_decline_to_inactive_or_unavailable_sender_is_atomic(): void
    {
        $document = $this->send();
        $routeId = $document->current_route_id;
        $this->sender->update(['is_active' => false]);
        $this->act($this->recipient, $document, 'decline', ['reason' => 'Return'])->assertSessionHasErrors('reason');
        $this->assertSame('pending', $document->fresh()->currentRoute->status);
        $this->assertSame($routeId, $document->fresh()->current_route_id);
        $this->assertDatabaseCount('document_events', 2);
        $this->assertDatabaseCount('document_routes', 1);
        $this->sender->update(['is_active' => true, 'department_id' => null]);
        $this->act($this->recipient, $document, 'decline', ['reason' => 'Return'])->assertSessionHasErrors('reason');
        $this->sender->update(['department_id' => $this->origin->id]);
        $this->origin->update(['is_active' => false]);
        $this->act($this->recipient, $document, 'decline', ['reason' => 'Return'])->assertSessionHasErrors('reason');
    }

    public function test_forward_requires_receipt_and_preserves_tracking_with_title_audit(): void
    {
        $document = $this->send();
        $tracking = $document->tracking_number;
        $destination = ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id, 'title' => 'Revised memorandum', 'remarks' => 'For action'];
        $this->act($this->recipient, $document, 'forward', $destination)->assertForbidden();
        $this->actingAs($this->recipient)->get(route('documents.show', $document));
        $oldRoute = $document->fresh()->currentRoute;
        $this->act($this->recipient, $document, 'receive');
        $this->act($this->recipient, $document, 'forward', $destination)->assertSessionHasNoErrors();
        $fresh = $document->fresh();
        $this->assertSame($tracking, $fresh->tracking_number);
        $this->assertSame('Revised memorandum', $fresh->title);
        $this->assertSame('forwarded', $oldRoute->fresh()->status);
        $this->assertNotNull($oldRoute->fresh()->seen_at);
        $this->assertNull($fresh->currentRoute->seen_at);
        $this->assertSame($this->next->id, $fresh->currentRoute->to_user_id);
        $change = $document->events()->where('event_type', 'title_changed')->firstOrFail();
        $this->assertSame('Office memorandum', $change->previous_value['title']);
        $this->assertSame('Revised memorandum', $change->new_value['title']);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($this->next)['unseen']);
        $this->assertSame(0, app(DocumentOverview::class)->forUser($this->recipient)['incoming']);
    }

    public function test_forward_without_title_retains_title_and_rejects_inactive_destination(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'receive');
        $this->next->update(['is_active' => false]);
        $data = ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id];
        $this->act($this->recipient, $document, 'forward', $data)->assertSessionHasErrors('recipient_id');
        $this->assertSame('received', $document->fresh()->currentRoute->status);
        $this->next->update(['is_active' => true]);
        $this->act($this->recipient, $document, 'forward', $data)->assertSessionHasNoErrors();
        $this->assertSame('Office memorandum', $document->fresh()->title);
        $this->assertSame(0, $document->events()->where('event_type', 'title_changed')->count());
    }

    public function test_close_requires_receipt_and_closed_documents_reject_all_actions(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'close')->assertForbidden();
        $this->act($this->recipient, $document, 'receive');
        $this->act($this->recipient, $document, 'close', ['remarks' => 'Completed review.'])->assertSessionHasNoErrors();
        $route = $document->fresh()->currentRoute;
        $this->assertSame('closed', $route->status);
        $this->assertNotNull($route->closed_at);
        foreach (['receive', 'decline', 'forward', 'close'] as $action) {
            $this->act($this->recipient, $document, $action, ['reason' => 'Return', 'department_id' => $this->origin->id, 'recipient_id' => $this->next->id])->assertForbidden();
        }
        $this->assertSame('Completed review.', $document->events()->where('event_type', 'closed')->sole()->remarks);
        $this->assertSame(0, app(DocumentOverview::class)->forUser($this->recipient)['incoming']);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($this->recipient)['completed']);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($this->sender)['completed']);
    }

    public function test_completed_count_deduplicates_creator_who_also_closes(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'decline', ['reason' => 'Return to originator']);
        $this->act($this->sender, $document, 'receive');
        $this->act($this->sender, $document, 'close');
        $this->assertSame(1, app(DocumentOverview::class)->forUser($this->sender)['completed']);
    }

    public function test_admin_and_other_employees_cannot_take_over_assignment(): void
    {
        $document = $this->send();
        foreach ([$this->sender, $this->next, $this->admin] as $actor) {
            foreach (['receive', 'decline'] as $action) {
                $this->act($actor, $document, $action, ['reason' => 'Unauthorized'])->assertForbidden();
            }
        }
        $this->act($this->recipient, $document, 'receive');
        foreach ([$this->sender, $this->next, $this->admin] as $actor) {
            $this->act($actor, $document, 'forward', ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id])->assertForbidden();
            $this->act($actor, $document, 'close')->assertForbidden();
        }
    }

    public function test_duplicate_and_stale_actions_do_not_create_conflicting_assignments(): void
    {
        $document = $this->send();
        $oldRouteId = $document->current_route_id;
        $this->act($this->recipient, $document, 'receive')->assertSessionHasNoErrors();
        $this->act($this->recipient, $document, 'receive')->assertForbidden();
        $this->act($this->recipient, $document, 'decline', ['reason' => 'Too late'])->assertForbidden();
        $this->act($this->recipient, $document, 'forward', ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id]);
        $this->act($this->next, $document, 'decline', ['reason' => 'Back to forwarder']);
        $this->actingAs($this->recipient)->put(route('documents.receive', $document), ['route_id' => $oldRouteId])->assertSessionHasErrors('route_id');
        $this->assertSame('pending', $document->fresh()->currentRoute->status);
        $this->assertDatabaseCount('document_routes', 3);
        $this->assertSame(1, $document->events()->where('event_type', 'received')->count());
    }

    public function test_previous_participants_keep_view_access_but_lose_action_rights(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'receive');
        $this->act($this->recipient, $document, 'forward', ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id]);
        $this->actingAs($this->recipient)->get(route('documents.show', $document))->assertOk();
        $this->assertNull($document->fresh()->currentRoute->seen_at);
        $this->act($this->recipient, $document, 'receive')->assertForbidden();
        $this->actingAs($this->recipient)->get(route('documents.index'))->assertSee($document->tracking_number);
    }

    public function test_incoming_outgoing_pending_unseen_and_search_scopes_do_not_leak_documents(): void
    {
        $document = $this->send();
        $this->actingAs($this->recipient)->get(route('documents.incoming'))->assertOk()->assertSee($document->tracking_number);
        $this->get(route('documents.pending'))->assertSee($document->tracking_number);
        $this->get(route('documents.unseen'))->assertRedirect(route('documents.incoming'));
        $this->get(route('documents.outgoing'))->assertDontSee($document->tracking_number);
        $this->actingAs($this->sender)->get(route('documents.outgoing'))->assertSee($document->tracking_number);
        $this->get(route('documents.incoming'))->assertDontSee($document->tracking_number);
        $this->actingAs($this->next)->get(route('documents.show', $document))->assertOk()->assertViewHas('registryOnly', true);
        $this->get(route('documents.index', ['search' => $document->tracking_number]))->assertViewHas('documents', fn ($page) => $page->total() === 1);
        $this->get(route('documents.index', ['search' => $document->title]))->assertViewHas('documents', fn ($page) => $page->total() === 1);
        $this->assertNull($document->currentRoute->fresh()->seen_at);
    }

    public function test_filters_pagination_and_recipient_selection_render_correctly(): void
    {
        $document = $this->send();
        $this->actingAs($this->sender)->get(route('documents.create'))->assertOk()->assertSee('Recipient employee')->assertDontSee($this->recipient->email);
        $this->get(route('documents.outgoing', ['status' => 'received']))->assertDontSee($document->tracking_number);
        $this->get(route('documents.outgoing', ['department_id' => $this->origin->id]))->assertDontSee($document->tracking_number);
        $this->get(route('documents.outgoing', ['from' => now('Asia/Manila')->toDateString(), 'to' => now('Asia/Manila')->toDateString()]))->assertSee($document->tracking_number);
        $this->get(route('documents.outgoing', ['to' => now('Asia/Manila')->toDateString()]))->assertOk()->assertSee($document->tracking_number);
        $this->get(route('documents.outgoing', ['from' => '2026-12-31', 'to' => '2026-01-01']))->assertSessionHasErrors('to');
        for ($i = 0; $i < 15; $i++) {
            $this->send();
        }
        $this->get(route('documents.outgoing', ['search' => 'memorandum', 'per_page' => 10]))
            ->assertOk()->assertViewHas('documents', fn ($page) => $page->count() === 10 && $page->total() === 16)->assertSee('search=memorandum');
    }

    public function test_document_list_controls_preserve_authorized_state_and_do_not_mark_items_seen(): void
    {
        $document = $this->send();
        $list = route('documents.incoming', ['status' => 'pending', 'sort' => 'title_asc', 'per_page' => 50, 'page' => 99], false);
        $this->actingAs($this->recipient)->get($list)->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->currentPage() === 1 && $page->perPage() === 50)
            ->assertSee('Filter (1)')->assertSee('data-document-tracking', false)
            ->assertSee('Unseen </span>', false);
        $this->assertNull($document->currentRoute->fresh()->seen_at);
        $this->getJson(route('documents.incoming', ['per_page' => 11]))->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson(route('documents.incoming', ['sort' => 'tracking_number']))->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->get(route('documents.show', ['document' => $document, 'return_to' => $list]))->assertOk()
            ->assertSee($list);
        $this->assertNotNull($document->currentRoute->fresh()->seen_at);
        $this->get(route('documents.show', ['document' => $document, 'return_to' => '//outside.example/documents']))
            ->assertOk()->assertDontSee('outside.example');
        $this->assertSame('pending', $document->currentRoute->fresh()->status);
        $this->get(route('documents.incoming'))->assertOk()->assertDontSee('Unseen </span>', false)
            ->assertDontSee('data-incoming-unseen', false)->assertSee('font-normal text-slate-950', false);
    }

    public function test_document_lists_use_the_sidebar_for_categories_counts_and_active_navigation(): void
    {
        $this->send();
        $this->actingAs($this->recipient);
        $counts = ['incoming' => 1, 'outgoing' => 0, 'pending' => 1, 'index' => null];
        foreach (array_keys($counts) as $category) {
            $response = $this->get(route('documents.'.$category))->assertOk();
            $html = new \DOMDocument;
            $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($html);
            $this->assertSame(0, $xpath->query('//*[@data-document-list]/nav')->length);
            $this->assertSame(1, $xpath->query('//*[@data-document-list]/header/following-sibling::*[1][self::form[@data-list-form]]')->length);
            foreach (['unseen', 'historical'] as $retiredCategory) {
                $retiredUrl = route('documents.'.$retiredCategory);
                $this->assertSame(0, $xpath->query("//aside//a[@href='$retiredUrl']")->length);
            }
            foreach ($counts as $key => $count) {
                $url = route('documents.'.$key);
                $link = $xpath->query("//aside[@id='application-sidebar']//a[@href='$url']");
                $this->assertSame(1, $link->length);
                $label = match ($key) {
                    'incoming' => 'Unseen documents: '.$count,
                    'index' => 'All Documents',
                    default => (string) $count,
                };
                $this->assertSame($label, $xpath->evaluate('normalize-space(./span[last()])', $link->item(0)));
                if ($key === 'incoming') {
                    $this->assertStringContainsString('font-semibold', $xpath->evaluate('string(./span[contains(@class,"flex-1")]/@class)', $link->item(0)));
                }
                $this->assertSame($key === $category ? 'page' : '', $link->item(0)->getAttribute('aria-current'));
            }
        }
    }

    public function test_unseen_first_orders_all_incoming_pages_without_changing_the_default_or_visibility(): void
    {
        $this->freezeTime();
        $workflow = app(DocumentWorkflow::class);
        $urgent = $workflow->create($this->sender, $this->payload(['priority' => 'Urgent']));
        $workflow->view($this->recipient, $urgent);
        $high = $workflow->create($this->sender, $this->payload(['priority' => 'High']));
        $normal = [];
        foreach (range(1, 10) as $number) {
            $normal[] = $workflow->create($this->sender, $this->payload(['title' => "Memo $number"]))->id;
        }
        DB::table('documents')->where('id', $normal[0])->update(['updated_at' => now()->addMinute()]);
        $other = $workflow->create($this->sender, $this->payload([
            'recipient_id' => $this->next->id, 'department_id' => $this->origin->id, 'priority' => 'Urgent',
        ]));

        $this->actingAs($this->recipient)->get(route('documents.incoming'))->assertOk()
            ->assertSee('value="priority_highest" selected', false)->assertSee('font-bold text-slate-950', false)
            ->assertSee('Unseen </span>', false)->assertDontSee($other->tracking_number)
            ->assertViewHas('documents', fn ($page) => $page->first()->id === $urgent->id);

        $expected = [$high->id, $normal[0], ...array_reverse(array_slice($normal, 1)), $urgent->id];
        $params = ['search' => 'memo', 'status' => 'pending', 'sort' => 'unseen_first', 'per_page' => 10];
        foreach ([1, 2] as $pageNumber) {
            $this->get(route('documents.incoming', $params + ['page' => $pageNumber]))->assertOk()
                ->assertSee('value="unseen_first" selected', false)->assertDontSee('name="visibility"', false)
                ->assertViewHas('documentCounts', fn ($counts) => $counts['unseen'] === 11)
                ->assertViewHas('documents', fn ($page) => $page->total() === 12
                    && $page->pluck('id')->all() === array_slice($expected, ($pageNumber - 1) * 10, 10));
        }
        $this->assertNull($high->currentRoute->fresh()->seen_at);
        $this->get(route('documents.incoming', ['search' => 'unmatched']))->assertOk()
            ->assertSee('No matching documents')->assertViewHas('documentCounts', fn ($counts) => $counts['unseen'] === 11);
        $origin = route('documents.incoming', $params, false);
        $this->get(route('documents.show', ['document' => $high, 'return_to' => $origin]))->assertOk()->assertSee($origin);
        $this->assertSame('pending', $high->currentRoute->fresh()->status);
        $this->get($origin)->assertOk()->assertViewHas('documentCounts', fn ($counts) => $counts['unseen'] === 10);
        $this->getJson(route('documents.outgoing', ['sort' => 'unseen_first']))->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    public function test_native_tracking_keeps_current_status_in_header_and_one_title_per_event(): void
    {
        $document = $this->send();
        $origin = '/documents/incoming?per_page=50';
        $this->actingAs($this->recipient);
        $response = $this->get(route('documents.show', ['document' => $document, 'return_to' => $origin]))->assertOk();
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($html);
        $badge = "span[contains(@class,'ring-inset')]";
        $this->assertSame(1, $xpath->query("//header[h1 or .//h1]//{$badge}[normalize-space()='Pending']")->length);
        $this->assertSame(0, $xpath->query("//footer[@aria-label='Document actions']//$badge")->length);
        $this->assertSame(['Created', 'Sent', 'Seen'], array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query("//*[@id='tracking-history']//*[@data-tracking-event]/div[1]/p"))
        ));
        $this->assertSame(1, $xpath->query("//*[@id='tracking-history']//*[@data-tracking-transfer and @aria-hidden='true']")->length);
        $this->assertSame(0, $xpath->query("//*[@id='tracking-history']//*[self::button or self::details or @popover]")->length);
        $this->assertSame(1, $xpath->query("//nav[@aria-label='Breadcrumb']//a[@data-document-list-return and @href='$origin']")->length);
        $this->assertSame(0, $xpath->query("//footer[@aria-label='Document actions']//a")->length);
        $this->assertSame(2, $xpath->query('//footer//button[@data-routing-open]')->length);
        $this->get($origin)->assertOk()->assertSee('ring-amber-600/20', false);
    }

    public function test_tracking_sidebar_and_breadcrumb_use_only_the_validated_origin(): void
    {
        $document = $this->send();
        $this->actingAs($this->sender);
        $parameters = [
            'search' => 'memo', 'status' => 'pending', 'department_id' => $this->destination->id,
            'from' => '2026-01-01', 'to' => '2026-12-31', 'sort' => 'oldest', 'per_page' => 50, 'page' => 3,
        ];
        foreach (['incoming', 'outgoing', 'pending', 'unseen', 'index', 'historical'] as $category) {
            $origin = route('documents.'.$category, $parameters, false);
            $response = $this->get(route('documents.show', ['document' => $document, 'return_to' => $origin]))->assertOk();
            $html = new \DOMDocument;
            $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($html);
            $current = $xpath->query("//aside[@id='application-sidebar']//a[@aria-current='location']");
            $this->assertSame(1, $current->length);
            $target = match ($category) {
                'unseen' => 'incoming',
                'historical' => 'index',
                default => $category,
            };
            $this->assertSame(route('documents.'.$target), $current->item(0)->getAttribute('href'));
            $breadcrumb = $xpath->query("//nav[@aria-label='Breadcrumb']//a[@data-document-list-return]");
            $this->assertSame(route('documents.'.$target, $parameters, false), $breadcrumb->item(0)->getAttribute('href'));
            $this->assertSame($document->tracking_number, $xpath->evaluate("string(//nav[@aria-label='Breadcrumb']//li[@aria-current='page'])"));
            $this->assertSame(0, $xpath->query("//footer[@aria-label='Document actions']")->length);
        }

        foreach ([[], ['return_to' => '//outside.example/documents'], ['return_to' => '/documents/pending?sort=invalid']] as $origin) {
            $this->get(route('documents.show', ['document' => $document] + $origin))->assertOk()
                ->assertViewHas('documentOrigin', 'index')->assertViewHas('returnContext', [])
                ->assertDontSee('data-document-list-return', false);
        }
        $this->get(route('documents.outgoing'))->assertOk()
            ->assertSee('aria-current="page"', false)->assertDontSee('aria-current="location"', false);
    }

    public function test_tracking_returns_to_the_validated_list_after_an_action(): void
    {
        $document = $this->send();
        $return = route('documents.pending', ['search' => 'memo', 'status' => 'pending', 'sort' => 'newest', 'per_page' => 50, 'page' => 2], false);
        $this->actingAs($this->recipient)->get(route('documents.show', ['document' => $document, 'return_to' => $return]))
            ->assertOk()->assertViewHas('documentOrigin', 'pending')->assertSee($return);
        $this->put(route('documents.receive', ['document' => $document, 'return_to' => $return]), [
            'route_id' => $document->current_route_id,
        ])->assertRedirect(route('documents.show', ['document' => $document, 'return_to' => $return]));
        $this->get($return)->assertOk()->assertViewHas('documents', fn ($page) => $page->total() === 0);
        $this->get(route('documents.show', ['document' => $document, 'return_to' => '/documents/pending?per_page=99999']))
            ->assertOk()->assertViewHas('originLabel', 'All Documents')->assertDontSee('per_page=99999');
    }

    public function test_tracking_action_modals_keep_single_native_forms_and_reopen_only_the_failed_action(): void
    {
        $document = $this->send();
        $origin = '/documents/incoming?status=pending&per_page=50';
        $tracking = route('documents.show', ['document' => $document, 'return_to' => $origin]);
        $parameters = ['document' => $document, 'return_to' => $origin, 'routing_modal' => '1'];
        $this->actingAs($this->sender)->get($tracking)->assertOk()->assertDontSee('data-routing-open', false);
        $response = $this->actingAs($this->recipient)->get($tracking)->assertOk()
            ->assertSee('data-routing-open="routing-receive"', false)
            ->assertSee('data-routing-open="routing-decline"', false)
            ->assertDontSee('id="document-actions"', false)->assertDontSee('data-routing-open="routing-forward"', false)
            ->assertSee('name="_method" value="PUT"', false)->assertSee('name="route_id"', false);
        foreach (['receive', 'decline'] as $action) {
            $this->assertSame(1, substr_count($response->getContent(), 'action="'.e(route('documents.'.$action, $parameters)).'"'));
        }

        $this->put(route('documents.decline', $parameters), ['route_id' => $document->current_route_id])
            ->assertRedirect($tracking)->assertSessionHasErrors(['reason'], null, 'routing_action')
            ->assertSessionHas('routing_modal', 'decline');
        $this->get($tracking)->assertOk()->assertSee('data-routing-reopen', false)->assertSee('routing-decline-reason-error')
            ->assertViewHas('documentOrigin', 'incoming');

        $this->put(route('documents.receive', $parameters), ['route_id' => $document->current_route_id])->assertRedirect($tracking);
        $this->get($tracking)->assertOk()->assertSee('data-routing-open="routing-forward"', false)
            ->assertSee('data-routing-open="routing-close"', false)->assertDontSee('data-routing-open="routing-receive"', false);
        $this->put(route('documents.forward', $parameters), [
            'route_id' => $document->current_route_id, 'department_id' => $this->destination->id,
            'recipient_id' => 99999, 'remarks' => 'Keep this forwarding note',
        ])->assertRedirect($tracking)->assertSessionHas('routing_modal', 'forward')
            ->assertSessionHasErrors(['recipient_id'], null, 'routing_action');
        $this->get($tracking)->assertOk()->assertSee('data-routing-reopen', false)
            ->assertSee('Keep this forwarding note')->assertSee('recipient-error');
    }

    public function test_tracking_preserves_description_and_renders_only_valid_external_web_links(): void
    {
        $drive = 'https://drive.google.com/file/d/example?foo=1&bar=2#section';
        $description = "1. Review ($drive).\n2. $drive\nhttp://example.test/report.\n<script>alert(1)</script>\njavascript:danger file:///tmp/private data:text/plain,x";
        $document = app(DocumentWorkflow::class)->create($this->sender, array_replace($this->payload(), ['description' => $description]));
        $response = $this->actingAs($this->sender)->get(route('documents.show', $document))
            ->assertOk()->assertSee($description)->assertSee('Document links')
            ->assertSee('rel="noopener noreferrer"', false)->assertSee('href="http://example.test/report"', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('href="javascript:', false)
            ->assertDontSee('href="file:', false)->assertDontSee('href="data:', false)
            ->assertDontSee('Historical record information');
        $this->assertSame(1, substr_count($response->getContent(), 'href="'.e($drive).'"'));
    }

    public function test_document_list_page_sizes_and_title_sort_use_the_authorized_paginator(): void
    {
        foreach (['Zebra memo', 'Alpha memo'] as $title) {
            app(DocumentWorkflow::class)->create($this->sender, array_replace($this->payload(), ['title' => $title]));
        }
        $this->actingAs($this->recipient);
        foreach ([10, 25, 50, 100] as $size) {
            $this->get(route('documents.incoming', ['sort' => 'title_asc', 'per_page' => $size]))
                ->assertOk()->assertViewHas('documents', fn ($page) => $page->perPage() === $size
                    && $page->pluck('title')->all() === ['Alpha memo', 'Zebra memo']);
        }
        $this->get(route('documents.incoming', ['sort' => 'title_desc']))->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->pluck('title')->all() === ['Zebra memo', 'Alpha memo']);
    }

    public function test_priorities_are_validated_saved_and_displayed_in_lists_and_tracking(): void
    {
        foreach (['Normal', 'High', 'Urgent'] as $priority) {
            $document = $this->actingAs($this->sender)
                ->postJson(route('documents.store'), $this->payload(['title' => "Priority sample $priority", 'priority' => $priority]))
                ->assertOk();
            $saved = Document::where('title', "Priority sample $priority")->sole();
            $document->assertJsonPath('redirect', route('documents.show', $saved));
            $this->assertSame($priority, $saved->priority);
            $badge = 'data-document-priority="'.$priority.'"';
            foreach (['outgoing' => $this->sender, 'incoming' => $this->recipient, 'pending' => $this->recipient,
                'index' => $this->recipient] as $folder => $viewer) {
                $list = $this->actingAs($viewer)->get(route('documents.'.$folder, ['priority' => $priority]))
                    ->assertOk()->assertViewHas('documents', fn ($page) => $page->pluck('id')->all() === [$saved->id])
                    ->assertSee('Filter (1)')->assertSee('data-document-row', false)->assertSee($badge, false);
                $html = new \DOMDocument;
                $html->loadHTML($list->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
                $xpath = new \DOMXPath($html);
                $trackingNumber = $xpath->query("//a[@data-document-tracking]//span[@data-document-priority='$priority']/preceding-sibling::span[1]")->item(0);
                $this->assertSame($saved->tracking_number, $trackingNumber?->textContent);
            }
            $dashboard = $this->get(route('dashboard'))->assertOk();
            $html = new \DOMDocument;
            $html->loadHTML($dashboard->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($html);
            $trackingNumber = $xpath->query("//section[@aria-labelledby='recent-heading']//span[@data-document-priority='$priority']/preceding-sibling::span[1]")->item(0);
            $this->assertSame($saved->tracking_number, $trackingNumber?->textContent);
            $this->get(route('documents.show', $saved))->assertOk()->assertSee($badge, false);
        }

        $this->actingAs($this->sender)->get(route('documents.create'))->assertOk()
            ->assertSeeInOrder(['value="Normal" selected', 'value="High"', 'value="Urgent"'], false)
            ->assertDontSee('value="Low"', false);
        foreach (['Low', 'Critical'] as $invalid) {
            $this->postJson(route('documents.store'), $this->payload(['priority' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('priority');
            $this->getJson(route('documents.outgoing', ['priority' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('priority');
        }
        $this->get(route('documents.outgoing'))->assertOk()
            ->assertSeeInOrder(['All priorities</option>', '>Normal</option>', '>High</option>', '>Urgent</option>'], false)
            ->assertDontSee('value="Low"', false);
        $this->from(route('documents.create'))->post(route('documents.store'), $this->payload(['title' => '', 'priority' => 'High']))
            ->assertRedirect(route('documents.create'))->assertSessionHasErrors('title');
        $this->get(route('documents.create'))->assertOk()->assertSee('value="High" selected', false);
        $this->assertDatabaseCount('documents', 3);
    }

    public function test_list_row_numbers_follow_the_current_paginated_results(): void
    {
        $workflow = app(DocumentWorkflow::class);
        foreach (range(1, 12) as $number) {
            $workflow->create($this->sender, $this->payload([
                'title' => sprintf('Memo %02d', $number),
                'priority' => $number <= 3 ? 'High' : 'Normal',
            ]));
        }
        $scenarios = [
            [['per_page' => 10], range(1, 10), 'Memo 03'],
            [['per_page' => 10, 'page' => 2], [11, 12], 'Memo 05'],
            [['per_page' => 10, 'page' => 2, 'sort' => 'title_asc'], [11, 12], 'Memo 11'],
            [['per_page' => 10, 'priority' => 'High', 'sort' => 'title_asc'], [1, 2, 3], 'Memo 01'],
            [['per_page' => 25, 'search' => 'Memo 11', 'sort' => 'activity'], [1], 'Memo 11'],
        ];
        $this->actingAs($this->recipient);
        foreach ($scenarios as [$parameters, $numbers, $firstTitle]) {
            $response = $this->get(route('documents.incoming', $parameters))->assertOk()
                ->assertViewHas('documents', fn ($page) => $page->first()->title === $firstTitle);
            $html = new \DOMDocument;
            $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($html);
            $headers = $xpath->query('//*[@data-list-results]//thead/tr/th');
            $this->assertSame('No.', trim($headers->item(1)->textContent));
            $this->assertSame('Document', trim($headers->item(2)->textContent));
            $this->assertSame(8, $headers->length);
            $this->assertSame($numbers, array_map(
                fn ($cell) => (int) trim($cell->textContent),
                iterator_to_array($xpath->query('//tr[@data-document-row]/td[2]'))
            ));
        }

        $this->get(route('documents.incoming', ['priority' => 'Urgent']))->assertOk()
            ->assertSee('No matching documents')->assertDontSee('data-document-row', false);
    }

    public function test_priority_filter_combines_with_workspace_filters_and_survives_tracking_navigation(): void
    {
        $workflow = app(DocumentWorkflow::class);
        $urgent = $workflow->create($this->sender, $this->payload(['priority' => 'Urgent']));
        $workflow->create($this->sender, $this->payload(['priority' => 'High']));
        $workflow->create($this->sender, $this->payload(['title' => 'Unrelated report', 'priority' => 'Urgent']));
        $filters = ['search' => 'memorandum', 'status' => 'pending', 'priority' => 'Urgent',
            'department_id' => $this->destination->id, 'sort' => 'priority_highest', 'per_page' => 10];
        $origin = route('documents.incoming', $filters, false);
        $this->actingAs($this->recipient)->get($origin)->assertOk()->assertSee('Filter (3)')
            ->assertViewHas('documents', fn ($page) => $page->pluck('id')->all() === [$urgent->id])
            ->assertSee(route('documents.incoming', ['sort' => 'priority_highest', 'per_page' => 10, 'search' => 'memorandum']));
        $this->get(route('documents.show', ['document' => $urgent, 'return_to' => $origin]))->assertOk()->assertSee($origin);
        $this->actingAs($this->next)->get(route('documents.index', $filters))->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->pluck('id')->all() === [$urgent->id]);
        $this->act($this->next, $urgent, 'receive')->assertForbidden();
    }

    public function test_priority_sort_ranks_all_pages_and_places_unclassified_history_last(): void
    {
        $this->freezeTime();
        $workflow = app(DocumentWorkflow::class);
        $groups = [];
        foreach (['Low', 'Urgent', 'Normal', 'High'] as $priority) {
            foreach (range(1, 3) as $index) {
                $groups[$priority][] = $workflow->create($this->sender, $this->payload([
                    'priority' => $priority === 'Low' ? 'Normal' : $priority,
                    'title' => "Memo $priority $index",
                ]))->id;
            }
            DB::table('documents')->where('id', $groups[$priority][0])->update(['updated_at' => now()->addHour()]);
            [$first, $second, $third] = $groups[$priority];
            $groups[$priority] = [$first, $third, $second];
        }
        DB::table('documents')->whereIn('id', $groups['Low'])->update(['priority' => 'Low']);
        $groups['Normal'] = [$groups['Normal'][0], $groups['Low'][0], $groups['Normal'][1], $groups['Normal'][2],
            $groups['Low'][1], $groups['Low'][2]];
        DB::table('legacy_documents')->insert([
            'id' => 1, 'id_track' => 'ARCHIVED-1', 'title' => 'Historic memo', 'description' => '',
            'author' => 1, 'datecreated' => '2024-01-31 09:07:00', 'status' => 'closed', 'tracking_conflict' => false,
        ]);
        $historical = DB::table('documents')->insertGetId([
            'legacy_document_id' => 1, 'legacy_state' => 'closed', 'tracking_number' => 'ARCHIVED-1',
            'original_tracking_number' => 'ARCHIVED-1', 'title' => 'Historic memo', 'created_by' => $this->sender->id,
            'created_at' => '2024-01-31 09:07:00', 'updated_at' => now()->addHours(2),
        ]);
        $unknown = $this->send();
        DB::table('documents')->where('id', $unknown->id)->update(['priority' => 'Other']);

        $this->actingAs($this->admin);
        foreach (['priority_highest' => ['Urgent', 'High', 'Normal'], 'priority_lowest' => ['Normal', 'High', 'Urgent']] as $sort => $order) {
            $expected = [...$groups[$order[0]], ...$groups[$order[1]], ...$groups[$order[2]], $historical, $unknown->id];
            foreach ([1, 2] as $pageNumber) {
                $this->get(route('documents.index', ['sort' => $sort, 'per_page' => 10, 'page' => $pageNumber]))
                    ->assertOk()->assertViewHas('documents', fn ($page) => $page->total() === 14
                        && $page->pluck('id')->all() === array_slice($expected, ($pageNumber - 1) * 10, 10));
            }
        }
        $this->get(route('documents.index'))->assertOk()->assertSee('value="priority_highest" selected', false)
            ->assertViewHas('documents', fn ($page) => $page->pluck('id')->all()
                === [...$groups['Urgent'], ...$groups['High'], ...$groups['Normal'], $historical, $unknown->id]);
        $this->get(route('documents.index', ['sort' => 'activity']))->assertOk()
            ->assertSee('value="activity" selected', false)
            ->assertViewHas('documents', fn ($page) => $page->first()->id === $historical);
        $this->get(route('documents.index', ['priority' => 'Normal', 'sort' => 'priority_highest']))->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->pluck('id')->all() === $groups['Normal'])
            ->assertDontSee('data-document-priority="Low"', false);
        $previouslyLow = Document::findOrFail($groups['Low'][0]);
        $this->get(route('documents.show', $previouslyLow))->assertOk()->assertSee('data-document-priority="Normal"', false);
        $this->assertSame('Low', $previouslyLow->fresh()->priority);
        $history = $this->get(route('documents.index', ['search' => 'Historic memo']))->assertOk()
            ->assertSee('Historic memo')->assertSee('>Legacy</span>', false)->assertDontSee('data-document-priority=', false);
        $html = new \DOMDocument;
        $html->loadHTML($history->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($html);
        $sidebar = "//aside[@id='application-sidebar']";
        $historyUrl = route('documents.historical');
        $allUrl = route('documents.index');
        $this->assertSame(0, $xpath->query("$sidebar//a[@href='$historyUrl']")->length);
        $this->assertSame('All Documents', $xpath->evaluate("normalize-space($sidebar//a[@href='$allUrl'])"));
        $this->get(route('documents.index', ['priority' => 'Normal']))->assertOk()->assertDontSee('Historic memo');
        $this->get(route('documents.show', $historical))->assertOk()->assertSee('Not specified')->assertSee('Closed');
        foreach (range(1, 8) as $index) {
            $workflow->create($this->sender, $this->payload(['priority' => 'Urgent']));
        }
        $parameters = ['priority' => 'Urgent', 'sort' => 'priority_highest', 'per_page' => 10];
        $this->get(route('documents.index', $parameters))->assertOk()
            ->assertSee(route('documents.index', $parameters + ['page' => 2]));
        $this->get(route('documents.index', $parameters + ['page' => 2]))->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->total() === 11 && $page->pluck('priority')->all() === ['Urgent']);
    }

    public function test_dashboard_counts_only_personally_actionable_urgent_documents_and_routing_retains_priority(): void
    {
        $workflow = app(DocumentWorkflow::class);
        $urgent = $workflow->create($this->sender, $this->payload(['priority' => 'Urgent']));
        $workflow->create($this->sender, $this->payload(['priority' => 'Urgent', 'recipient_id' => $this->next->id, 'department_id' => $this->origin->id]));
        $this->send();
        $this->actingAs($this->recipient)->get(route('dashboard'))->assertOk()
            ->assertViewHas('urgentAwaitingAction', 1)->assertSee(route('documents.incoming', ['priority' => 'Urgent']));
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertViewHas('urgentAwaitingAction', 0);
        $this->act($this->recipient, $urgent, 'receive')->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk()->assertViewHas('urgentAwaitingAction', 1);
        $this->act($this->recipient, $urgent, 'forward', ['recipient_id' => $this->next->id, 'department_id' => $this->origin->id])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk()->assertViewHas('urgentAwaitingAction', 0);
        $this->actingAs($this->next)->get(route('dashboard'))->assertOk()->assertViewHas('urgentAwaitingAction', 2);
        $this->act($this->next, $urgent, 'receive')->assertSessionHasNoErrors();
        $this->act($this->next, $urgent, 'close')->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk()->assertViewHas('urgentAwaitingAction', 1);
        $this->assertSame('Urgent', $urgent->fresh()->priority);
    }

    public function test_dashboard_and_sidebar_share_real_user_specific_counts(): void
    {
        $document = $this->send();
        $this->assertSame(['incoming' => 1, 'outgoing' => 0, 'pending' => 1, 'unseen' => 1, 'completed' => 0], app(DocumentOverview::class)->forUser($this->recipient));
        $this->actingAs($this->recipient)->get(route('dashboard'))->assertOk()->assertViewHas('documentCounts', ['incoming' => 1, 'outgoing' => 0, 'pending' => 1, 'unseen' => 1, 'completed' => 0])->assertSee($document->tracking_number);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertViewHas('documentCounts', ['incoming' => 0, 'outgoing' => 0, 'pending' => 0, 'unseen' => 0, 'completed' => 0])->assertDontSee($document->tracking_number);
    }

    public function test_timeline_uses_id_tiebreaker_and_preserves_identity_snapshots(): void
    {
        $this->freezeTime();
        $document = $this->send();
        $originalName = $this->sender->name;
        $this->sender->update(['name' => 'Renamed Sender']);
        $this->origin->update(['name' => 'Renamed Department']);
        $this->act($this->recipient, $document, 'receive');
        $events = $document->events()->get();
        $this->assertSame(['created', 'sent', 'received'], $events->pluck('event_type')->all());
        $this->assertSame($originalName, $events[0]->context['actor']);
        $this->assertSame('Origin', $events[0]->context['from_department']);
        $response = $this->actingAs($this->sender)->get(route('documents.show', $document))->assertOk();
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($html);
        $this->assertSame(['Created', 'Sent', 'Received'], array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query('//*[@data-tracking-title]'))
        ));
    }

    public function test_events_cannot_be_changed_through_model_operations(): void
    {
        $event = $this->send()->events()->firstOrFail();
        $this->expectException(\LogicException::class);
        $event->update(['remarks' => 'Rewrite history']);
    }

    public function test_events_cannot_be_deleted_through_model_operations(): void
    {
        $event = $this->send()->events()->firstOrFail();
        $this->expectException(\LogicException::class);
        $event->delete();
    }

    public function test_accounts_with_document_history_cannot_be_deleted(): void
    {
        $this->send();
        $this->actingAs($this->sender)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->assertNotNull($this->sender->fresh());
    }

    public function test_guest_and_inactive_users_cannot_use_document_routes(): void
    {
        $document = $this->send();
        $this->get(route('documents.index'))->assertRedirect(route('login'));
        $this->post(route('documents.store'), $this->payload())->assertRedirect(route('login'));
        $this->get(route('documents.show', $document))->assertRedirect(route('login'));
        $this->recipient->update(['is_active' => false]);
        $this->act($this->recipient, $document, 'receive')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('pending', $document->fresh()->currentRoute->status);
    }

    public function test_forward_failure_rolls_back_title_assignment_and_audit_changes(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'receive');
        DocumentRoute::creating(fn () => throw new \RuntimeException('Forward assignment failed'));
        try {
            app(DocumentWorkflow::class)->transition($this->recipient, $document, 'forward', [
                'route_id' => $document->current_route_id, 'department_id' => $this->origin->id,
                'recipient_id' => $this->next->id, 'title' => 'Should roll back',
            ]);
            $this->fail('Expected assignment failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Forward assignment failed', $exception->getMessage());
        } finally {
            DocumentRoute::flushEventListeners();
        }
        $this->assertSame('Office memorandum', $document->fresh()->title);
        $this->assertSame('received', $document->fresh()->currentRoute->status);
        $this->assertDatabaseCount('document_routes', 1);
        $this->assertSame(0, $document->events()->whereIn('event_type', ['title_changed', 'forwarded'])->count());
    }

    public function test_returned_assignment_has_independent_seen_state_for_same_recipient(): void
    {
        $document = $this->send();
        $this->actingAs($this->recipient)->get(route('documents.show', $document));
        $firstRoute = $document->fresh()->currentRoute;
        $this->act($this->recipient, $document, 'receive');
        $this->act($this->recipient, $document, 'forward', ['department_id' => $this->origin->id, 'recipient_id' => $this->next->id]);
        $this->act($this->next, $document, 'decline', ['reason' => 'Return']);
        $this->assertNotNull($firstRoute->fresh()->seen_at);
        $this->assertNull($document->fresh()->currentRoute->seen_at);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($this->recipient)['unseen']);
    }

    public function test_destination_department_and_actor_are_revalidated_by_workflow_service(): void
    {
        $document = $this->send();
        $this->act($this->recipient, $document, 'receive');
        $this->origin->update(['is_active' => false]);
        try {
            app(DocumentWorkflow::class)->transition($this->recipient, $document, 'forward', [
                'route_id' => $document->current_route_id, 'department_id' => $this->origin->id, 'recipient_id' => $this->next->id,
            ]);
            $this->fail('Expected inactive department rejection');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('recipient_id', $exception->errors());
        }
        User::whereKey($this->recipient->id)->update(['is_active' => false]);
        try {
            app(DocumentWorkflow::class)->transition($this->recipient, $document, 'close', ['route_id' => $document->current_route_id]);
            $this->fail('Expected inactive actor rejection');
        } catch (AuthorizationException $exception) {
            $this->assertNotNull($exception);
        }
        $this->assertSame('received', $document->fresh()->currentRoute->status);
    }

    public function test_all_document_endpoints_keep_required_middleware(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (str_starts_with($route->getName() ?? '', 'documents.')) {
                foreach (['auth', 'verified', 'active'] as $middleware) {
                    $this->assertContains($middleware, $route->gatherMiddleware());
                }
            }
        }
    }
}

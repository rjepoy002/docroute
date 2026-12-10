<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\LegacyRecordLinks;
use App\Support\DocumentOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyRoutingContinuationTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();
        $this->department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        foreach ([1, 2, 3] as $id) {
            $placeholder = User::factory()->create(['is_active' => false, 'department_id' => $this->department->id]);
            DB::table('legacy_users')->insert([
                'id' => $id, 'name' => "Historic $id", 'fname' => 'Historic', 'mname' => '', 'lname' => (string) $id,
                'designation' => 'Employee', 'department' => 'OLD', 'username' => "historic$id", 'isgroup' => (int) ($id === 2), 'status' => 'Inactive',
            ]);
            DB::table('legacy_identity_mappings')->insert([
                'legacy_user_id' => $id, 'user_id' => $placeholder->id, 'state' => $id === 2 ? 'group' : 'unverified',
            ]);
        }
    }

    public function test_replay_resolves_the_terminal_leg_and_preserves_ambiguous_or_broken_histories(): void
    {
        $this->archive(1, [['Pending', 1, 2]]);
        $this->archive(2, [['Pending', 1, 2], ['Received', 1, 2], ['Change Title', 2, 3], ['Pending', 2, 3], ['Received', 2, 3], ['Pending', 3, 1]]);
        $this->archive(3, [['Pending', 1, 2], ['Declined', 2, 1]]);
        $this->archive(4, [['Pending', 1, 2], ['Received', 1, 2], ['Closed', 2, 1]], 'closed');
        $this->archive(5, [['Pending', 1, 2], ['Received', 1, 2], ['Change Title', 2, 3]]);
        $this->archive(6, [['Pending', 1, 2], ['Pending', 2, 3]]);
        $this->archive(7, []);
        $this->archive(8, [['Pending', 1, 2]], 'closed');
        $doc = $this->archive(9, []);
        $this->archive(10, []);
        DB::table('legacy_documents')->where('id', 10)->update(['id_track' => 'legacy-9', 'tracking_conflict' => true]);
        DB::table('legacy_document_logs')->insert([
            'id' => 901, 'id_track' => 'legacy-9', 'sender' => 1, 'receiver' => 2,
            'status' => 'Pending', 'date' => '2024-01-02 08:00:00', 'match_status' => 'ambiguous',
        ]);
        DB::table('legacy_log_resolutions')->insert(['legacy_log_id' => 901, 'document_id' => $doc->id]);
        DB::table('legacy_document_logs')->insert([
            'id' => 902, 'id_track' => 'legacy-9', 'sender' => 1, 'receiver' => 3,
            'status' => 'Pending', 'date' => '2024-01-01 00:00:00', 'match_status' => 'ambiguous',
        ]);
        DB::table('legacy_documents')->where('id', 10)->update(['datecreated' => '2023-12-31 00:00:00']);
        $this->assertSame(1, Artisan::call('docroute:reconstruct-legacy-routing', ['--apply' => true, '--fingerprint' => str_repeat('0', 64)]));
        $this->assertDatabaseCount('legacy_routing_projections', 0);
        $fingerprint = $this->publish();
        foreach ([
            1 => ['pending', 2, null], 2 => ['pending', 1, null], 3 => ['returned', 1, null],
            4 => ['closed', null, null], 5 => ['received', 2, null], 6 => ['unresolved', null, 'uncertain_order'],
            7 => ['unresolved', null, 'missing_history'], 8 => ['unresolved', null, 'conflicting_status'],
            9 => ['pending', 2, null], 10 => ['unresolved', null, 'ambiguous_relationship'],
        ] as $id => [$state, $holder, $reason]) {
            $this->assertDatabaseHas('legacy_routing_projections', [
                'legacy_document_id' => $id, 'state' => $state, 'holder_id' => $holder, 'unresolved_reason' => $reason,
            ]);
        }
        $this->assertSame(0, Artisan::call('docroute:reconstruct-legacy-routing', ['--apply' => true, '--fingerprint' => $fingerprint]));
        $this->assertDatabaseCount('legacy_routing_projections', 10);
        $this->assertDatabaseCount('document_events', 0);
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseCount('document_numbers', 0);
        $duplicate = Document::where('legacy_document_id', 10)->firstOrFail();
        DB::table('legacy_log_resolutions')->insert(['legacy_log_id' => 902, 'document_id' => $duplicate->id]);
        $this->assertSame(0, Artisan::call('docroute:reconstruct-legacy-routing', ['--dry-run' => true]));
        preg_match('/"fingerprint":"([a-f0-9]+)"/', Artisan::output(), $reviewed);
        $this->assertSame(0, Artisan::call('docroute:reconstruct-legacy-routing', [
            '--apply' => true, '--reconcile' => true, '--fingerprint' => $reviewed[1],
        ]));
        $this->assertDatabaseHas('legacy_routing_projections', [
            'document_id' => $duplicate->id, 'state' => 'pending', 'holder_id' => 3,
        ]);
        $this->assertDatabaseCount('legacy_routing_projections', 10);
    }

    public function test_receipt_with_a_current_sender_materializes_a_single_native_received_route(): void
    {
        $document = $this->archive(1, [['Pending', 1, 2]]);
        $second = $this->archive(2, [['Pending', 1, 2], ['Received', 1, 2]]);
        $fingerprint = $this->publish();
        $employee = $this->employee();
        $sender = $this->employee();
        $this->link($sender, 1);
        $association = $this->link($employee, 2);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($sender)['outgoing']);
        $this->actingAs($employee)->put("/documents/{$document->id}/historical/receive", [
            'version' => 1, 'association_id' => $association,
        ])->assertRedirect();
        $this->assertDatabaseHas('document_routes', [
            'document_id' => $document->id, 'status' => 'received', 'from_user_id' => $sender->id,
            'to_user_id' => $employee->id, 'sent_at' => '2024-01-02 00:00:00',
        ]);
        $this->assertDatabaseCount('document_routes', 1);
        $this->assertSame(0, Artisan::call('docroute:reconstruct-legacy-routing', ['--apply' => true, '--fingerprint' => $fingerprint]));
        $this->assertDatabaseCount('document_routes', 1);
        $this->assertSame(2, app(DocumentOverview::class)->forUser($employee)['incoming']);
        $this->assertSame(0, app(DocumentOverview::class)->forUser($sender)['outgoing']);
        $this->get(route('documents.show', $second))->assertOk()
            ->assertSee('Close remarks (optional)')->assertDontSee('Close remarks (required)');
        $close = ['version' => 1, 'association_id' => $association];
        $historicalClose = route('documents.historical.action', ['document' => $second, 'action' => 'close']);
        $this->actingAs($sender)->putJson($historicalClose, $close)->assertForbidden();
        $this->actingAs($employee)->putJson($historicalClose, $close + ['remarks' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors('remarks');
        $this->putJson($historicalClose, $close + ['remarks' => str_repeat('a', 5001)])
            ->assertUnprocessable()->assertJsonValidationErrors('remarks');
        $this->put($historicalClose, $close)->assertRedirect();
        $this->putJson($historicalClose, $close)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertNull($second->events()->where('event_type', 'closed')->sole()->remarks);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($employee)['completed']);
        $this->assertSame(1, app(DocumentOverview::class)->forUser($employee)['incoming']);
        $this->assertDatabaseCount('document_numbers', 0);
        $route = $document->fresh()->currentRoute;
        $this->put(route('documents.close', $document), ['route_id' => $route->id])->assertRedirect();
        $this->assertNotNull($route->fresh()->closed_at);
        $this->assertNull($document->events()->where('event_type', 'closed')->sole()->remarks);
    }

    public function test_receipt_without_a_linked_sender_and_forward_use_current_ownership_and_native_delivery(): void
    {
        $document = $this->archive(1, [['Pending', 1, 2]]);
        $unresolved = $this->archive(2, []);
        $this->archive(3, [['Pending', 1, 2], ['Received', 1, 2], ['Closed', 2, 1]], 'closed');
        $this->publish();
        $employee = $this->employee();
        $recipient = $this->employee();
        $association = $this->link($employee, 2);
        $this->actingAs($employee)->get('/documents/incoming?search=legacy-1')->assertOk()
            ->assertViewHas('documents', fn ($paginator) => $paginator->total() === 1)->assertSee('Historic 2');
        $this->get("/documents/{$document->id}")->assertOk()->assertSee('Unknown for imported assignment')->assertSee('Receive');
        $overview = app(DocumentOverview::class);
        $this->assertSame(['incoming' => 1, 'outgoing' => 0, 'pending' => 1, 'unseen' => 0, 'completed' => 0], $overview->forUser($employee));
        $request = ['version' => 1, 'association_id' => $association];
        $this->actingAs($recipient)->putJson("/documents/{$document->id}/historical/receive", $request)->assertForbidden();
        $this->actingAs($employee)->putJson("/documents/{$unresolved->id}/historical/receive", $request)->assertForbidden();
        $this->put("/documents/{$document->id}/historical/receive", $request)->assertRedirect();
        $this->putJson("/documents/{$document->id}/historical/receive", $request)->assertUnprocessable();
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertSame(0, $overview->forUser($employee)['pending']);
        $this->assertSame(1, $overview->forUser($employee)['incoming']);
        $this->get("/documents/{$document->id}")->assertOk()->assertSeeInOrder(['Pending', 'Received by', $employee->name]);
        $this->put("/documents/{$document->id}/historical/forward", [
            'version' => 2, 'association_id' => $association, 'title' => 'Updated title',
            'recipient_id' => $recipient->id, 'department_id' => $this->department->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('document_routes', ['document_id' => $document->id, 'from_user_id' => $employee->id, 'to_user_id' => $recipient->id, 'status' => 'pending']);
        $this->assertDatabaseHas('legacy_routing_projections', ['document_id' => $document->id, 'state' => 'consumed']);
        $this->assertDatabaseHas('documents', ['id' => $document->id, 'created_by' => $document->created_by, 'tracking_number' => $document->tracking_number]);
        $this->assertTrue(app(LegacyRecordLinks::class)->unlink($employee));
        $this->link($employee, 3);
        $this->assertSame(1, $overview->forUser($recipient)['unseen']);
        $this->actingAs($recipient)->get("/documents/{$document->id}")->assertOk()->assertSee('Updated title');
        $this->assertSame(0, $overview->forUser($recipient)['unseen']);
        $this->assertDatabaseCount('document_numbers', 0);
    }

    public function test_decline_to_unlinked_sender_creates_a_real_unseen_return_and_allows_closing(): void
    {
        $document = $this->archive(1, [['Pending', 1, 2]]);
        $otherDocument = $this->archive(2, [['Pending', 1, 2], ['Declined', 2, 1]]);
        $this->publish();
        $employee = $this->employee();
        $sender = $this->employee();
        $id = $this->link($employee, 2);
        $this->actingAs($employee)->putJson("/documents/{$document->id}/historical/decline", [
            'version' => 1, 'association_id' => $id,
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->put("/documents/{$document->id}/historical/decline", [
            'version' => 1, 'association_id' => $id, 'reason' => 'Returned to original sender',
        ])->assertRedirect('/documents/incoming');
        $this->assertDatabaseHas('legacy_routing_projections', ['document_id' => $document->id, 'state' => 'returned', 'holder_id' => 1, 'version' => 2]);
        $this->assertDatabaseCount('document_routes', 0);
        $overview = app(DocumentOverview::class);
        $this->assertSame(0, $overview->forUser($sender)['incoming']);
        $senderId = $this->link($sender, 1, 'linked');
        $this->assertSame(2, $overview->forUser($sender)['incoming']);
        $this->assertSame(1, $overview->forUser($sender)['unseen']);
        $this->assertSame(0, $overview->forUser($sender)['pending']);
        $this->actingAs($sender)->get("/documents/{$document->id}")->assertOk()->assertSee('Returned to original sender');
        $this->assertSame(0, $overview->forUser($sender)['unseen']);
        $this->putJson("/documents/{$document->id}/historical/close", [
            'version' => 2, 'association_id' => $id, 'remarks' => 'Previous reservation',
        ])->assertUnprocessable();
        $this->put("/documents/{$document->id}/historical/close", [
            'version' => 2, 'association_id' => $senderId, 'remarks' => 'Closed on return',
        ])->assertRedirect();
        $this->put("/documents/{$otherDocument->id}/historical/forward", [
            'version' => 1, 'association_id' => $senderId,
            'recipient_id' => $employee->id, 'department_id' => $this->department->id,
        ])->assertRedirect();
        $this->assertSame(0, $overview->forUser($sender)['incoming']);
        $this->assertDatabaseHas('legacy_routing_projections', ['document_id' => $document->id, 'state' => 'closed', 'holder_id' => null]);
        $this->assertDatabaseHas('legacy_documents', ['id' => 1, 'status' => 'open']);
        $event = $document->events()->where('event_type', 'closed')->sole();
        $this->assertSame($sender->id, $event->actor_id);
        $this->assertSame('Closed on return', $event->remarks);
        $this->assertNotNull($event->created_at);
    }

    public function test_projected_modal_preserves_integrity_fields_and_decline_returns_to_origin(): void
    {
        $document = $this->archive(1, [['Pending', 1, 2]]);
        $this->publish();
        $employee = $this->employee();
        $association = $this->link($employee, 2);
        $origin = '/documents/pending?sort=oldest&per_page=50';
        $tracking = route('documents.show', ['document' => $document, 'return_to' => $origin]);
        $parameters = ['document' => $document, 'action' => 'decline', 'return_to' => $origin, 'routing_modal' => '1'];
        $response = $this->actingAs($employee)->get($tracking)->assertOk()
            ->assertSee('data-routing-open="routing-decline"', false)
            ->assertSee('name="association_id" value="'.$association.'"', false)
            ->assertSee('name="version" value="1"', false)->assertDontSee('name="route_id"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'action="'.e(route('documents.historical.action', $parameters)).'"'));

        $this->put(route('documents.historical.action', $parameters), [
            'association_id' => $association, 'version' => 999, 'reason' => 'Keep this historical reason',
        ])->assertRedirect($tracking)->assertSessionHas('routing_modal', 'decline')
            ->assertSessionHasErrors(['version'], null, 'routing_action');
        $this->get($tracking)->assertOk()->assertSee('Keep this historical reason')->assertSee('data-routing-reopen', false);
        $this->put(route('documents.historical.action', $parameters), [
            'association_id' => $association, 'version' => 1, 'reason' => 'Return verified',
        ])->assertRedirect($origin);
    }

    public function test_bulk_routes_handle_mixed_native_and_projected_assignments_and_skip_unsupported_legacy_states(): void
    {
        $employee = $this->employee();
        $sender = $this->employee();
        $native = app(DocumentWorkflow::class)->create($sender, [
            'title' => 'Native bulk memo', 'recipient_id' => $employee->id, 'department_id' => $this->department->id,
        ]);
        $receive = $this->archive($native->id, [['Pending', 1, 2]]);
        $decline = $this->archive($native->id + 1, [['Pending', 1, 2]]);
        $unsupported = $this->archive($native->id + 2, [['Pending', 1, 2], ['Received', 1, 2]]);
        $this->publish();
        $association = $this->link($employee, 2);
        $snapshot = DB::table('legacy_document_logs')->orderBy('id')->get()->toArray();
        $archive = DB::table('legacy_documents')->orderBy('id')->get()->toArray();
        $nativeToken = "native:{$native->id}:route:{$native->current_route_id}";
        $legacyToken = "legacy:{$receive->legacy_document_id}:projection:1:$association";
        $unsupportedToken = "legacy:{$unsupported->legacy_document_id}:projection:1:$association";

        $this->actingAs($employee)->get(route('documents.incoming'))->assertOk()
            ->assertSee($nativeToken)->assertSee($legacyToken)
            ->assertSee($unsupported->tracking_number)->assertSee($unsupportedToken)
            ->assertViewHas('bulkSelections', fn ($selections) => $selections[$unsupported->id]['actions'] === ['forward', 'close']);
        $this->postJson(route('documents.bulk-receive'), [
            'documents' => [$nativeToken, $legacyToken, $unsupportedToken],
        ])->assertOk()->assertSessionHas('document_bulk_result', fn ($result) => $result['processed'] === 2 && $result['skipped'] === 1);
        $this->assertSame('received', $native->fresh()->currentRoute->status);
        $this->assertSame('received', $receive->routingProjection()->firstOrFail()->state);
        $this->assertNull($receive->fresh()->current_route_id);
        $this->assertNull($receive->routingProjection()->firstOrFail()->seen_at);
        $this->assertSame(1, $receive->events()->where('event_type', 'received')->count());
        $this->assertSame(0, $unsupported->events()->count());
        $this->postJson(route('documents.bulk-receive'), ['documents' => [$nativeToken, $legacyToken]])
            ->assertOk()->assertSessionHas('document_bulk_result.skipped', 2);
        $this->assertSame(1, $receive->events()->where('event_type', 'received')->count());

        $reason = 'Return this projected assignment';
        $this->postJson(route('documents.bulk-decline'), [
            'documents' => ["legacy:{$decline->legacy_document_id}:projection:1:$association"], 'reason' => $reason,
        ])->assertOk()->assertSessionHas('document_bulk_result.processed', 1);
        $this->assertSame('returned', $decline->routingProjection()->firstOrFail()->state);
        $this->assertSame($reason, $decline->events()->where('event_type', 'declined')->sole()->remarks);
        $projectedToken = "legacy:{$receive->legacy_document_id}:projection:2:$association";
        $this->postJson(route('documents.bulk-forward'), [
            'documents' => [$nativeToken, $projectedToken],
            'department_id' => $sender->department_id, 'recipient_id' => $sender->id, 'remarks' => 'Route both copies',
        ])->assertOk()->assertSessionHas('document_bulk_result.processed', 2);
        $this->assertSame('consumed', $receive->routingProjection()->firstOrFail()->state);
        $this->assertSame('continued', $receive->fresh()->legacy_state);
        $this->assertSame($sender->id, $receive->fresh()->currentRoute->to_user_id);
        $this->assertSame('Route both copies', $receive->events()->where('event_type', 'forwarded')->sole()->remarks);
        $this->get(route('documents.index'))->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->where('legacy_document_id', $receive->legacy_document_id)->count() === 1);

        $forwardedRoute = $native->fresh()->currentRoute;
        app(DocumentWorkflow::class)->transition($sender, $native, 'receive', ['route_id' => $forwardedRoute->id]);
        $mixedClose = [
            "native:{$native->id}:route:{$forwardedRoute->id}",
            "legacy:{$decline->legacy_document_id}:projection:2:".$this->link($sender, 1),
        ];
        $this->actingAs($sender)->postJson(route('documents.bulk-close'), ['documents' => $mixedClose])
            ->assertOk()->assertSessionHas('document_bulk_result.processed', 2);
        $this->assertNull($native->events()->where('event_type', 'closed')->sole()->remarks);
        $this->assertNull($decline->events()->where('event_type', 'closed')->sole()->remarks);

        $this->actingAs($employee)->postJson(route('documents.bulk-close'), [
            'documents' => [$unsupportedToken], 'remarks' => " \t\n ",
        ])->assertOk()->assertSessionHas('document_bulk_result.processed', 1);
        $this->assertSame('closed', $unsupported->routingProjection()->firstOrFail()->state);
        $this->assertNull($unsupported->events()->where('event_type', 'closed')->sole()->remarks);
        $this->assertEquals($snapshot, DB::table('legacy_document_logs')->orderBy('id')->get()->toArray());
        $this->assertEquals($archive, DB::table('legacy_documents')->orderBy('id')->get()->toArray());
    }

    public function test_incoming_unseen_sort_and_count_follow_reliable_historical_delivery(): void
    {
        $delivered = $this->archive(1, [['Pending', 1, 2]]);
        $unspecified = $this->archive(2, [['Pending', 1, 2]]);
        $this->publish();
        $employee = $this->employee();
        $sender = $this->employee();
        $this->link($employee, 2);
        $delivered->routingProjection()->update(['delivered_at' => now()]);
        $workflow = app(DocumentWorkflow::class);
        $native = $workflow->create($sender, [
            'title' => 'Native urgent memo', 'priority' => 'Urgent',
            'recipient_id' => $employee->id, 'department_id' => $this->department->id,
        ]);
        $workflow->view($employee, $native);

        $origin = '/documents/incoming?sort=unseen_first';
        $this->actingAs($employee)->get($origin)->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->pluck('id')->all() === [$delivered->id, $native->id, $unspecified->id])
            ->assertViewHas('unseenIds', [$delivered->id => true])
            ->assertViewHas('documentCounts', fn ($counts) => $counts['unseen'] === 1);
        $this->get(route('documents.show', ['document' => $delivered, 'return_to' => $origin]))
            ->assertOk()->assertSee($origin)->assertDontSee('data-incoming-unseen', false);
        $this->assertSame('pending', $delivered->routingProjection()->firstOrFail()->state);
        $this->assertNotNull($delivered->routingProjection()->firstOrFail()->seen_at);
        $this->assertNull($unspecified->routingProjection()->firstOrFail()->seen_at);
        $this->get($origin)->assertOk()->assertViewHas('unseenIds', [])->assertDontSee('data-incoming-unseen', false);
    }

    public function test_legacy_tracking_preserves_repeated_status_events_and_original_references(): void
    {
        $document = $this->archive(1, [
            ['Pending', 1, 2], ['Received', 1, 2], ['Pending', 2, 3],
            ['Received', 2, 3], ['Pending', 3, 2],
        ]);
        $this->publish();
        $employee = $this->employee();
        $this->link($employee, 2);
        $response = $this->actingAs($employee)->get(route('documents.show', [
            'document' => $document, 'return_to' => '/documents/historical?search=Sample',
        ]))->assertOk()->assertViewHas('documentOrigin', 'index')
            ->assertViewHas('returnTo', '/documents?search=Sample')
            ->assertSee('data-routing-open="routing-receive"', false);
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($html);
        $this->assertSame(1, $xpath->query("//nav[@aria-label='Breadcrumb']//a[@data-document-list-return and @href='/documents?search=Sample']")->length);
        $events = "//*[@id='tracking-history']//*[@data-tracking-event]";
        $this->assertSame(0, $xpath->query("$events//span[contains(@class,'ring-inset')]")->length);
        $this->assertSame(['Pending', 'Received', 'Pending', 'Received', 'Pending'], array_map(
            fn ($node) => trim($node->textContent),
            iterator_to_array($xpath->query("$events/div[1]/p"))
        ));
        $this->assertSame(3, $xpath->query("$events//*[@data-tracking-transfer and @aria-hidden='true']")->length);
        $response->assertSee('Historic 1')->assertSee('Historic 2');
        $this->assertSame(0, $xpath->query("$events//*[self::button or self::details or @popover or contains(text(),'#101') or contains(text(),'Legacy')]")->length);
        $this->assertDatabaseHas('legacy_document_logs', ['id' => 101, 'sender' => 1, 'receiver' => 2]);
        $this->assertSame(1, $xpath->query("//*[@id='tracking-history']//*[@data-tracking-date]")->length);
    }

    public function test_registry_shares_resolved_history_without_legacy_account_ownership_or_raw_archive_fields(): void
    {
        $document = $this->archive(1, [['Pending', 1, 2], ['Received', 1, 2]]);
        $restricted = $this->archive(2, []);
        DB::table('legacy_document_logs')->where('id', 101)->update(['remarks' => 'Private historical remark']);
        $document->update(['description' => 'Private historical description https://private.example/file']);
        $this->publish();
        $document->routingProjection()->update(['delivered_at' => now()]);
        $snapshot = DB::table('legacy_document_logs')->orderBy('id')->get()->all();

        $outsider = $this->employee();
        $holder = $this->employee();
        $association = $this->link($holder, 2);
        $this->actingAs($outsider)->get(route('documents.index'))->assertOk()
            ->assertSee($document->tracking_number)->assertDontSee($restricted->tracking_number)
            ->assertViewHas('documents', fn ($page) => $page->total() === 1);
        $this->get(route('documents.show', $restricted))->assertForbidden();
        $this->getJson(route('documents.show', $document))->assertOk()->assertViewHas('registryOnly', true)
            ->assertSee('Historic 1')->assertSee('Historic 2')->assertSee('OLD')
            ->assertSee('Pending')->assertSee('Received')
            ->assertDontSee('Private historical remark')->assertDontSee('Private historical description')
            ->assertDontSee('private.example')->assertDontSee('Current linked employee')
            ->assertDontSee('Legacy reference')->assertDontSee('Assignment seen');
        $this->assertNull($document->routingProjection()->sole()->seen_at);
        $this->assertSame(0, $document->events()->count());

        $forward = [
            'version' => 1, 'association_id' => $association,
            'department_id' => $this->department->id, 'recipient_id' => $holder->id, 'remarks' => 'Private continued remark',
        ];
        $action = route('documents.historical.action', [$document, 'forward']);
        $this->putJson($action, $forward)->assertForbidden();
        $this->actingAs($holder)->put($action, $forward)->assertRedirect();
        $this->actingAs($outsider)->get(route('documents.index'))->assertOk()
            ->assertViewHas('documents', fn ($page) => $page->pluck('id')->all() === [$document->id]);
        $this->get(route('documents.show', $document))->assertOk()
            ->assertSee('Forwarded')->assertDontSee('Private continued remark');
        $this->assertNull($document->fresh()->currentRoute->seen_at);
        $this->assertEquals($snapshot, DB::table('legacy_document_logs')->orderBy('id')->get()->all());
    }

    public function test_tracking_groups_manila_dates_and_keeps_incomplete_events_without_inventing_time(): void
    {
        $document = $this->archive(1, [['Pending', 1, 2], ['Received', 1, 2], ['Pending', 2, 3]]);
        $empty = $this->archive(2, []);
        DB::table('legacy_document_logs')->where('id', 101)->update(['date' => '2024-01-01 23:59:56', 'remarks' => "Line 1\n<Original case>"]);
        DB::table('legacy_document_logs')->where('id', 102)->update(['date' => '2024-01-01 23:59:56']);
        DB::table('legacy_document_logs')->where('id', 103)->update(['date' => '2024-01-02 00:01:00']);
        DB::table('legacy_document_logs')->insert([
            'id' => 104, 'id_track' => 'legacy-1', 'sender' => 99, 'receiver' => 99,
            'status' => 'Historical note', 'date' => '0000-00-00 00:00:00', 'legacy_document_id' => 1, 'match_status' => 'matched',
        ]);
        $employee = $this->employee();
        $this->link($employee, 1);
        $response = $this->actingAs($employee)->get(route('documents.show', $document))->assertOk()
            ->assertSeeInOrder(['01 January 2024', '11:59 PM', 'Received by', '02 January 2024', '12:01 AM', 'Date unavailable', 'Historical note'])
            ->assertSee('Historic 2')->assertSee("Line 1\n<Original case>")->assertDontSee('<Original case>', false);
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($html);
        $this->assertSame(4, $xpath->query('//*[@data-tracking-event]')->length);
        $this->assertSame(3, $xpath->query('//*[@data-tracking-date]')->length);
        $this->assertSame(1, $xpath->query('//*[@data-tracking-remarks]')->length);
        $this->assertSame(0, $xpath->query('(//*[@data-tracking-event])[last()]/div[1]/time')->length);
        $remark = $xpath->query('(//*[@data-tracking-event])[1]/p[@data-tracking-remarks]')->item(0);
        $this->assertSame("Line 1\n<Original case>", $remark->textContent);
        $this->assertStringContainsString('italic', $remark->getAttribute('class'));
        $this->assertStringNotContainsString('bg-', $remark->getAttribute('class'));
        $this->assertStringContainsString('Historic 2', $xpath->evaluate('string((//*[@data-tracking-remarks])[1]/preceding-sibling::p[1])'));
        $this->assertDatabaseHas('legacy_document_logs', ['id' => 101, 'remarks' => "Line 1\n<Original case>"]);
        $this->get(route('documents.show', $empty))->assertOk()->assertSee('No tracking history available.')
            ->assertDontSee('data-tracking-event', false);
    }

    private function employee(): User
    {
        return User::factory()->create(['department_id' => $this->department->id, 'google_id' => fake()->unique()->uuid()]);
    }

    private function link(User $user, int $legacy, string $status = 'confirmed'): int
    {
        return DB::table('legacy_record_associations')->insertGetId([
            'user_id' => $user->id, 'legacy_user_id' => $legacy, 'reserved_user_id' => $user->id,
            'reserved_legacy_user_id' => $legacy, 'authorized_by' => $user->id, 'status' => $status, 'linked_at' => now(), 'evidence' => 'Synthetic fixture',
        ]);
    }

    private function archive(int $id, array $rows, string $status = 'open'): Document
    {
        DB::table('legacy_documents')->insert([
            'id' => $id, 'id_track' => "legacy-$id", 'title' => "Sample $id", 'description' => '',
            'author' => 1, 'datecreated' => '2024-01-01 08:00:00', 'status' => $status, 'tracking_conflict' => false,
        ]);
        foreach ($rows as $index => [$type, $sender, $receiver]) {
            DB::table('legacy_document_logs')->insert([
                'id' => $id * 100 + $index + 1, 'id_track' => "legacy-$id", 'sender' => $sender, 'receiver' => $receiver,
                'status' => $type, 'date' => '2024-01-02 08:00:00', 'legacy_document_id' => $id, 'match_status' => 'matched',
            ]);
        }
        $document = DB::table('documents')->insertGetId([
            'legacy_document_id' => $id, 'legacy_state' => 'review', 'tracking_number' => "legacy-$id",
            'original_tracking_number' => "legacy-$id", 'title' => "Sample $id",
            'created_by' => DB::table('legacy_identity_mappings')->where('legacy_user_id', 1)->value('user_id'),
            'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-02 00:00:00',
        ]);

        return Document::findOrFail($document);
    }

    private function publish(): string
    {
        $this->assertSame(0, Artisan::call('docroute:reconstruct-legacy-routing', ['--dry-run' => true]));
        $this->assertDatabaseCount('legacy_routing_projections', 0);
        preg_match('/"fingerprint":"([a-f0-9]+)"/', Artisan::output(), $matches);
        $this->assertSame(0, Artisan::call('docroute:reconstruct-legacy-routing', ['--apply' => true, '--fingerprint' => $matches[1]]));

        return $matches[1];
    }
}

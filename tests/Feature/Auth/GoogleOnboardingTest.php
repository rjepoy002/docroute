<?php

namespace Tests\Feature\Auth;

use App\Models\Department;
use App\Models\Document;
use App\Models\User;
use App\Services\LegacyRecordLinks;
use App\Support\DocumentOverview;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GoogleOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_picker_links_a_surname_match_and_refreshes_all_queue_counts(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $employee = User::factory()->create(['google_id' => 'picker', 'first_name' => 'Current', 'last_name' => "O'Neil"]);
        $holder = User::factory()->create(['google_id' => 'existing-holder']);
        $historical = $this->historical(91, $department, ['status' => 'Inactive', 'isgroup' => 1]);
        DB::table('legacy_identity_mappings')->where('legacy_user_id', 91)->update(['state' => 'group']);
        $this->historical(92, $department, ['fname' => 'Already Claimed']);
        DB::table('legacy_record_associations')->insert([
            'user_id' => $holder->id, 'legacy_user_id' => 92, 'reserved_user_id' => $holder->id,
            'reserved_legacy_user_id' => 92, 'status' => 'confirmed', 'linked_at' => now(),
            'authorized_by' => $holder->id, 'evidence' => 'Existing claim',
        ]);
        $ids = [$this->historicalDocument(91, $historical, 'review'), $this->historicalDocument(92, $historical, 'review')];
        foreach ([91 => [92, 91], 92 => [91, 92]] as $legacyId => [$sender, $recipient]) {
            DB::table('legacy_routing_projections')->insert([
                'document_id' => $ids[$legacyId - 91], 'legacy_document_id' => $legacyId,
                'sender_id' => $sender, 'holder_id' => $recipient, 'state' => 'pending',
                'delivered_at' => now(), 'evidence' => '[]',
            ]);
        }

        $this->actingAs($employee)->get('/dashboard')->assertOk()->assertSee('Not linked')->assertSee('Link Account')
            ->assertViewHas('documentCounts', ['incoming' => 0, 'outgoing' => 0, 'pending' => 0, 'unseen' => 0, 'completed' => 0]);
        $picker = $this->get('/profile/previous-records/link')->assertOk()->assertSee('Anna Marie Maria O')
            ->assertDontSee('Already Claimed')->assertDontSee('private-username');
        preg_match('/<option value="([a-zA-Z0-9]{32})"/', $picker->getContent(), $selection);
        $this->post('/profile/previous-records/link', ['candidate' => str_repeat('x', 32)])->assertForbidden();
        $this->post('/profile/previous-records/link', ['candidate' => $selection[1]])->assertRedirect('/dashboard');

        $this->assertSame('Current', $employee->fresh()->first_name);
        $this->assertDatabaseHas('legacy_record_associations', ['reserved_legacy_user_id' => 91, 'reserved_user_id' => $employee->id]);
        $this->assertDatabaseHas('legacy_record_associations', ['reserved_legacy_user_id' => 92, 'reserved_user_id' => $holder->id]);
        $this->assertDatabaseHas('documents', ['id' => $ids[0], 'created_by' => $historical->id, 'current_route_id' => null]);
        $this->get('/dashboard')->assertOk()->assertViewHas('documentCounts',
            ['incoming' => 1, 'outgoing' => 1, 'pending' => 1, 'unseen' => 1, 'completed' => 0]);
        $this->get(route('documents.index'))->assertOk()->assertSee('Historical record 91')->assertSee('Historical record 92');
        $this->assertFalse(LegacyRecordLinks::routingAssociation($employee)->exists());
        $this->put(route('documents.historical.action', [$ids[0], 'receive']), [
            'association_id' => DB::table('legacy_record_associations')->where('user_id', $employee->id)->value('id'),
            'version' => 1,
        ])->assertForbidden();
        $this->post(route('profile.legacy-unlink'), ['unlink_confirmation' => 'UNLINK'])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertViewHas('documentCounts',
            ['incoming' => 0, 'outgoing' => 0, 'pending' => 0, 'unseen' => 0, 'completed' => 0]);
    }

    public function test_administrator_can_claim_from_settings_and_a_stale_picker_cannot_transfer_the_claim(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $this->historical(91, $department);
        $admin = User::factory()->create(['role' => 'admin', 'google_id' => 'profile-admin', 'last_name' => "O'Neil"]);
        $employee = User::factory()->create(['last_name' => "O'Neil"]);

        $this->actingAs($admin)->get('/dashboard?profile=settings')->assertOk()
            ->assertSee('Not linked')->assertSee('Link Account');
        $this->get(route('profile.legacy-picker'))->assertOk();
        $adminPicker = session('legacy_picker');

        $this->actingAs($employee)->get(route('profile.legacy-picker'))->assertOk();
        $employeePicker = session('legacy_picker');

        $this->actingAs($admin)->withSession(['legacy_picker' => $adminPicker])
            ->post(route('profile.legacy-claim'), ['candidate' => array_key_first($adminPicker['tokens'])])
            ->assertRedirect('/dashboard');
        $this->assertSame('admin', $admin->fresh()->role);
        $this->patchJson(route('profile.update'), ['first_name' => 'Admin', 'last_name' => 'Changed'])->assertOk();
        $this->get(route('profile.legacy-picker'))->assertRedirect(route('dashboard', ['profile' => 'settings']));

        $this->actingAs($employee)->withSession(['legacy_picker' => $employeePicker])
            ->post(route('profile.legacy-claim'), ['candidate' => array_key_first($employeePicker['tokens'])])
            ->assertRedirect(route('dashboard', ['profile' => 'settings']))
            ->assertSessionHas('legacy_link_feedback', fn ($message) => str_contains($message, 'already linked'));
        $this->assertDatabaseHas('legacy_record_associations', ['reserved_legacy_user_id' => 91, 'reserved_user_id' => $admin->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id, 'type' => 'legacy.admin_conflict']);
    }

    public function test_profile_picker_ranks_normalized_surnames_and_first_names_and_excludes_unrelated_accounts(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $user = User::factory()->create(['first_name' => 'Ana Maria', 'last_name' => '  DEL   ROSARIO  ']);
        $this->historical(91, $department, ['fname' => 'Alma', 'lname' => 'Del Rosario']);
        $this->historical(92, $department, ['fname' => 'Ana Celia', 'lname' => 'del rosario']);
        $this->historical(93, $department, ['fname' => 'ANA  MARIA', 'lname' => " deL\t  rOSARIO "]);
        $this->historical(94, $department, ['fname' => 'Ana Maria', 'lname' => 'Rosario']);
        $this->historical(95, $department, ['fname' => 'Unrelated', 'lname' => 'Rosariosa']);
        $this->historical(96, $department, ['fname' => 'Unrelated', 'lname' => 'Del Cruz']);

        $this->actingAs($user)->get(route('profile.legacy-picker', ['inline' => 1]))
            ->assertOk()
            ->assertSeeInOrder(['ANA  MARIA', 'Ana Celia', 'Alma', 'Ana Maria Maria Rosario'])
            ->assertSee('Operations')->assertSee('Historical designation')
            ->assertDontSee('Unrelated')->assertDontSee('auth-layout', false);
        $this->assertSame([93, 92, 91, 94], array_values(session('legacy_picker.tokens')));
    }

    public function test_profile_picker_uses_the_new_saved_surname_and_expires_the_old_suggestions(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $user = User::factory()->create(['first_name' => 'Ana', 'last_name' => 'Cruz']);
        $this->historical(91, $department, ['lname' => 'Cruz']);
        $this->historical(92, $department, ['lname' => 'Santos']);

        $this->actingAs($user)->get(route('profile.legacy-picker'))->assertOk()->assertSee('Cruz')->assertDontSee('Santos');
        $oldToken = array_key_first(session('legacy_picker.tokens'));

        $this->patchJson(route('profile.update'), ['first_name' => 'Ana', 'last_name' => 'Santos'])->assertOk();
        $this->post(route('profile.legacy-claim'), ['candidate' => $oldToken])
            ->assertRedirect(route('profile.legacy-picker'))->assertSessionHasErrors('candidate');
        $this->assertDatabaseCount('legacy_record_associations', 0);
        $this->get(route('profile.legacy-picker'))->assertOk()->assertSee('Santos')->assertDontSee('Cruz');

        $this->patchJson(route('profile.update'), ['first_name' => 'Ana', 'last_name' => 'Missing'])->assertOk();
        $this->get(route('profile.legacy-picker'))->assertOk()
            ->assertSee('No matching previous DocRoute accounts found. Please check the last name in your Profile Settings.')
            ->assertDontSee('Cruz')->assertDontSee('Santos')->assertDontSee('Show All Accounts');
        $this->assertSame([], session('legacy_picker.tokens'));
    }

    public function test_verified_unregistered_google_account_starts_restricted_onboarding(): void
    {
        $identity = (new GoogleUser)->setRaw(['email_verified' => true, 'given_name' => 'Example'])
            ->map(['id' => 'onboarding-subject', 'email' => 'onboarding@example.test']);
        $provider = \Mockery::mock();
        $provider->shouldReceive('user')->once()->andReturn($identity);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
        $this->get('/auth/google/callback?code=fixture')->assertRedirect('/onboarding');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->get('/onboarding')->assertOk()->assertSee('Complete your profile');
        $this->get('/documents')->assertRedirect(route('login'));
    }

    public function test_self_confirmation_grants_access_and_linked_status_still_works(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $transfer = Department::create(['code' => 'NEW', 'name' => 'New Department']);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $historyUser = $this->historical(41, $department);
        $historical = $this->historicalDocument(41, $historyUser, 'closed');
        $review = $this->historicalDocument(42, $historyUser, 'review');
        $this->historical(44, $department, ['isgroup' => 1, 'designation' => 'Not a personal identity']);
        $this->historical(45, $department, ['status' => 'Inactive', 'designation' => 'Inactive fixture']);
        $this->historical(46, $department, ['type' => 'admin', 'designation' => 'Privileged fixture']);

        $profile = ['first_name' => '  ANNA  MARIE ', 'last_name' => 'o’neil', 'middle_initial' => 'm.',
            'department_id' => $transfer->id, 'designation' => 'New designation'];
        $this->withSession(['google_onboarding' => $this->proof()]);
        $this->post('/onboarding/find', $profile + ['email' => 'forged@example.test'])->assertSessionHasErrors('email');
        $this->post('/onboarding/find', $profile)->assertRedirect('/onboarding/matches');
        $match = $this->get('/onboarding/matches')->assertOk()->assertSee('Possible existing accounts found')
            ->assertSee("Anna Marie Maria O'Neil")->assertSee('Operations')->assertSee('onboarding@example.test')
            ->assertDontSee('private-username')->assertDontSee('Privileged fixture')->assertDontSee('Inactive fixture')
            ->assertSee('Not a personal identity')->assertSee('This historical identity is unavailable for linking.');
        preg_match('/name="candidate" value="([a-zA-Z0-9]+)"/', $match->getContent(), $token);
        $this->post('/onboarding/confirm', ['candidate' => str_repeat('x', 32)])->assertForbidden();
        $this->post('/onboarding/confirm', ['candidate' => $token[1]])->assertRedirect('/dashboard');
        $this->assertDatabaseCount('google_onboarding_requests', 0);
        $employee = User::where('google_id', 'onboarding-subject')->firstOrFail();
        $this->assertSame('employee', $employee->role);
        $this->assertSame($transfer->id, $employee->department_id);
        $this->assertDatabaseHas('documents', ['id' => $historical, 'created_by' => $historyUser->id]);
        $this->assertAuthenticatedAs($employee);
        $this->assertDatabaseHas('legacy_record_associations', ['user_id' => $employee->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('legacy_operational_audits', ['actor_id' => $employee->id, 'action' => 'legacy.match_confirmed']);
        $this->get('/documents/'.$historical)->assertOk()->assertSee('Historical record 41');
        $this->get('/documents/'.$review)->assertOk()->assertSee('read-only');
        $this->get('/documents?search=fixture-41')->assertOk()->assertSee('Historical record 41');
        $this->get('/dashboard')->assertOk()->assertSee('Your previous documents and routing history');
        // Represent an independently authorized association from before self-confirmation.
        DB::table('legacy_record_associations')->where('user_id', $employee->id)
            ->update(['status' => 'linked', 'authorized_by' => $admin->id, 'evidence' => 'preexisting independent evidence']);
        $this->get('/documents/'.$historical)->assertOk()->assertSee('Historical record 41')->assertSee('Unlink Previous Records');
        $this->get('/documents/'.$review)->assertOk()->assertSee('Historical details and tracking are read-only');
        $this->get('/documents?search=fixture-41')->assertOk()->assertSee('Historical record 41');
        $this->assertSame(1, app(DocumentOverview::class)->forUser($employee)['completed']);

        $nativeNumber = DB::table('document_numbers')->insertGetId(['year' => 2026, 'allocated_at' => now()]);
        $native = Document::create(['created_by' => $employee->id, 'document_number_id' => $nativeNumber,
            'tracking_number' => 'DR-2026-000001', 'title' => 'Employee native document']);
        $route = $native->routes()->create(['from_user_id' => $employee->id, 'to_user_id' => $admin->id,
            'from_department_id' => $transfer->id, 'to_department_id' => $department->id, 'status' => 'pending', 'sent_at' => now()]);
        $native->update(['current_route_id' => $route->id]);
        $independent = Document::findOrFail($this->historicalDocument(43, $historyUser, 'closed'));
        $direct = $independent->routes()->create(['from_user_id' => $employee->id, 'to_user_id' => $admin->id,
            'from_department_id' => $transfer->id, 'to_department_id' => $department->id, 'status' => 'closed', 'sent_at' => now()]);
        $independent->update(['current_route_id' => $direct->id]);
        $before = $employee->fresh()->getAttributes();
        foreach (['', 'unlink', 'Unlink', 'UNLINK ', ' UNLINK'] as $invalid) {
            $this->post('/profile/previous-records/unlink', ['unlink_confirmation' => $invalid])
                ->assertSessionHasErrors('unlink_confirmation');
        }
        $this->from('/dashboard')->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK'])
            ->assertSessionHas('legacy_link_feedback', 'Previous records successfully unlinked.');
        $this->assertAuthenticatedAs($employee);
        $this->assertSame($before, $employee->fresh()->getAttributes());
        $this->get('/documents/'.$historical)->assertOk()->assertViewHas('registryOnly', true);
        $this->get('/documents/'.$review)->assertForbidden();
        $this->get('/documents/'.$native->id)->assertOk()->assertSee('Employee native document');
        $this->get('/documents/'.$independent->id)->assertOk()->assertSee('Historical record 43');
        $this->assertSame(0, app(DocumentOverview::class)->forUser($employee)['completed']);
        $this->assertDatabaseCount('legacy_record_associations', 1);
        $this->assertDatabaseCount('document_numbers', 1);
        $this->assertDatabaseHas('legacy_operational_audits', ['actor_id' => $employee->id, 'action' => 'legacy.records_unlinked']);

        $this->post('/profile/previous-records/find', $profile)->assertRedirect('/profile/previous-records/matches');
        $results = $this->get('/profile/previous-records/matches')->assertOk();
        preg_match('/name="candidate" value="([a-zA-Z0-9]+)"/', $results->getContent(), $token);
        $this->post('/profile/previous-records/confirm', ['candidate' => $token[1]])->assertSessionHasNoErrors();
        $this->get('/documents/'.$historical)->assertOk()->assertSee('Historical record 41');
        $this->assertDatabaseHas('legacy_operational_audits', ['actor_id' => $employee->id, 'action' => 'legacy.records_relinked']);
        $this->assertDatabaseCount('users', 6);
    }

    public function test_historical_participation_controls_lists_timelines_and_counters_without_routing(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['google_id' => 'archive-reader', 'department_id' => $department->id]);
        $this->historical(51, $department);
        $other = $this->historical(52, $department);
        $sent = $this->historicalDocument(61, $other, 'review');
        $received = $this->historicalDocument(62, $other, 'closed');
        $unresolved = $this->historicalDocument(63, $other, 'review');
        $resolved = $this->historicalDocument(64, $other, 'review');
        DB::table('legacy_documents')->whereIn('id', [61, 63, 64])->update(['status' => 'open']);

        foreach ([
            [61, 51, 52, 61, 'matched', 'Archived sender evidence'],
            [62, 52, 51, 62, 'matched', 'Archived receiver evidence'],
            [63, 51, 52, null, 'ambiguous', 'Unresolved private remark'],
            [64, 52, 51, null, 'ambiguous', 'Reviewed archive evidence'],
        ] as [$id, $sender, $receiver, $archiveId, $match, $remarks]) {
            DB::table('legacy_document_logs')->insert([
                'id' => $id, 'id_track' => "fixture-$id", 'sender' => $sender, 'receiver' => $receiver,
                'legacy_document_id' => $archiveId, 'match_status' => $match, 'remarks' => $remarks,
                'date' => '2024-01-01 08:00:00', 'status' => 'Pending',
            ]);
        }
        DB::table('legacy_log_resolutions')->insert(['legacy_log_id' => 64, 'document_id' => $resolved]);
        DB::table('legacy_record_associations')->insert([
            'user_id' => $employee->id, 'legacy_user_id' => 51, 'reserved_user_id' => $employee->id,
            'reserved_legacy_user_id' => 51, 'authorized_by' => $admin->id, 'status' => 'linked',
            'linked_at' => now(), 'evidence' => 'Independent employee ownership',
        ]);

        $this->actingAs($employee)->get(route('documents.index'))->assertOk()
            ->assertSee('All Documents')->assertSee('Historical record 61')->assertSee('Historical record 62')
            ->assertSee('Historical record 64')->assertDontSee('Historical record 63');
        $this->get('/documents?search=fixture-61&status=review')->assertOk()->assertSee('Historical record 61');
        $this->get("/documents/$sent")->assertOk()->assertSee('Archived sender evidence')->assertSee('read-only');
        $this->get("/documents/$received")->assertOk()->assertSee('Archived receiver evidence');
        $this->get("/documents/$resolved")->assertOk()->assertSee('Reviewed archive evidence')->assertDontSee('Unresolved private remark');
        $this->get("/documents/$unresolved")->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertViewHas('historicalCounts', [
            'historical' => 3, 'historical_open' => 2, 'historical_closed' => 1,
        ])->assertSee('Historical record 61');
        $this->get('/documents/incoming')->assertOk()->assertDontSee('Historical record 61');
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseCount('document_events', 0);

        $reviewDocument = Document::findOrFail($sent);
        $route = $reviewDocument->routes()->create([
            'from_user_id' => $other->id, 'to_user_id' => $employee->id, 'status' => 'pending',
            'from_department_id' => $department->id, 'to_department_id' => $department->id, 'sent_at' => now(),
        ]);
        $reviewDocument->update(['current_route_id' => $route->id]);
        $this->get("/documents/$sent")->assertOk()->assertSee('read-only');
        $this->put("/documents/$sent/receive", ['route_id' => $route->id])->assertForbidden();
        $this->assertNull($route->fresh()->seen_at);
        $this->assertDatabaseCount('document_events', 0);

        $this->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK'])->assertSessionHasNoErrors();
        $this->get(route('documents.index'))->assertOk()->assertDontSee('Historical record 61');
        $this->get("/documents/$sent")->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertViewHas('historicalCounts', [
            'historical' => 0, 'historical_open' => 0, 'historical_closed' => 0,
        ]);
        DB::table('legacy_identity_mappings')->where('legacy_user_id', 51)->update([
            'user_id' => $employee->id, 'legacy_login_enabled' => true, 'legacy_credential_migrated_at' => now(),
        ]);
        $this->get("/documents/$received")->assertOk()->assertSee('Archived receiver evidence');
        $this->actingAs($admin)->get("/documents/$unresolved")->assertOk()->assertDontSee('Unresolved private remark');
    }

    public function test_existing_confirmed_group_association_displays_all_traceable_records(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $employee = User::factory()->create(['google_id' => 'bound-archive-reader']);
        $unrelated = User::factory()->create(['name' => $employee->name, 'google_id' => 'unrelated-archive-reader']);
        $group = $this->historical(89, $department, ['isgroup' => 1]);
        DB::table('legacy_identity_mappings')->where('legacy_user_id', 89)->update(['state' => 'group']);
        $other = $this->historical(90, $department);

        $active = DB::table('legacy_record_associations')->insertGetId([
            'user_id' => $employee->id, 'legacy_user_id' => 89, 'authorized_by' => $employee->id,
            'status' => 'confirmed', 'linked_at' => now(), 'reserved_user_id' => $employee->id,
            'reserved_legacy_user_id' => 89, 'evidence' => 'self-confirmed via verified Google account',
        ]);

        $details = [];
        for ($id = 1; $id <= 292; $id++) {
            $details[$id] = $this->historicalDocument($id, $id <= 4 ? $group : $other, $id <= 275 ? 'review' : 'closed');
        }
        DB::table('legacy_documents')->where('id', '<=', 270)->update(['status' => 'open']);
        for ($id = 1; $id <= 541; $id++) {
            $archive = ($id - 1) % 292 + 1;
            DB::table('legacy_document_logs')->insert([
                'id' => $id, 'id_track' => "fixture-$archive", 'sender' => $id <= 61 ? 89 : 90,
                'receiver' => $id <= 61 ? 90 : 89, 'legacy_document_id' => $archive, 'match_status' => 'matched',
                'date' => '2024-01-01 08:00:00', 'status' => 'Pending', 'remarks' => 'Matched historical transaction',
            ]);
        }
        DB::table('legacy_document_logs')->insert([
            'id' => 542, 'id_track' => 'fixture-8', 'sender' => 90, 'receiver' => 89,
            'match_status' => 'ambiguous', 'date' => '2024-01-01 08:00:00', 'status' => 'Pending',
            'remarks' => 'Unresolved historical transaction',
        ]);

        $this->actingAs($employee)->get(route('documents.index'))->assertOk()
            ->assertViewHas('documents', fn ($documents) => $documents->total() === 292);
        $this->get('/dashboard')->assertOk()->assertViewHas('historicalCounts', [
            'historical' => 292, 'historical_open' => 270, 'historical_closed' => 22,
        ]);
        $this->get('/documents?search=fixture-8&status=review')->assertOk()->assertSee('Historical record 8');
        $this->get('/documents/'.$details[8])->assertOk()->assertSee('Matched historical transaction')
            ->assertDontSee('Unresolved historical transaction')->assertSee('read-only');
        $this->get('/documents/pending')->assertOk()->assertViewHas('documents', fn ($documents) => $documents->total() === 0);
        $this->assertDatabaseCount('document_routes', 0);
        $this->assertDatabaseHas('legacy_record_associations', ['id' => $active, 'status' => 'confirmed']);
        $this->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK'])->assertSessionHasNoErrors();
        $this->get('/documents/'.$details[8])->assertForbidden();

        $this->actingAs($unrelated)->get('/documents/'.$details[8])->assertForbidden();
        $this->get(route('documents.index', ['status' => 'review']))->assertOk()
            ->assertViewHas('documents', fn ($documents) => $documents->total() === 0);
    }

    public function test_personal_gmail_registration_requires_unexpired_proof_but_no_roster(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $admin = User::factory()->create(['role' => 'admin']);
        $profile = ['first_name' => 'New', 'last_name' => 'Employee', 'designation' => 'Employee', 'department_id' => $department->id];
        $this->withSession(['google_onboarding' => $this->proof(now()->subMinute()->timestamp)])->get('/onboarding')->assertForbidden();
        $this->withSession(['google_onboarding' => ['email' => 'fixture.employee@gmail.com'] + $this->proof()])
            ->post('/onboarding/find', $profile + ['role' => 'admin'])->assertSessionHasErrors('role');
        $this->post('/onboarding/find', array_replace($profile, ['department_id' => 999]))->assertSessionHasErrors('department_id');
        $this->post('/onboarding/find', $profile)->assertRedirect('/onboarding/matches');
        $this->get('/onboarding/matches')->assertOk()->assertSee('No previous DocRoute account found');
        $this->post('/onboarding/confirm')->assertRedirect('/dashboard');
        $this->assertDatabaseHas('users', ['email' => 'fixture.employee@gmail.com', 'role' => 'employee', 'is_active' => true]);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('google_onboarding_requests', 0);
    }

    public function test_saved_pending_request_resumes_and_relinks_with_historical_access(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $historyUser = $this->historical(51, $department);
        $doc = $this->historicalDocument(51, $historyUser, 'closed');
        DB::table('google_onboarding_requests')->insert([
            'google_subject' => 'onboarding-subject', 'email' => 'onboarding@example.test',
            'legacy_user_id' => 51, 'status' => 'pending', 'profile' => json_encode([
                'first_name' => 'Anna Marie', 'last_name' => "O'Neil", 'department_id' => $department->id, 'designation' => 'Employee',
            ], JSON_THROW_ON_ERROR),
        ]);
        $this->withSession(['google_onboarding' => $this->proof()])->get('/onboarding')->assertOk()
            ->assertSee('Resume Onboarding')->assertDontSee('Awaiting authorization');
        $this->post('/onboarding/resume')->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->get('/documents/'.$doc)->assertOk();
        $this->assertDatabaseHas('google_onboarding_requests', ['google_subject' => 'onboarding-subject', 'status' => 'completed']);
        $this->assertDatabaseHas('legacy_record_associations', ['legacy_user_id' => 51, 'status' => 'confirmed']);
        $this->assertDatabaseCount('users', 2);
        $this->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('legacy_record_associations', ['legacy_user_id' => 51, 'status' => 'unconfirmed']);
        $profile = ['first_name' => 'Anna Marie', 'last_name' => "O'Neil", 'department_id' => $department->id, 'designation' => 'Employee'];
        $this->post('/profile/previous-records/find', $profile)->assertRedirect('/profile/previous-records/matches');
        $matches = $this->get('/profile/previous-records/matches')->assertOk();
        preg_match('/name="candidate" value="([a-zA-Z0-9]+)"/', $matches->getContent(), $token);
        $this->post('/profile/previous-records/confirm', ['candidate' => $token[1]])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('legacy_record_associations', ['legacy_user_id' => 51, 'status' => 'confirmed']);
        $this->get('/documents/'.$doc)->assertOk();
        $this->post('/onboarding/resume')->assertRedirect();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_rejected_request_cannot_be_reactivated_by_a_roster_entry(): void
    {
        Department::create(['code' => 'OPS', 'name' => 'Operations']);
        DB::table('google_onboarding_requests')->insert([
            'google_subject' => 'onboarding-subject', 'email' => 'onboarding@example.test',
            'status' => 'rejected', 'profile' => '{}',
        ]);
        $this->withSession(['google_onboarding' => $this->proof()])->post('/onboarding/resume')
            ->assertSessionHasErrors('association');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('google_onboarding_requests', ['status' => 'rejected']);
    }

    public function test_live_historical_route_blocks_unlink_and_preserves_route_and_audit(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $historical = $this->historical(61, $department);
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['google_id' => 'linked-subject']);
        DB::table('legacy_record_associations')->insert([
            'user_id' => $employee->id, 'legacy_user_id' => 61, 'reserved_user_id' => $employee->id, 'reserved_legacy_user_id' => 61,
            'authorized_by' => $admin->id, 'evidence' => 'Independent evidence', 'status' => 'linked', 'linked_at' => now(),
        ]);
        $document = Document::findOrFail($this->historicalDocument(61, $historical, 'continued'));
        $route = $document->routes()->create(['from_user_id' => $admin->id, 'to_user_id' => $historical->id,
            'from_department_id' => $department->id, 'to_department_id' => $department->id, 'status' => 'pending', 'sent_at' => now()]);
        $document->update(['current_route_id' => $route->id]);
        $this->actingAs($employee)->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK', 'user_id' => $admin->id])
            ->assertSessionHasErrors('user_id');
        $this->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK'])
            ->assertSessionHasErrors('association');
        $this->assertDatabaseHas('document_routes', ['id' => $route->id, 'to_user_id' => $historical->id, 'status' => 'pending']);
        $this->assertDatabaseHas('legacy_record_associations', ['user_id' => $employee->id, 'status' => 'linked']);
        $this->assertDatabaseCount('legacy_operational_audits', 0);
        $this->assertSame($historical->id, LegacyRecordLinks::historicalUserId($employee));
    }

    public function test_repeated_google_and_conflicting_history_claims_do_not_duplicate_records(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $this->historical(62, $department);
        $profile = ['first_name' => 'Anna Marie', 'last_name' => "O'Neil", 'designation' => 'Employee', 'department_id' => $department->id];
        $links = app(LegacyRecordLinks::class);
        $first = $links->confirm($this->proof(), $profile, 62);
        $second = $links->confirm(['subject' => 'second-subject', 'email' => 'second.fixture@gmail.com'] + $this->proof(), $profile, 62);
        $this->assertSame('confirmed', $first['association_status']);
        $this->assertSame('conflict', $second['association_status']);
        $this->assertDatabaseCount('legacy_link_conflicts', 1);
        $this->assertDatabaseCount('legacy_record_associations', 1);
        $this->historical(63, $department);
        foreach ([[$second['user']->id, 62], [$first['user']->id, 63]] as [$claimantId, $legacyId]) {
            try {
                DB::table('legacy_record_associations')->insert([
                    'user_id' => $claimantId, 'legacy_user_id' => $legacyId, 'authorized_by' => $claimantId,
                    'status' => 'confirmed', 'linked_at' => now(), 'evidence' => 'Competing claim fixture',
                    'reserved_user_id' => $claimantId, 'reserved_legacy_user_id' => $legacyId,
                ]);
                $this->fail('The database must reject a competing write to either reservation.');
            } catch (UniqueConstraintViolationException) {
                $this->assertDatabaseCount('legacy_record_associations', 1);
            }
        }

        try {
            $links->confirm($this->proof(), $profile, 62);
            $this->fail('Repeated registration for the same Google account must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('association', $exception->errors());
        }
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('legacy_record_associations', 1);
        $this->assertTrue($links->unlink($first['user']));
        $this->assertDatabaseHas('legacy_link_conflicts', ['requester_id' => $second['user']->id,
            'status' => 'resolved', 'resolution_method' => 'employee_unlink']);
        $this->assertSame(1, $second['user']->notifications()->count());
    }

    public function test_multiple_matches_require_selection_and_authorization(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $this->historical(71, $department, ['designation' => 'First possible employee']);
        $this->historical(72, $department, ['designation' => 'Second possible employee']);
        $this->withSession(['google_onboarding' => $this->proof()])
            ->post('/onboarding/find', ['first_name' => 'Anna Marie', 'last_name' => "O'Neil", 'designation' => 'Employee', 'department_id' => $department->id])
            ->assertRedirect('/onboarding/matches');
        $this->get('/onboarding/matches')->assertOk()->assertSee('Possible existing accounts found')
            ->assertSee('First possible employee')->assertSee('Second possible employee')->assertDontSee('private-username');
        $this->assertDatabaseCount('legacy_record_associations', 0);
        $this->assertDatabaseCount('google_onboarding_requests', 0);
    }

    public function test_unlink_rolls_back_when_audit_write_fails(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $this->historical(81, $department);
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['google_id' => 'rollback-subject']);
        DB::table('legacy_record_associations')->insert([
            'user_id' => $employee->id, 'legacy_user_id' => 81, 'reserved_user_id' => $employee->id, 'reserved_legacy_user_id' => 81,
            'authorized_by' => $admin->id, 'evidence' => 'Independent evidence', 'status' => 'linked', 'linked_at' => now(),
        ]);
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'insert into "legacy_operational_audits"')) {
                throw new \RuntimeException('synthetic audit failure');
            }
        });
        try {
            app(LegacyRecordLinks::class)->unlink($employee);
            $this->fail('Unlink must fail when the audit cannot be written.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('synthetic audit failure', $exception->getMessage());
        }
        $this->assertDatabaseHas('legacy_record_associations', ['user_id' => $employee->id, 'status' => 'linked', 'unlinked_at' => null]);
        $this->assertDatabaseCount('legacy_operational_audits', 0);
    }

    private function proof(?int $expiry = null): array
    {
        return ['subject' => 'onboarding-subject', 'email' => 'onboarding@example.test', 'expires_at' => $expiry ?? now()->addMinutes(15)->timestamp];
    }

    public function test_group_discovery_switching_conflicts_and_administrator_profile_reset(): void
    {
        $isd = Department::create(['code' => 'ISD', 'name' => 'Institutional Services']);
        $current = Department::create(['code' => 'OPS', 'name' => 'Current Operations']);
        $admin = User::factory()->create(['role' => 'admin']);
        $holder = User::factory()->create(['google_id' => 'switch-holder']);
        $requester = User::factory()->create(['google_id' => 'switch-requester']);
        $previous = $this->historical(91, $isd, ['fname' => 'Leobert', 'mname' => '', 'lname' => 'Cabanting']);
        $previousDocument = $this->historicalDocument(91, $previous, 'closed');
        $historical = $this->historical(92, $isd, ['fname' => 'Clyde', 'mname' => 'Gabo', 'lname' => 'Drilon', 'isgroup' => 1, 'designation' => 'Hr Assistant']);
        DB::table('legacy_identity_mappings')->where('legacy_user_id', 92)->update(['state' => 'group']);
        $document = $this->historicalDocument(92, $historical, 'closed');
        DB::table('legacy_record_associations')->insert([
            'user_id' => $holder->id, 'legacy_user_id' => 91, 'reserved_user_id' => $holder->id, 'reserved_legacy_user_id' => 91,
            'authorized_by' => $admin->id, 'status' => 'linked', 'evidence' => 'Independent employee ownership', 'linked_at' => now(),
        ]);
        $profile = ['first_name' => '  clyde', 'last_name' => 'DRILON  ', 'middle_initial' => 'X',
            'designation' => 'HR Specialist', 'department_id' => $current->id];
        $fields = ['name', 'first_name', 'last_name', 'middle_initial', 'designation', 'department_id', 'email', 'google_id'];
        $before = $holder->fresh()->only($fields);
        $this->actingAs($holder)->get('/documents/'.$previousDocument)->assertOk();
        $this->post('/profile/previous-records/unlink', ['unlink_confirmation' => 'UNLINK'])->assertSessionHasNoErrors();
        $this->assertSame($before, $holder->fresh()->only($fields));
        $this->assertDatabaseHas('legacy_record_associations', ['legacy_user_id' => 91, 'reserved_legacy_user_id' => null]);
        $this->post('/profile/previous-records/find', $profile)->assertRedirect('/profile/previous-records/matches');
        $match = $this->get('/profile/previous-records/matches')->assertOk()->assertSee('Clyde Gabo Drilon')->assertSee('Available for linking');
        $this->assertSame($before, $holder->fresh()->only($fields));
        preg_match('/name="candidate" value="([a-zA-Z0-9]+)"/', $match->getContent(), $token);
        $this->post('/profile/previous-records/confirm', ['candidate' => $token[1]])->assertRedirect('/dashboard');
        $this->assertDatabaseHas('users', ['id' => $holder->id, 'google_id' => 'switch-holder', 'email' => $holder->email,
            'first_name' => 'Clyde', 'last_name' => 'Drilon', 'middle_initial' => 'G', 'designation' => 'HR Specialist', 'department_id' => $current->id]);
        $this->get('/documents/'.$document)->assertOk();
        $this->get('/documents/'.$previousDocument)->assertOk()->assertViewHas('registryOnly', true);
        $this->get(route('documents.index'))->assertOk()->assertSee('Historical record 91')->assertSee('Historical record 92');

        $links = app(LegacyRecordLinks::class);
        $identity = ['user_id' => $requester->id, 'email' => $requester->email, 'subject' => $requester->google_id];
        $this->assertSame('conflict', $links->confirm($identity, $profile, 92)['association_status']);
        $this->assertSame('conflict', $links->confirm($identity, $profile, 92)['association_status']);
        $conflict = DB::table('legacy_link_conflicts')->first();
        $this->assertSame(2, $conflict->attempts);
        $this->assertSame(1, $admin->notifications()->count());
        $this->post('/logout');
        $this->actingAs($requester)->get('/admin/users/legacy-conflicts/'.$conflict->id)->assertForbidden();
        $this->post('/logout');
        $this->actingAs($admin)->get('/admin/users/legacy-conflicts/'.$conflict->id)->assertOk()->assertSee('Unlink and Reset Account');
        $this->get('/notifications')->assertOk()->assertSee('Legacy Account Linking Conflict');
        $url = '/admin/users/legacy-conflicts/'.$conflict->id.'/reset';
        $this->post($url, ['reason' => 'Verified correction', 'current_password' => 'password', 'unlink_confirmation' => ' UNLINK'])->assertSessionHasErrors('unlink_confirmation');
        $this->post($url, ['current_password' => 'password', 'unlink_confirmation' => 'UNLINK'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'Verified correction', 'current_password' => 'password', 'unlink_confirmation' => 'UNLINK'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('legacy_link_conflicts', ['id' => $conflict->id, 'status' => 'resolved', 'resolved_by' => $admin->id]);
        $this->assertDatabaseHas('legacy_record_associations', ['id' => $conflict->association_id, 'status' => 'revoked', 'reserved_legacy_user_id' => null]);
        $this->assertFalse(Document::whereKey($document)->visibleTo($holder)->exists());
        $this->assertDatabaseHas('users', ['id' => $holder->id, 'google_id' => 'switch-holder', 'email' => $holder->email,
            'first_name' => null, 'last_name' => null, 'designation' => null, 'department_id' => null, 'profile_completed_at' => null]);
        $this->assertDatabaseHas('documents', ['id' => $document, 'created_by' => $historical->id]);
        $this->assertSame(1, $holder->notifications()->count());
        $this->assertSame(1, $requester->notifications()->count());
        $this->post($url, ['reason' => 'Stale correction', 'current_password' => 'password', 'unlink_confirmation' => 'UNLINK'])->assertSessionHasErrors('association');
        $this->post('/logout');
        $this->actingAs($holder)->get('/dashboard')->assertRedirect('/profile/complete');
        $this->getJson('/documents')->assertForbidden();
        $this->get('/profile/complete')->assertOk()->assertSee('Account Association Reset');
        $this->assertSame('confirmed', $links->confirm($identity, $profile, 92)['association_status']);
        $this->assertDatabaseCount('users', 5);
    }

    public function test_dismissal_preserves_the_association_and_does_not_renotify_on_repeat(): void
    {
        $department = Department::create(['code' => 'OPS', 'name' => 'Operations']);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->historical(93, $department);
        $profile = ['first_name' => 'Anna Marie', 'last_name' => "O'Neil", 'designation' => 'Employee', 'department_id' => $department->id];
        $links = app(LegacyRecordLinks::class);
        $holder = $links->confirm($this->proof(), $profile, 93)['user'];
        $claim = ['subject' => 'dismissal-requester', 'email' => 'dismissal@example.test'];
        $requester = $links->confirm($claim, $profile, 93)['user'];
        $id = DB::table('legacy_link_conflicts')->value('id');
        $notification = $admin->notifications()->firstOrFail();
        $this->actingAs($admin)->post('/notifications/'.$notification->id.'/read')->assertRedirect();
        $this->assertNotNull($notification->fresh()->read_at);
        $this->post('/admin/users/legacy-conflicts/'.$id.'/dismiss', ['reason' => 'Existing relationship verified'])->assertSessionHasNoErrors();
        $links->confirm($claim + ['user_id' => $requester->id], $profile, 93);
        $this->assertDatabaseHas('legacy_link_conflicts', ['id' => $id, 'status' => 'dismissed', 'resolved_by' => $admin->id, 'attempts' => 2]);
        $this->assertDatabaseHas('legacy_record_associations', ['reserved_legacy_user_id' => 93, 'user_id' => $holder->id, 'status' => 'confirmed']);
        $this->assertSame(1, $admin->notifications()->count());
    }

    private function historical(int $id, Department $department, array $overrides = []): User
    {
        $placeholder = User::factory()->unverified()->create(['email' => "legacy-link-$id@docroute.invalid", 'is_active' => false, 'department_id' => $department->id]);
        DB::table('legacy_users')->insert($overrides + [
            'id' => $id, 'name' => '', 'fname' => 'Anna Marie', 'mname' => 'Maria', 'lname' => "O'Neil", 'designation' => 'Historical designation',
            'department' => $department->code, 'username' => "private-username-$id", 'status' => 'For Approval', 'isgroup' => 0,
        ]);
        DB::table('legacy_identity_mappings')->insert(['legacy_user_id' => $id, 'user_id' => $placeholder->id, 'state' => 'unverified']);

        return $placeholder;
    }

    private function historicalDocument(int $id, User $owner, string $state): int
    {
        $title = "Historical record $id";
        $track = "fixture-$id";
        DB::table('legacy_documents')->insert([
            'id' => $id, 'id_track' => $track, 'title' => $title, 'description' => '', 'author' => DB::table('legacy_identity_mappings')->where('user_id', $owner->id)->value('legacy_user_id'),
            'datecreated' => '2024-01-01 08:00:00', 'status' => 'closed', 'tracking_conflict' => false,
        ]);

        return DB::table('documents')->insertGetId([
            'legacy_document_id' => $id, 'legacy_state' => $state, 'original_tracking_number' => $track, 'tracking_number' => $track,
            'created_by' => $owner->id, 'title' => $title, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

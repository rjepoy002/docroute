<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyOperationalTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_documents_are_searchable_by_original_number_but_admin_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create();
        DB::table('documents')->insert([
            'tracking_number' => '240101-0001-L1', 'original_tracking_number' => '240101-0001',
            'title' => 'Historical review example', 'created_by' => $employee->id,
            'legacy_state' => 'review', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->get('/documents?search=240101-0001&status=review')
            ->assertOk()->assertSee('Historical review example');
        $this->get('/documents/1')->assertOk()->assertSee('Migration review');
        $this->actingAs($employee)->get('/documents/1')->assertForbidden();
        $this->get('/documents')->assertOk()->assertDontSee('Historical review example');
        $this->get('/admin/migration-review')->assertForbidden();
        $this->assertDatabaseCount('document_numbers', 0);
    }

    public function test_review_requires_evidence_and_continues_only_with_confirmed_participants(): void
    {
        $department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $admin = User::factory()->create(['role' => 'admin', 'department_id' => $department->id]);
        $sender = User::factory()->create(['department_id' => $department->id]);
        $receiver = User::factory()->create(['department_id' => $department->id]);
        $placeholder = User::factory()->create(['is_active' => false, 'email' => 'legacy-user-2@docroute.invalid']);
        foreach ([1, 2] as $id) {
            DB::table('legacy_users')->insert([
                'id' => $id, 'name' => '', 'fname' => 'Legacy', 'mname' => 'A', 'lname' => 'Example',
                'designation' => 'Employee', 'department' => 'OPS', 'username' => 'legacy'.$id, 'isgroup' => 0, 'status' => 'Active',
            ]);
        }
        DB::table('legacy_identity_mappings')->insert([
            ['legacy_user_id' => 1, 'user_id' => $sender->id, 'state' => 'verified'],
            ['legacy_user_id' => 2, 'user_id' => $placeholder->id, 'state' => 'unverified'],
        ]);
        DB::table('legacy_documents')->insert([
            'id' => 1, 'id_track' => '240101-0012', 'title' => 'Historical memo', 'description' => '',
            'author' => 1, 'datecreated' => '2024-01-01 08:00:00', 'status' => 'open', 'tracking_conflict' => false,
        ]);
        DB::table('legacy_document_logs')->insert([
            'id' => 1, 'id_track' => '240101-0012', 'sender' => 1, 'receiver' => 2, 'date' => '2024-01-01 08:00:00',
            'status' => 'Pending', 'legacy_document_id' => 1, 'match_status' => 'matched',
        ]);
        $document = DB::table('documents')->insertGetId([
            'legacy_document_id' => 1, 'original_tracking_number' => '240101-0012', 'tracking_number' => '240101-0012',
            'title' => 'Historical memo', 'created_by' => $sender->id, 'legacy_state' => 'review',
            'created_at' => '2024-01-01 00:00:00', 'updated_at' => '2024-01-01 00:00:00',
        ]);
        $resolve = "/admin/migration-review/documents/$document/resolve";
        $evidence = ['evidence' => 'Authoritative registry and routing reference', 'confirm' => true];
        $route = [
            'state' => 'pending', 'sent_log_id' => 1,
            'from_department_id' => $department->id, 'to_department_id' => $department->id,
        ];
        $this->actingAs($receiver)->post($resolve, $route + $evidence)->assertForbidden();
        $this->actingAs($admin)->get('/admin/migration-review')->assertOk()->assertSee('Review employee mapping');
        $this->get("/admin/migration-review/documents/$document")->assertOk()->assertSee('Historical memo');
        $this->post($resolve, $route + $evidence)->assertSessionHasErrors('state');
        $this->post('/admin/migration-review/identities/2', ['email' => $receiver->email, 'mode' => 'link'])
            ->assertSessionHasErrors('confirm');
        $this->post('/admin/migration-review/identities/2', ['email' => $receiver->email, 'mode' => 'link'] + $evidence)
            ->assertSessionHasNoErrors();
        $this->actingAs($receiver)->get("/documents/$document")->assertOk()->assertSee('read-only');
        $this->get('/documents/incoming')->assertOk()->assertDontSee('Historical memo');
        $this->actingAs($admin);
        $this->post($resolve, $route + $evidence)->assertSessionHasNoErrors();
        $this->post($resolve, $route + $evidence)->assertSessionHasErrors('state');
        $this->assertDatabaseHas('legacy_identity_mappings', ['legacy_user_id' => 2, 'user_id' => $receiver->id, 'state' => 'verified']);
        $this->assertDatabaseCount('legacy_operational_audits', 2);

        $this->actingAs($receiver)->get('/documents/incoming')->assertOk()->assertSee('Historical memo');
        $this->get("/documents/$document")->assertOk()->assertSeeInOrder(['Legacy', 'Pending', 'Seen']);
        $currentRoute = DB::table('documents')->where('id', $document)->value('current_route_id');
        $this->put("/documents/$document/receive", ['route_id' => $currentRoute])->assertRedirect();
        $this->put("/documents/$document/receive", ['route_id' => $currentRoute])->assertForbidden();
        $this->put("/documents/$document/close", ['route_id' => $currentRoute])->assertRedirect();
        $this->put("/documents/$document/close", ['route_id' => $currentRoute])->assertForbidden();
        $this->assertDatabaseCount('document_numbers', 0);
        $this->assertDatabaseHas('document_routes', ['id' => $currentRoute, 'status' => 'closed']);
        $this->assertDatabaseCount('legacy_document_logs', 1);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegacyDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_requires_an_active_administrator(): void
    {
        $this->get('/admin/legacy-documents')->assertRedirect(route('login'));
        $employee = User::factory()->create();
        foreach (['', '/1', '/exceptions'] as $path) {
            $this->actingAs($employee)->get('/admin/legacy-documents'.$path)->assertForbidden();
        }
        $inactive = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->actingAs($inactive)->get('/admin/legacy-documents')->assertRedirect(route('login'));
    }

    public function test_archive_filters_and_separates_shared_history_without_writes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        DB::table('legacy_users')->insert([
            'id' => 1, 'name' => '', 'fname' => 'Archive', 'mname' => 'M', 'lname' => 'Author',
            'designation' => 'Clerk', 'department' => 'CPD', 'username' => 'archiver', 'isgroup' => 0,
        ]);
        foreach ([1 => 'First archive', 2 => 'Second archive', 3 => 'No history'] as $id => $title) {
            DB::table('legacy_documents')->insert([
                'id' => $id, 'id_track' => $id === 3 ? 'UNIQUE' : 'SHARED', 'title' => $title,
                'description' => 'Original description', 'author' => 1, 'datecreated' => '2024-01-31 09:07:00',
                'status' => $id === 3 ? 'closed' : 'open', 'tracking_conflict' => $id !== 3,
            ]);
        }
        foreach ([10 => 'Closed', 9 => 'Pending', 11 => 'Received'] as $id => $status) {
            DB::table('legacy_document_logs')->insert([
                'id' => $id, 'id_track' => $id === 11 ? 'ORPHAN' : 'SHARED', 'sender' => 1, 'receiver' => 1,
                'status' => $status, 'date' => '2024-01-31 09:08:00', 'remarks' => 'Log '.$id,
                'match_status' => $id === 11 ? 'orphan' : 'ambiguous',
            ]);
        }
        $this->actingAs($admin)->get('/admin/legacy-documents?q=Archive+Author&status=open&department=CPD&from=2024-01-31&to=2024-01-31&sort=title&direction=asc')
            ->assertOk()->assertSeeInOrder(['First archive', 'Second archive'])->assertDontSee('No history');
        $this->get('/admin/legacy-documents/1')->assertOk()
            ->assertSee('Unverified shared history')->assertSeeInOrder(['Log 9', 'Log 10'])
            ->assertSee('2024-01-31 09:08:00')->assertDontSee('Log 11');
        $this->get('/admin/legacy-documents?q=UNIQUE')->assertOk()->assertSee('No history')->assertDontSee('First archive');
        $this->get('/admin/legacy-documents/3')->assertOk()->assertSee('No routing logs')->assertDontSee('Unverified shared history');
        $this->get('/admin/legacy-documents/exceptions')->assertOk()->assertSee('ORPHAN');
        $this->post('/admin/legacy-documents/1')->assertMethodNotAllowed();
        $this->assertDatabaseCount('legacy_document_logs', 3);
        $this->assertDatabaseCount('document_events', 0);
        $this->assertDatabaseCount('document_numbers', 0);
    }

    public function test_archive_pagination_retains_the_filters_and_stable_sort_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (range(1, 16) as $id) {
            DB::table('legacy_documents')->insert([
                'id' => $id, 'id_track' => 'TRACK-'.str_pad((string) $id, 2, '0', STR_PAD_LEFT),
                'title' => 'Original', 'description' => 'Description', 'author' => 1,
                'datecreated' => '2024-01-31 09:07:00', 'status' => 'open', 'tracking_conflict' => false,
            ]);
        }

        $this->actingAs($admin)->get('/admin/legacy-documents?status=open&sort=title&direction=asc')
            ->assertOk()->assertSee('TRACK-15')->assertDontSee('TRACK-16')->assertSee('status=open&amp;', false);
        $this->get('/admin/legacy-documents?status=open&sort=title&direction=asc&page=2')
            ->assertOk()->assertSee('TRACK-16')->assertDontSee('TRACK-15');
    }

    public function test_import_rejects_an_unintended_destination(): void
    {
        $this->artisan('docroute:import-legacy', ['--dry-run' => true])->assertFailed();
    }
}

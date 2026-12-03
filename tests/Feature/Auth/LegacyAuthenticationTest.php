<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\LegacyAuthentication;
use App\Services\LegacyCredentialReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class LegacyAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_employee_keeps_the_mapped_account_during_email_transition(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->unverified()->create(['is_active' => false, 'email' => 'legacy-user-7@docroute.invalid']);
        DB::table('legacy_users')->insert([
            'id' => 7, 'name' => '', 'fname' => 'Test', 'mname' => '', 'lname' => 'Employee',
            'designation' => 'Employee', 'department' => 'TEST', 'username' => 'old-employee', 'isgroup' => 0, 'status' => 'For Approval',
        ]);
        DB::table('legacy_identity_mappings')->insert(['legacy_user_id' => 7, 'user_id' => $employee->id, 'state' => 'unverified']);
        DB::table('legacy_documents')->insert([
            'id' => 7, 'id_track' => 'fixture-track', 'title' => 'Employee history', 'description' => '',
            'author' => 7, 'datecreated' => '2024-01-01 08:00:00', 'status' => 'closed', 'tracking_conflict' => false,
        ]);
        $document = DB::table('documents')->insertGetId([
            'legacy_document_id' => 7, 'legacy_state' => 'closed', 'tracking_number' => 'fixture-track',
            'original_tracking_number' => 'fixture-track', 'created_by' => $employee->id, 'title' => 'Employee history',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->mock(LegacyCredentialReader::class, fn ($mock) => $mock->shouldReceive('bcryptFor')
            ->once()->with(7, 'old-employee')->andReturn(password_hash('old-Secret-123', PASSWORD_BCRYPT)));
        $this->actingAs($admin)->post('/admin/users/'.$employee->id.'/legacy-login', [
            'enabled' => true, 'current_password' => 'password', 'evidence' => 'Verified HR employee record number', 'confirm' => true,
        ])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->get('/login');
        $sessionId = session()->getId();
        $this->post('/login', ['identifier' => 'old-employee', 'password' => 'old-Secret-123'])->assertRedirect();
        $this->assertAuthenticatedAs($employee);
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertTrue(Hash::check('old-Secret-123', $employee->fresh()->password));
        $this->post('/profile/transition-email', ['email' => 'new@example.test', 'current_password' => 'old-Secret-123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('legacy-user-7@docroute.invalid', $employee->fresh()->email);
        $this->post('/logout');
        $this->post('/login', ['identifier' => 'old-employee', 'password' => 'old-Secret-123'])->assertRedirect();
        $this->assertAuthenticatedAs($employee);
        $this->post('/logout');
        $this->post('/login', ['identifier' => $admin->email, 'password' => 'password'])->assertRedirect();
        $this->post('/admin/users/'.$employee->id.'/transition-email', [
            'email' => 'new@example.test', 'current_password' => 'password',
            'evidence' => 'Confirmed control through approved directory procedure', 'confirm' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $employee->fresh()->email);
        $this->post('/logout');
        $this->post('/login', ['identifier' => 'old-employee', 'password' => 'old-Secret-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['identifier' => 'new@example.test', 'password' => 'old-Secret-123'])->assertRedirect();
        $this->assertAuthenticatedAs($employee);
        $this->assertDatabaseCount('users', 2);
        $this->post('/logout');
        $identity = (new GoogleUser)->setRaw(['email_verified' => true])
            ->map(['id' => 'synthetic-subject', 'email' => 'new@example.test']);
        Socialite::shouldReceive('driver')->once()->with('google')
            ->andReturn(new class($identity)
            {
                public function __construct(private GoogleUser $identity) {}

                public function user(): GoogleUser
                {
                    return $this->identity;
                }
            });
        $this->get('/auth/google/callback?code=fixture')->assertRedirect();
        $this->assertAuthenticatedAs($employee);
        $this->assertSame('synthetic-subject', $employee->fresh()->google_id);
        $this->get('/documents/'.$document)->assertOk()->assertSee('Employee history');
        $this->assertDatabaseHas('documents', ['id' => $document, 'created_by' => $employee->id]);
        $this->get('/dashboard')->assertOk()->assertDontSee('Set up your email address to transition to email-based sign-in.');
    }

    public function test_inactive_group_and_ambiguous_usernames_are_rejected_without_a_credential_lookup(): void
    {
        $this->mock(LegacyCredentialReader::class, fn ($mock) => $mock->shouldNotReceive('bcryptFor'));
        foreach ([
            [1, 'duplicate', 'For Approval', 0], [2, 'Duplicate', 'For Approval', 0],
            [3, 'inactive', 'Inactive', 0], [4, 'group', 'For Approval', 1],
        ] as [$id, $username, $status, $group]) {
            $user = User::factory()->unverified()->create(['is_active' => false, 'email' => "legacy-user-$id@docroute.invalid"]);
            $this->archiveUser($id, $username, $status, $group);
            DB::table('legacy_identity_mappings')->insert([
                'legacy_user_id' => $id, 'user_id' => $user->id,
                'state' => 'unverified', 'legacy_login_enabled' => true,
            ]);
        }
        foreach (['duplicate', 'inactive', 'group'] as $identifier) {
            $this->post('/login', ['identifier' => $identifier, 'password' => 'password'])->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_login_is_throttled_and_respects_the_original_password_bytes(): void
    {
        $user = User::factory()->unverified()->create(['is_active' => false, 'email' => 'legacy-user-8@docroute.invalid']);
        $this->archiveUser(8, 'limited', 'Active', 0);
        DB::table('legacy_identity_mappings')->insert([
            'legacy_user_id' => 8, 'user_id' => $user->id, 'state' => 'unverified', 'legacy_login_enabled' => true,
        ]);
        $this->mock(LegacyCredentialReader::class, fn ($mock) => $mock->shouldReceive('bcryptFor')
            ->times(5)->with(8, 'limited')->andReturn(password_hash(' password ', PASSWORD_BCRYPT)));
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['identifier' => 'limited', 'password' => 'password'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['identifier' => 'LIMITED', 'password' => ' password '])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_email_collision_and_unauthorized_approval_leave_mappings_unchanged(): void
    {
        $other = User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->unverified()->create(['email' => 'legacy-user-9@docroute.invalid']);
        $this->archiveUser(9, 'employee', 'For Approval', 0);
        DB::table('legacy_identity_mappings')->insert([
            'legacy_user_id' => 9, 'user_id' => $user->id, 'state' => 'unverified',
            'legacy_login_enabled' => true, 'legacy_credential_migrated_at' => now(),
        ]);
        $this->actingAs($user)->withSession(['legacy_login_generation' => 0])
            ->post('/profile/transition-email', ['email' => 'TAKEN@example.test', 'current_password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->post('/admin/users/'.$user->id.'/transition-email', [
            'email' => $other->email, 'current_password' => 'password',
            'evidence' => 'Independent evidence for verification', 'confirm' => true,
        ])->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertSee('Set up your email address to transition to email-based sign-in.');
        $this->assertDatabaseCount('pending_transition_emails', 0);
        $this->assertDatabaseHas('legacy_identity_mappings', ['user_id' => $user->id, 'state' => 'unverified', 'legacy_login_enabled' => true]);
    }

    public function test_revocation_invalidates_previous_sessions_even_after_reapproval(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->unverified()->create(['email' => 'legacy-user-10@docroute.invalid']);
        $this->archiveUser(10, 'revocable', 'Active', 0);
        DB::table('legacy_identity_mappings')->insert([
            'legacy_user_id' => 10, 'user_id' => $user->id, 'state' => 'unverified',
            'legacy_login_enabled' => true, 'legacy_credential_migrated_at' => now(),
        ]);
        $service = app(LegacyAuthentication::class);
        $service->eligibility($admin, $user, false, 'Credential review required', 'password');
        $service->eligibility($admin, $user, true, 'Employee identity reverified', 'password');
        $this->actingAs($user->fresh())->withSession(['legacy_login_generation' => 0])
            ->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['identifier' => 'revocable', 'password' => 'password', 'remember' => true])->assertRedirect();
        $this->get('/dashboard')->assertOk();
        $this->assertStringStartsWith('legacy-1-', $user->fresh()->remember_token);
    }

    public function test_email_code_is_hashed_and_required_for_self_verification(): void
    {
        config(['legacy-auth.mail_enabled' => true, 'mail.default' => 'smtp']);
        $user = User::factory()->unverified()->create(['email' => 'legacy-user-11@docroute.invalid']);
        $this->archiveUser(11, 'mail-fixture', 'Active', 0);
        DB::table('legacy_identity_mappings')->insert([
            'legacy_user_id' => 11, 'user_id' => $user->id, 'state' => 'unverified',
            'legacy_login_enabled' => true, 'legacy_credential_migrated_at' => now(),
        ]);
        $code = null;
        Mail::shouldReceive('raw')->once()->withArgs(function (string $body, callable $address) use (&$code) {
            preg_match('/\b[0-9a-f]{48}\b/', $body, $match);
            $code = $match[0] ?? null;

            return $code !== null;
        });
        $this->actingAs($user)->withSession(['legacy_login_generation' => 0])
            ->post('/profile/transition-email', ['email' => 'verified@example.test', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame(hash('sha256', $code), DB::table('pending_transition_emails')->value('token_hash'));
        $this->post('/profile/transition-email/verify', ['verification_code' => str_repeat('0', 48)])
            ->assertSessionHasErrors('verification_code')
            ->assertSessionMissing('_old_input.verification_code');
        $this->post('/profile/transition-email/verify', ['verification_code' => $code])->assertSessionHasNoErrors();
        $this->assertSame('verified@example.test', $user->fresh()->email);
        $this->assertDatabaseCount('pending_transition_emails', 0);
    }

    private function archiveUser(int $id, string $username, string $status, int $group): void
    {
        DB::table('legacy_users')->insert([
            'id' => $id, 'name' => '', 'fname' => 'Test', 'mname' => '', 'lname' => 'Employee',
            'designation' => 'Employee', 'department' => 'TEST', 'username' => $username, 'isgroup' => $group, 'status' => $status,
        ]);
    }
}

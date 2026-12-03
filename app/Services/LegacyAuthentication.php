<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LegacyAuthentication
{
    public function __construct(private LegacyCredentialReader $reader) {}

    public static function eligibleStatus(?string $status): bool
    {
        return in_array(strtolower(trim($status ?? '')), ['active', 'for approval'], true);
    }

    public static function archiveMatch(string $username): ?object
    {
        $matches = DB::table('legacy_users')->whereRaw('LOWER(TRIM(username)) = ?', [mb_strtolower(trim($username))])->limit(2)->get();
        $row = $matches->count() === 1 ? $matches->first() : null;

        return $row && ! $row->isgroup && self::eligibleStatus($row->status) ? $row : null;
    }

    public function attempt(string $username, #[\SensitiveParameter] string $password, bool $remember = false): ?array
    {
        $archive = self::archiveMatch($username);
        if (! $archive || str_contains($password, "\0")) {
            return null;
        }

        return DB::transaction(function () use ($archive, $password, $remember) {
            $mapping = DB::table('legacy_identity_mappings')->where('legacy_user_id', $archive->id)->lockForUpdate()->first();
            if (! $mapping || ! $mapping->legacy_login_enabled || $mapping->email_migrated_at !== null || $mapping->state !== 'unverified') {
                return null;
            }

            $user = User::whereKey($mapping->user_id)->lockForUpdate()->first();
            if (! $user || ! $user->hasPlaceholderEmail() || $user->isAdmin() || $user->google_id !== null
                || $user->email_verified_at !== null || ! $user->department?->is_active) {
                return null;
            }
            if ($mapping->legacy_credential_migrated_at !== null) {
                if (! $user->is_active || ! Hash::check($password, $user->password)) {
                    return null;
                }
            } else {
                // The modernized legacy handler verifies the password verbatim against PHP bcrypt.
                $stored = $this->reader->bcryptFor((int) $archive->id, $archive->username);
                if (! $stored || ! password_verify($password, $stored)) {
                    return null;
                }
                $newPassword = config('hashing.driver') === 'bcrypt' ? substr($password, 0, 72) : $password;
                $user->forceFill(['password' => Hash::make($newPassword), 'is_active' => true])->save();
                DB::table('legacy_identity_mappings')->where('legacy_user_id', $archive->id)
                    ->update(['legacy_credential_migrated_at' => now()]);
                self::audit($user->id, 'legacy.credential_migrated', ['legacy_user_id' => $archive->id]);
            }

            $generation = (int) $mapping->legacy_login_generation;
            $prefix = self::rememberPrefix($generation);
            if ($remember && ! str_starts_with((string) $user->getRememberToken(), $prefix)) {
                $user->setRememberToken($prefix.Str::random(48));
                $user->save();
            }

            return [$user, $generation];
        }, 3);
    }

    public static function rememberPrefix(int $generation): string
    {
        return 'legacy-'.$generation.'-';
    }

    public function eligibility(User $actor, User $target, bool $enabled, string $evidence, #[\SensitiveParameter] string $password): void
    {
        DB::transaction(function () use ($actor, $target, $enabled, $evidence, $password) {
            self::confirmAdministrator($actor, $password);
            $mapping = DB::table('legacy_identity_mappings')->where('user_id', $target->id)->lockForUpdate()->first();
            $user = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $legacy = $mapping ? DB::table('legacy_users')->find($mapping->legacy_user_id) : null;
            if (! $mapping || $mapping->state !== 'unverified' || ! $legacy || ! $user->hasPlaceholderEmail()
                || $user->isAdmin() || $user->google_id !== null || $user->email_verified_at !== null
                || ($enabled && (self::archiveMatch($legacy->username)?->id !== $legacy->id || ! $user->department?->is_active
                    || DB::table('legacy_record_associations')->where('reserved_legacy_user_id', $legacy->id)->exists()))) {
                throw ValidationException::withMessages(['enabled' => 'This historical account is not eligible for legacy sign-in.']);
            }

            DB::table('legacy_identity_mappings')->where('user_id', $user->id)->update([
                'legacy_login_enabled' => $enabled,
                'legacy_login_generation' => (int) $mapping->legacy_login_generation + (int) ! $enabled,
            ]);
            $user->forceFill(['is_active' => $enabled && $mapping->legacy_credential_migrated_at !== null])->save();
            if (! $enabled) {
                DB::table('pending_transition_emails')->where('user_id', $user->id)->delete();
                $user->forceFill(['remember_token' => null])->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
            }
            self::audit($user->id, $enabled ? 'legacy.login_approved' : 'legacy.login_revoked', [
                'actor_id' => $actor->id, 'legacy_user_id' => $legacy->id, 'evidence' => $evidence,
            ]);
        }, 3);
    }

    public static function confirmAdministrator(User $actor, #[\SensitiveParameter] string $password): void
    {
        $current = User::whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($current?->isAdmin() && $current->is_active, 403);
        if (! Hash::check($password, $current->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password confirmation failed.']);
        }
    }

    public static function audit(int $userId, string $action, array $details = []): void
    {
        DB::table('profile_audits')->insert([
            'user_id' => $userId, 'action' => $action, 'changes' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}

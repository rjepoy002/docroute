<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class TransitionEmail
{
    public function register(User $actor, string $email, #[\SensitiveParameter] string $password): bool
    {
        $email = $this->normalize($email);
        $code = $this->mailAvailable() ? bin2hex(random_bytes(24)) : null;

        DB::transaction(function () use ($actor, $email, $password, $code) {
            $user = $this->lockEligible($actor->id);
            if (! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Password confirmation failed.']);
            }
            $this->assertAvailable($email, $user->id);
            DB::table('pending_transition_emails')->updateOrInsert(['user_id' => $user->id], [
                'email' => $email, 'token_hash' => $code ? hash('sha256', $code) : null,
                'expires_at' => $code ? now()->addMinutes(30) : now()->addDays(7),
            ]);
            LegacyAuthentication::audit($user->id, 'legacy.email_registered', ['delivery' => $code ? 'mail' : 'administrator']);
        }, 3);

        if ($code === null) {
            return false;
        }
        try {
            Mail::raw("Your DocRoute verification code is:\n\n".$code."\n\nEnter this code in Profile Settings within 30 minutes.", fn ($message) => $message
                ->to($email)->subject('Verify your DocRoute email'));
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    public function verify(User $actor, #[\SensitiveParameter] string $code): void
    {
        $this->complete($actor->id, function (object $pending) use ($code) {
            if ($pending->token_hash === null || ! hash_equals($pending->token_hash, hash('sha256', $code))) {
                throw ValidationException::withMessages(['verification_code' => 'The verification code is invalid or expired.']);
            }

            return ['method' => 'mail'];
        });
    }

    public function assist(User $actor, User $target, string $email, string $evidence, #[\SensitiveParameter] string $password): void
    {
        $email = $this->normalize($email);
        $this->complete($target->id, function (object $pending) use ($actor, $email, $evidence, $password) {
            LegacyAuthentication::confirmAdministrator($actor, $password);
            if ($pending->email !== $email) {
                throw ValidationException::withMessages(['email' => 'The verified email must match the pending request.']);
            }

            return ['method' => 'administrator', 'actor_id' => $actor->id, 'evidence' => $evidence];
        });
    }

    private function complete(int $id, callable $verify): void
    {
        try {
            DB::transaction(function () use ($id, $verify) {
                $user = $this->lockEligible($id);
                $pending = DB::table('pending_transition_emails')->where('user_id', $id)->where('expires_at', '>', now())->lockForUpdate()->first();
                if (! $pending) {
                    throw ValidationException::withMessages(['verification_code' => 'There is no current email verification request.']);
                }
                $evidence = $verify($pending);
                $this->assertAvailable($pending->email, $id);
                $user->forceFill(['email' => $pending->email, 'email_verified_at' => now()])->save();
                DB::table('legacy_identity_mappings')->where('user_id', $id)->update([
                    'state' => 'verified', 'legacy_login_enabled' => false, 'email_migrated_at' => now(),
                ]);
                DB::table('pending_transition_emails')->where('user_id', $id)->delete();
                LegacyAuthentication::audit($id, 'legacy.email_verified', $evidence);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email address cannot be used.']);
        }
    }

    private function lockEligible(int $id): User
    {
        $mapping = DB::table('legacy_identity_mappings')->where('user_id', $id)->lockForUpdate()->first();
        $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
        abort_unless($mapping && $mapping->state === 'unverified' && $mapping->legacy_login_enabled && $mapping->legacy_credential_migrated_at
            && $user->is_active && $user->hasPlaceholderEmail() && $user->google_id === null, 403);

        return $user;
    }

    private function assertAvailable(string $email, int $userId): void
    {
        if (User::whereRaw('LOWER(email) = ?', [$email])->whereKeyNot($userId)->exists()) {
            throw ValidationException::withMessages(['email' => 'This email address cannot be used.']);
        }
    }

    private function normalize(string $email): string
    {
        $email = mb_strtolower(trim($email));
        if (str_ends_with($email, '.invalid')) {
            throw ValidationException::withMessages(['email' => 'Enter an email address that you can verify.']);
        }

        return $email;
    }

    private function mailAvailable(): bool
    {
        $mailer = config('mail.default');

        return config('legacy-auth.mail_enabled')
            && in_array(config("mail.mailers.$mailer.transport"), ['smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true);
    }
}

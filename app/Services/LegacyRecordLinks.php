<?php

namespace App\Services;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LegacyRecordLinks
{
    public const PROFILE_CLAIM_EVIDENCE = 'self-confirmed in Profile Settings';

    public static function historicalUserId(User $user): ?int
    {
        $id = self::historicalUser($user)->value('m.user_id');

        return $id === null ? null : (int) $id;
    }

    public static function historicalUser(User $user): Builder
    {
        return self::activeAssociations($user->id)
            ->join('legacy_identity_mappings as m', 'm.legacy_user_id', '=', 'a.legacy_user_id')->select('m.user_id');
    }

    public static function activeAssociations(int $userId): Builder
    {
        return DB::table('legacy_record_associations as a')
            ->where('a.reserved_user_id', $userId)->where('a.user_id', $userId)
            ->whereColumn('a.reserved_legacy_user_id', 'a.legacy_user_id')->whereNull('a.unlinked_at')
            ->whereIn('a.status', ['confirmed', 'linked']);
    }

    public static function routingAssociation(User $user): Builder
    {
        return self::activeAssociations($user->id)->where('a.evidence', '!=', self::PROFILE_CLAIM_EVIDENCE);
    }

    public static function authorizedArchiveIdentities(User $user): Builder
    {
        return DB::table('legacy_identity_mappings as mapping')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $direct) => $direct->where('mapping.user_id', $user->id)
                    ->where(fn (Builder $verified) => $verified->where('mapping.state', 'verified')
                        ->orWhere(fn (Builder $credential) => $credential->where('mapping.state', 'unverified')
                            ->where('mapping.legacy_login_enabled', true)->whereNotNull('mapping.legacy_credential_migrated_at'))))
                ->orWhereIn('mapping.legacy_user_id', self::activeAssociations($user->id)->select('a.legacy_user_id')))
            ->select('mapping.legacy_user_id');
    }

    public function candidates(array $profile, ?int $userId)
    {
        $middle = self::middle($profile['middle_initial'] ?? '');
        $department = Department::find($profile['department_id'])?->code;
        $designation = self::normalize($profile['designation']);

        return DB::table('legacy_users as l')
            ->get(['l.id', 'l.fname', 'l.mname', 'l.lname', 'l.designation', 'l.department'])
            ->filter(fn ($row) => self::normalize($row->fname) === self::normalize($profile['first_name'])
                && self::normalize($row->lname) === self::normalize($profile['last_name']))
            ->sortByDesc(fn ($row) => 2 * (int) ($middle !== '' && self::middle($row->mname) === $middle)
                + (int) ($row->department === $department) + (int) (self::normalize($row->designation) === $designation))
            ->take(6)->values()->map(function ($row) use ($userId) {
                $reservation = DB::table('legacy_record_associations')->where('reserved_legacy_user_id', $row->id)
                    ->whereIn('status', ['linked', 'confirmed'])->first();
                $row->availability = $reservation ? ((int) $reservation->user_id === $userId ? 'current' : 'occupied')
                    : ($this->eligible($userId)->where('l.id', $row->id)->exists() ? 'available' : 'restricted');

                return $row;
            });
    }

    public function claimableAccounts(User $user)
    {
        $lastName = self::normalize($user->last_name ?? '');
        if ($lastName === '') {
            return collect();
        }

        $firstName = self::normalize($user->first_name ?? '');
        $givenName = Str::before($firstName, ' ');
        $surname = self::surnameWords($lastName);

        return DB::table('legacy_users as l')
            ->join('legacy_identity_mappings as m', 'm.legacy_user_id', '=', 'l.id')
            ->whereNotExists(fn (Builder $claimed) => $claimed->selectRaw('1')->from('legacy_record_associations as a')
                ->whereColumn('a.reserved_legacy_user_id', 'l.id'))
            ->orderBy('l.lname')->orderBy('l.fname')->orderBy('l.id')
            ->select('l.id', 'l.fname', 'l.mname', 'l.lname', 'l.designation', 'l.department')
            ->cursor()
            ->map(function ($account) use ($lastName, $surname, $firstName, $givenName) {
                $candidateSurname = self::normalize($account->lname);
                $candidateWords = self::surnameWords($candidateSurname);
                $shorter = mb_strlen($surname) <= mb_strlen($candidateWords) ? $surname : $candidateWords;
                $surnameRank = match (true) {
                    $lastName === $candidateSurname => 2,
                    mb_strlen(str_replace(' ', '', $shorter)) >= 3
                        && (str_contains(" $surname ", " $candidateWords ") || str_contains(" $candidateWords ", " $surname ")) => 1,
                    default => 0,
                };

                $candidateFirstName = self::normalize($account->fname);
                $firstNameRank = match (true) {
                    $firstName !== '' && $firstName === $candidateFirstName => 2,
                    $givenName !== '' && $givenName === Str::before($candidateFirstName, ' ') => 1,
                    default => 0,
                };

                return ['account' => $account, 'surname' => $surnameRank, 'first_name' => $firstNameRank];
            })
            ->filter(fn (array $match) => $match['surname'] > 0)
            ->collect()
            ->sortBy([['surname', 'desc'], ['first_name', 'desc']])
            ->take(6)
            ->pluck('account');
    }

    private static function surnameWords(string $name): string
    {
        return trim(preg_replace('/[\s-]+/u', ' ', $name) ?? $name);
    }

    public function claimFromProfile(User $actor, int $legacyId, int $resetVersion, ?string $suggestedSurname): string
    {
        return DB::transaction(function () use ($actor, $legacyId, $resetVersion, $suggestedSurname) {
            $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->is_active && $user->hasCompleteProfile(), 403);
            if ((int) $user->association_reset_version !== $resetVersion) {
                $this->invalid('Choose your previous account again before confirming.');
            }

            if ($suggestedSurname !== self::normalize($user->last_name ?? '')) {
                return 'suggestions_changed';
            }

            // The mapping exists before any claim and serializes competing claims for this identity.
            $mapping = DB::table('legacy_identity_mappings')->where('legacy_user_id', $legacyId)->lockForUpdate()->first();
            if (! $mapping) {
                return 'unavailable';
            }

            $reservation = DB::table('legacy_record_associations')->where('reserved_legacy_user_id', $legacyId)->lockForUpdate()->first();
            $profile = $user->only('first_name', 'last_name', 'middle_initial', 'department_id', 'designation');
            if ($reservation && (int) $reservation->user_id !== $user->id) {
                app(LegacyLinkConflicts::class)->record($user, $reservation, $mapping->user_id, $profile);

                return 'conflict';
            }
            $current = DB::table('legacy_record_associations')->where('reserved_user_id', $user->id)->lockForUpdate()->first();
            if ($current) {
                return (int) $current->legacy_user_id === $legacyId ? $current->status : 'unlink_required';
            }

            $id = DB::table('legacy_record_associations')->insertGetId([
                'user_id' => $user->id, 'legacy_user_id' => $legacyId, 'reserved_user_id' => $user->id,
                'reserved_legacy_user_id' => $legacyId, 'authorized_by' => $user->id,
                'status' => 'confirmed', 'evidence' => self::PROFILE_CLAIM_EVIDENCE, 'linked_at' => now(),
            ]);
            $this->audit($user->id, $user->id, $legacyId, 'legacy.match_confirmed', null, 'confirmed', $id,
                self::PROFILE_CLAIM_EVIDENCE, $profile);

            return 'confirmed';
        }, 3);
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(['’', '‐', '‑'], ["'", '-', '-'], $value)) ?? $value));
    }

    private static function middle(string $value): string
    {
        return mb_substr(self::normalize($value), 0, 1);
    }

    public function connected(User $user): ?object
    {
        return self::activeAssociations($user->id)->join('legacy_users as l', 'l.id', '=', 'a.legacy_user_id')
            ->first(['l.fname', 'l.mname', 'l.lname', 'l.designation', 'l.department']);
    }

    public function confirm(array $identity, array $profile, ?int $legacyId, bool $resume = false): array
    {
        try {
            return DB::transaction(function () use ($identity, $profile, $legacyId, $resume) {
                $email = $identity['email'];
                $subject = $identity['subject'];
                $request = DB::table('google_onboarding_requests')->where('google_subject', $subject)->lockForUpdate()->first();
                if ($request && ($request->email !== $email || $request->status === 'rejected')) {
                    $this->invalid('This onboarding request cannot be resumed with this Google account.');
                }
                $user = isset($identity['user_id']) ? User::whereKey($identity['user_id'])->lockForUpdate()->firstOrFail() : null;
                if ($resume) {
                    if (! $request || $request->status !== 'pending' || ($request->user_id !== null && (int) $request->user_id !== $user?->id)) {
                        $this->invalid('There is no pending onboarding to resume.');
                    }
                    $profile = json_decode($request->profile, true, 512, JSON_THROW_ON_ERROR);
                    $legacyId = $request->legacy_user_id === null ? null : (int) $request->legacy_user_id;
                }
                $submitted = array_intersect_key($profile, array_flip(['first_name', 'last_name', 'middle_initial', 'designation', 'department_id']));
                if ($user) {
                    $this->assertGoogleEmployee($user, $identity);
                    if (array_key_exists('reset_version', $identity) && (int) $user->association_reset_version !== $identity['reset_version']) {
                        $this->invalid('Search again before confirming a previous account.');
                    }
                } elseif ($request?->user_id !== null || User::where('google_id', $subject)->orWhere('email', $email)->exists()) {
                    $this->invalid('Sign in to your existing DocRoute account before continuing.');
                }

                if (! $user) {
                    $department = Department::whereKey($profile['department_id'] ?? null)
                        ->where('is_active', true)->lockForUpdate()->first();
                    if (! $department) {
                        $this->invalid('Select an active department before continuing.');
                    }
                    $profile = validator($profile, ProfileUpdateRequest::nameRules() + [
                        'designation' => ['required', 'string', 'max:120'],
                    ])->validate();
                    $user = new User;
                    $user->forceFill($profile + [
                        'name' => trim($profile['first_name'].' '.$profile['last_name']),
                        'department_id' => $department->id, 'email' => $email, 'google_id' => $subject,
                        'email_verified_at' => now(), 'is_active' => true, 'role' => 'employee',
                        'password' => Hash::make(Str::random(64)), 'profile_completed_at' => now(),
                    ])->save();
                    $this->audit(null, $user->id, null, 'onboarding.activated', $request?->status, 'active', (int) ($request?->id ?? 0), 'verified Google account');
                }

                $associationStatus = null;
                if ($legacyId !== null) {
                    $mapping = DB::table('legacy_identity_mappings')->where('legacy_user_id', $legacyId)->lockForUpdate()->first();
                    $reservation = DB::table('legacy_record_associations')->where('reserved_legacy_user_id', $legacyId)->whereIn('status', ['linked', 'confirmed'])->lockForUpdate()->first();
                    $current = DB::table('legacy_record_associations')->where('reserved_user_id', $user->id)->whereIn('status', ['linked', 'confirmed'])->lockForUpdate()->first();
                    if ($reservation && (int) $reservation->user_id !== $user->id && $mapping) {
                        app(LegacyLinkConflicts::class)->record($user, $reservation, $mapping->user_id, $submitted);
                        $associationStatus = 'conflict';
                    } elseif ($current && (int) $current->legacy_user_id !== $legacyId) {
                        $associationStatus = 'unlink_required';
                    } elseif ((! $reservation || (int) $reservation->reserved_user_id === $user->id)
                        && $this->eligible($user->id)->where('l.id', $legacyId)->exists()) {
                        if ($current && (int) $current->legacy_user_id === $legacyId) {
                            $associationStatus = match ($current->status) {
                                'unlinked' => 'linked',
                                'unconfirmed' => 'confirmed',
                                default => $current->status,
                            };
                            if ($associationStatus !== $current->status) {
                                DB::table('legacy_record_associations')->where('id', $current->id)->update([
                                    'status' => $associationStatus, 'linked_at' => now(), 'unlinked_at' => null,
                                ]);
                                $this->audit($user->id, $user->id, $legacyId, 'legacy.records_relinked', $current->status, $associationStatus, $current->id);
                            }
                        } elseif (! $current && ! DB::table('legacy_record_associations')->where('user_id', $user->id)
                            ->where('legacy_user_id', $legacyId)->where('status', 'revoked')->exists()) {
                            $legacy = DB::table('legacy_users')->find($legacyId);
                            $department = Department::whereKey($submitted['department_id'] ?? null)->where('is_active', true)->lockForUpdate()->first();
                            if (! $department) {
                                $this->invalid('Select an active department before continuing.');
                            }
                            $prior = DB::table('legacy_record_associations')->where('legacy_user_id', $legacyId)->orderByDesc('id')->first();
                            $associationStatus = $prior?->status === 'unlinked' && (int) $prior->user_id === $user->id ? 'linked' : 'confirmed';
                            $id = DB::table('legacy_record_associations')->insertGetId([
                                'user_id' => $user->id, 'legacy_user_id' => $legacyId, 'reserved_user_id' => $user->id,
                                'reserved_legacy_user_id' => $legacyId, 'authorized_by' => $associationStatus === 'linked' ? $prior->authorized_by : $user->id,
                                'status' => $associationStatus, 'evidence' => $associationStatus === 'linked' ? $prior->evidence : 'self-confirmed via verified Google account', 'linked_at' => now(),
                            ]);
                            $before = $user->only(['name', 'first_name', 'last_name', 'middle_initial', 'designation', 'department_id']);
                            $middle = mb_strtoupper(self::middle($legacy->mname ?? '')) ?: null;
                            $user->forceFill(['name' => implode(' ', array_filter([trim($legacy->fname), $middle, trim($legacy->lname)])),
                                'first_name' => trim($legacy->fname), 'last_name' => trim($legacy->lname), 'middle_initial' => $middle,
                                'designation' => $submitted['designation'], 'department_id' => $department->id])->save();
                            $this->audit($user->id, $user->id, $legacyId, $prior && (int) $prior->user_id === $user->id
                                ? 'legacy.records_relinked' : 'legacy.match_confirmed', $prior?->status, $associationStatus, $id, profile: $before);
                        }
                    }
                }

                if ($request?->status === 'pending') {
                    DB::table('google_onboarding_requests')->where('id', $request->id)->update([
                        'user_id' => $user->id, 'status' => 'completed', 'updated_at' => now(),
                    ]);
                    $this->audit($user->id, $user->id, $legacyId, 'onboarding.resumed', 'pending', 'completed', $request->id);
                }

                return ['user' => $user, 'association_status' => $associationStatus, 'attempted_link' => $legacyId !== null];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->invalid('An account or historical association changed. Sign in again to continue.');
        }
    }

    public function unlink(User $actor, ?int $correctionId = null, array $data = []): bool
    {
        return DB::transaction(function () use ($actor, $correctionId, $data) {
            if ($correctionId !== null) {
                LegacyAuthentication::confirmAdministrator($actor, $data['current_password']);
                $association = DB::table('legacy_record_associations')->where('id', $correctionId)->lockForUpdate()->first();
                abort_if($association === null, 404);
                if (! in_array($association->status, ['linked', 'confirmed'], true)) {
                    $this->invalid('The disputed association has already changed.');
                }
                if (isset($data['conflict_id'])) {
                    $conflict = DB::table('legacy_link_conflicts')->where('id', $data['conflict_id'])->lockForUpdate()->first();
                    if (! $conflict || $conflict->status !== 'unresolved' || (int) $conflict->association_id !== $correctionId
                        || (int) $conflict->holder_id !== (int) $association->user_id) {
                        $this->invalid('The disputed association has already changed.');
                    }
                }
            } else {
                $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                $association = DB::table('legacy_record_associations')->where('reserved_user_id', $user->id)->lockForUpdate()->first();
                abort_unless($user->is_active && ($association?->evidence === self::PROFILE_CLAIM_EVIDENCE
                    || ($user->google_id && $user->email_verified_at)), 403);
            }
            if (! $association || $association->status === 'revoked' || ($correctionId === null && ! in_array($association->status, ['linked', 'confirmed'], true))) {
                return false;
            }
            $mapping = DB::table('legacy_identity_mappings')->where('legacy_user_id', $association->legacy_user_id)->lockForUpdate()->first();
            $historical = User::whereKey($mapping->user_id)->lockForUpdate()->firstOrFail();
            $activeRoutes = DB::table('documents as d')->join('document_routes as r', 'r.id', '=', 'd.current_route_id')
                ->whereNotNull('d.legacy_document_id')->whereIn('r.status', ['pending', 'received'])
                ->where(fn ($q) => $q->where('r.to_user_id', $historical->id)->orWhere('r.from_user_id', $historical->id))->exists();
            if ($activeRoutes && in_array($association->status, ['linked', 'unlinked'], true)) {
                $this->invalid('Previous records include active assignments. Contact Migration Review to resolve those assignments before unlinking.');
            }
            $status = match (true) {
                $correctionId !== null => 'revoked',
                $association->status === 'confirmed' => 'unconfirmed',
                default => 'unlinked',
            };
            DB::table('legacy_record_associations')->where('id', $association->id)->update(['status' => $status, 'unlinked_at' => now()]
                + ['reserved_user_id' => null, 'reserved_legacy_user_id' => null]);
            $this->audit($actor->id, $association->user_id, $association->legacy_user_id,
                $correctionId === null ? 'legacy.records_unlinked' : 'legacy.association_corrected',
                $association->status, $status, $association->id, $data['evidence'] ?? null);

            $conflicts = app(LegacyLinkConflicts::class);
            $reason = $data['evidence'] ?? null;
            $conflicts->audit($actor->id, $association, 'legacy.reservation_released', ['status' => $status, 'reason' => $reason]);
            if ($correctionId !== null) {
                $holder = User::whereKey($association->user_id)->lockForUpdate()->firstOrFail();
                abort_if(($holder->isAdmin() || ! $holder->google_id) && $association->evidence !== self::PROFILE_CLAIM_EVIDENCE, 403);
            }
            if ($correctionId !== null && ! $holder->isAdmin()) {
                $before = $holder->only(['name', 'first_name', 'last_name', 'middle_initial', 'designation', 'department_id', 'profile_completed_at']);
                $holder->forceFill(['name' => 'Employee', 'first_name' => null, 'last_name' => null, 'middle_initial' => null,
                    'designation' => null, 'department_id' => null, 'profile_completed_at' => null,
                    'association_reset_version' => (int) $holder->association_reset_version + 1])->save();
                DB::table('google_onboarding_requests')->where('status', 'pending')
                    ->where(fn ($q) => $q->where('user_id', $holder->id)
                        ->when($holder->google_id, fn ($q) => $q->orWhere('google_subject', $holder->google_id)))
                    ->update(['status' => 'reset', 'updated_at' => now()]);
                $conflicts->audit($actor->id, $association, 'legacy.profile_reset', ['profile' => $before, 'reason' => $reason]);
                $conflicts->notify($holder->id, 'Account Association Reset',
                    'Your previous DocRoute account association has been removed by the system administrator. Please complete your employee profile again.',
                    'Complete My Profile', 'profile.complete');
            }
            $conflicts->resolve($association, $actor->id, $correctionId !== null, $reason);

            return true;
        }, 3);
    }

    private function eligible(?int $userId)
    {
        return DB::table('legacy_users as l')->join('legacy_identity_mappings as m', 'm.legacy_user_id', '=', 'l.id')
            ->join('users as historical', 'historical.id', '=', 'm.user_id')
            ->leftJoin('legacy_record_associations as a', 'a.reserved_legacy_user_id', '=', 'l.id')
            ->whereIn('l.status', ['Active', 'For Approval'])
            ->whereRaw("LOWER(COALESCE(TRIM(l.type), '')) <> 'admin'")
            ->whereIn('m.state', ['unverified', 'group'])->where('m.legacy_login_enabled', false)
            ->whereNull('m.legacy_credential_migrated_at')
            ->where('historical.is_active', false)->where('historical.role', 'employee')->whereNull('historical.google_id')
            ->where('historical.email', 'like', '%@docroute.invalid')
            ->where(fn ($q) => $q->whereNull('a.reserved_user_id')->when($userId !== null, fn ($q) => $q->orWhere('a.reserved_user_id', $userId)));
    }

    private function assertGoogleEmployee(User $user, array $identity): void
    {
        abort_unless($user->is_active && ! $user->isAdmin() && $user->hasCompleteProfile() && $user->email_verified_at
            && $user->google_id === $identity['subject'] && mb_strtolower(trim($user->email)) === $identity['email'], 403);
    }

    private function audit(?int $actor, ?int $user, ?int $legacy, string $action, ?string $before, string $after, int $reference, ?string $evidence = null, array $profile = []): void
    {
        LegacyMigrationReview::audit(DB::connection(), $actor, $action, $user, [
            'user_id' => $user, 'legacy_user_id' => $legacy, 'previous_status' => $before, 'status' => $after,
            'reference' => $reference, 'evidence' => $evidence, 'previous_profile' => $profile,
        ]);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['association' => $message]);
    }
}

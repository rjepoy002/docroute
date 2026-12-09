<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LegacyLinkConflicts
{
    public function record(User $requester, object $association, int $historicalUser, array $profile): int
    {
        $key = ['association_id' => $association->id, 'requester_id' => $requester->id];
        $existing = DB::table('legacy_link_conflicts')->where($key)->lockForUpdate()->first();
        if ($existing) {
            DB::table('legacy_link_conflicts')->where('id', $existing->id)->increment('attempts', 1, ['last_detected_at' => now()]);
            $this->audit($requester->id, $association, 'legacy.conflict_repeated', ['conflict_id' => $existing->id]);

            return $existing->id;
        }
        $id = DB::table('legacy_link_conflicts')->insertGetId($key + [
            'legacy_user_id' => $association->legacy_user_id, 'historical_user_id' => $historicalUser,
            'holder_id' => $association->user_id, 'submitted_profile' => json_encode($profile, JSON_THROW_ON_ERROR),
            'status' => 'unresolved', 'first_detected_at' => now(), 'last_detected_at' => now(),
        ]);
        $legacy = DB::table('legacy_users')->find($association->legacy_user_id);
        $name = implode(' ', array_filter([$legacy->fname, $legacy->mname, $legacy->lname]));
        $holder = User::findOrFail($association->user_id);
        foreach (User::where('role', 'admin')->where('is_active', true)->pluck('id') as $admin) {
            $this->notify($admin, 'Legacy Account Linking Conflict',
                "An employee attempted to link a previous DocRoute account that is already associated with another user. $name; requester: $requester->name; holder: $holder->name.",
                'View Conflict Details', 'admin.legacy-conflicts.show', $id);
        }
        $this->audit($requester->id, $association, 'legacy.conflict_detected', ['conflict_id' => $id]);

        return $id;
    }

    public function resolve(object $association, int $actor, bool $reset, ?string $reason = null): void
    {
        $conflicts = DB::table('legacy_link_conflicts')->where('association_id', $association->id)
            ->where('status', 'unresolved')->lockForUpdate()->get();
        foreach ($conflicts as $conflict) {
            DB::table('legacy_link_conflicts')->where('id', $conflict->id)->update([
                'status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $reset ? $actor : null,
                'resolution_method' => $reset ? 'administrator_reset' : 'employee_unlink', 'reason' => $reason,
            ]);
            $this->notify($conflict->requester_id, 'Previous Account Available',
                'The previous DocRoute account you attempted to link has been released. You may search for the account and attempt linking again.',
                'Link Previous Records', 'profile.legacy-picker');
            $this->audit($actor, $association, 'legacy.conflict_resolved', ['conflict_id' => $conflict->id, 'reason' => $reason]);
        }
    }

    public function notify(int $id, string $title, string $message, string $label, string $route, ?int $parameter = null): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => $route === 'admin.legacy-conflicts.show' ? 'legacy.admin_conflict' : self::class, 'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $id, 'data' => json_encode(compact('title', 'message', 'label', 'route', 'parameter'), JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function audit(int $actor, object $association, string $action, array $details = []): void
    {
        LegacyMigrationReview::audit(DB::connection(), $actor, $action, $association->user_id, $details + [
            'legacy_user_id' => $association->legacy_user_id, 'association_id' => $association->id, 'previous_status' => $association->status,
        ]);
    }
}

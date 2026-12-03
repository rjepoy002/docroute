<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LegacyMigrationReview
{
    public static function audit(Connection $db, ?int $actor, string $action, ?int $subject, array $details): void
    {
        $db->table('legacy_operational_audits')->insert([
            'actor_id' => $actor, 'action' => $action, 'subject_id' => $subject,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    public function history(Document $document): Builder
    {
        return DB::table('legacy_document_logs as l')->leftJoin('legacy_users as s', 's.id', '=', 'l.sender')
            ->leftJoin('legacy_users as r', 'r.id', '=', 'l.receiver')
            ->leftJoin('legacy_log_resolutions as x', 'x.legacy_log_id', '=', 'l.id')
            ->where(fn ($q) => $q->where(fn ($matched) => $matched
                ->where('l.legacy_document_id', $document->legacy_document_id)->where('l.match_status', 'matched'))
                ->orWhere('x.document_id', $document->id))
            ->select('l.*', 's.fname as sender_first', 's.lname as sender_last', 'r.fname as receiver_first', 'r.lname as receiver_last')
            ->orderBy('l.date')->orderBy('l.id');
    }

    public function identity(User $actor, int $legacyId, array $data): void
    {
        DB::transaction(function () use ($actor, $legacyId, $data) {
            $this->authorize($actor);
            $mapping = DB::table('legacy_identity_mappings')->where('legacy_user_id', $legacyId)->lockForUpdate()->first();
            abort_if($mapping === null, 404);
            if ($mapping->state !== 'unverified' || $mapping->legacy_login_enabled || $mapping->legacy_credential_migrated_at !== null
                || DB::table('legacy_record_associations')->where('reserved_legacy_user_id', $legacyId)->exists()) {
                $this->reject('identity', 'Only unverified individual identities can be approved.');
            }
            $identity = DB::table('legacy_users')->find($legacyId);
            if (! $identity || $identity->isgroup || ! LegacyAuthentication::eligibleStatus($identity->status)) {
                $this->reject('identity', 'This identity cannot be authorized as an employee.');
            }
            $email = mb_strtolower(trim($data['email']));
            if (str_ends_with($email, '.invalid')) {
                $this->reject('email', 'Enter the verified employee email.');
            }

            $existing = User::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            $placeholder = User::whereKey($mapping->user_id)->lockForUpdate()->firstOrFail();
            if ($data['mode'] === 'link') {
                if (! $existing || ! $existing->is_active
                    || DB::table('legacy_identity_mappings')->where('user_id', $existing->id)->exists()) {
                    $this->reject('email', 'Select an active existing account without another legacy mapping.');
                }
                DB::table('documents')->where('created_by', $placeholder->id)->whereNotNull('legacy_document_id')
                    ->update(['created_by' => $existing->id]);
                foreach (['from_user_id', 'to_user_id'] as $column) {
                    DB::table('document_routes')->where($column, $placeholder->id)
                        ->whereIn('document_id', DB::table('documents')->whereNotNull('legacy_document_id')->select('id'))
                        ->update([$column => $existing->id]);
                }
                $user = $existing;
            } else {
                LegacyAuthentication::confirmAdministrator($actor, $data['current_password']);
                if ($existing || $placeholder->is_active || $placeholder->role !== 'employee' || $placeholder->google_id !== null) {
                    $this->reject('email', 'This identity or email cannot be provisioned.');
                }
                $placeholder->forceFill(['email' => $email, 'email_verified_at' => now(), 'is_active' => true])->save();
                $user = $placeholder;
            }
            DB::table('legacy_identity_mappings')->where('legacy_user_id', $legacyId)
                ->update([
                    'user_id' => $user->id, 'state' => 'verified',
                    'email_migrated_at' => $data['mode'] === 'provision' ? now() : null,
                ]);
            self::audit(DB::connection(), $actor->id, 'legacy.identity.'.$data['mode'], $legacyId, [
                'before_user_id' => $placeholder->id, 'user_id' => $user->id, 'evidence' => $data['evidence'],
            ]);
        }, 3);
    }

    public function associate(User $actor, Document $document, array $data): void
    {
        DB::transaction(function () use ($actor, $document, $data) {
            $this->authorize($actor);
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            abort_unless($document->legacy_document_id !== null, 404);
            $log = DB::table('legacy_document_logs')->where('id', $data['log_id'])->where('match_status', 'ambiguous')
                ->where('id_track', $document->original_tracking_number)->lockForUpdate()->first();
            if (! $log || DB::table('legacy_log_resolutions')->where('legacy_log_id', $log->id)->exists()) {
                $this->reject('log_id', 'Select an unresolved shared log for this tracking number.');
            }
            DB::table('legacy_log_resolutions')->insert(['legacy_log_id' => $log->id, 'document_id' => $document->id]);
            self::audit(DB::connection(), $actor->id, 'legacy.log.associated', $document->id, [
                'log_id' => $log->id, 'evidence' => $data['evidence'],
            ]);
        }, 3);
    }

    public function resolve(User $actor, Document $document, array $data): void
    {
        DB::transaction(function () use ($actor, $document, $data) {
            $this->authorize($actor);
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            abort_unless($document->legacy_document_id !== null, 404);
            if ($document->legacy_state !== 'review' || $document->current_route_id !== null) {
                $this->reject('state', 'This document has already been resolved.');
            }
            $projection = $document->routingProjection()->lockForUpdate()->first();
            if ($projection && ($projection->version > 1 || $projection->state !== 'unresolved')) {
                $this->reject('state', 'This document already has a reconstructed routing state.');
            }
            $archive = DB::table('legacy_documents')->find($document->legacy_document_id);
            $leg = $this->history($document)->where('l.id', $data['sent_log_id'])->first();
            $receipt = $this->history($document)->where('l.id', $data['receipt_log_id'] ?? 0)->first();
            $closure = $this->history($document)->where('l.id', $data['close_log_id'] ?? 0)->first();
            $state = $data['state'];
            if (! $leg || $leg->status !== 'Pending' || $leg->sender === $leg->receiver || $leg->date < $archive->datecreated
                || ($state !== 'pending' && (! $receipt || $receipt->status !== 'Received'
                    || $receipt->sender !== $leg->sender || $receipt->receiver !== $leg->receiver || ! $this->after($receipt, $leg)))
                || ($state === 'closed' && (! $closure || $closure->status !== 'Closed'
                    || $closure->sender !== $leg->receiver || $closure->receiver !== $leg->sender || ! $this->after($closure, $receipt)))) {
                $this->reject('sent_log_id', 'Provide associated logs that support the selected status and participant direction.');
            }

            $terminal = match ($state) {
                'pending' => $leg,
                'received' => $receipt,
                'closed' => $closure,
            };
            $latest = $this->history($document)->reorder()->where('l.status', '!=', 'Change Title')
                ->orderByDesc('l.date')->orderByDesc('l.id')->first();
            $unresolved = DB::table('legacy_document_logs as l')->leftJoin('legacy_log_resolutions as r', 'r.legacy_log_id', '=', 'l.id')
                ->where('l.id_track', $document->original_tracking_number)->where('l.match_status', 'ambiguous')
                ->whereNull('r.legacy_log_id')->where('l.date', '>=', $leg->date)->exists();
            if ($latest?->id !== $terminal->id || $unresolved || ($archive->status === 'closed' && $state !== 'closed')) {
                $this->reject('state', 'Resolve competing evidence before confirming the terminal routing status.');
            }

            $mappings = DB::table('legacy_identity_mappings')->whereIn('legacy_user_id', [$leg->sender, $leg->receiver])
                ->orderBy('legacy_user_id')->lockForUpdate()->get()->keyBy('legacy_user_id');
            if ($mappings->count() !== 2 || ($state !== 'closed' && $mappings->contains(fn ($mapping) => $mapping->state !== 'verified'))) {
                $this->reject('state', 'Continuation requires both participants to have verified employee mappings.');
            }
            $departments = DB::table('departments')->whereIn('id', [$data['from_department_id'], $data['to_department_id']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if (! $departments->has($data['from_department_id']) || ! $departments->has($data['to_department_id'])) {
                $this->reject('state', 'Select departments that still exist.');
            }
            $participants = User::whereIn('id', $mappings->pluck('user_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sender = $participants[$mappings[$leg->sender]->user_id];
            $receiver = $participants[$mappings[$leg->receiver]->user_id];
            if ($state !== 'closed' && (! $sender->is_active || ! $receiver->is_active
                || $sender->department_id !== (int) $data['from_department_id']
                || $receiver->department_id !== (int) $data['to_department_id']
                || ! $departments[$data['from_department_id']]->is_active || ! $departments[$data['to_department_id']]->is_active)) {
                $this->reject('state', 'Continuation requires active participant accounts in the confirmed departments.');
            }

            $route = $document->routes()->create([
                'from_user_id' => $sender->id, 'to_user_id' => $receiver->id,
                'from_department_id' => $data['from_department_id'], 'to_department_id' => $data['to_department_id'],
                'status' => $state, 'sent_at' => LegacyRoutingEvidence::utc($leg->date),
                'received_at' => $state === 'pending' ? null : LegacyRoutingEvidence::utc($receipt->date),
                'closed_at' => $state === 'closed' ? LegacyRoutingEvidence::utc($closure->date) : null,
                'remarks' => $leg->remarks,
            ]);
            $document->forceFill(['legacy_state' => $state === 'closed' ? 'closed' : 'continued', 'current_route_id' => $route->id])->save();
            $document->events()->create([
                'document_route_id' => $route->id,
                'actor_id' => $actor->id,
                'event_type' => 'legacy_route_confirmed',
                'created_at' => now(),
                'context' => [
                    'actor' => $actor->name, 'actor_department' => $actor->department?->name,
                    'sender' => $sender->name, 'recipient' => $receiver->name,
                    'from_department' => $departments[$route->from_department_id]->name,
                    'to_department' => $departments[$route->to_department_id]->name,
                ],
            ]);
            self::audit(DB::connection(), $actor->id, 'legacy.document.resolved', $document->id, [
                'route_id' => $route->id, 'state' => $state, 'sent_log_id' => $leg->id,
                'from_department_id' => $route->from_department_id, 'to_department_id' => $route->to_department_id,
                'receipt_log_id' => $state === 'pending' ? null : $receipt->id,
                'close_log_id' => $state === 'closed' ? $closure->id : null, 'evidence' => $data['evidence'],
            ]);
        }, 3);
    }

    private function after(object $next, object $previous): bool
    {
        return [$next->date, $next->id] > [$previous->date, $previous->id];
    }

    private function authorize(User $actor): void
    {
        $actor = User::whereKey($actor->id)->lockForUpdate()->first();
        abort_unless($actor?->isAdmin() && $actor->is_active, 403);
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Document;
use App\Models\DocumentEvent;
use App\Models\DocumentRoute;
use App\Models\LegacyRoutingProjection;
use App\Models\User;
use App\Support\DocumentPriority;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DocumentWorkflow
{
    public function __construct(private TrackingNumberAllocator $numbers) {}

    public function create(User $actor, array $data): Document
    {
        Gate::forUser($actor)->authorize('create', Document::class);
        $token = isset($data['creation_token']) ? strtolower($data['creation_token']) : null;
        $existing = fn () => $token === null ? null : Document::where('created_by', $actor->id)->where('creation_token', $token)->first();
        if ($document = $existing()) {
            return $document;
        }

        // Intentionally outside the atomic document/route/event transaction.
        $number = $this->numbers->reserve();
        $disk = empty($data['attachments']) ? null : Storage::disk('local');
        $paths = [];
        $attachments = [];

        try {
            foreach ($data['attachments'] ?? [] as $index => $file) {
                $internalName = (string) Str::uuid();
                $path = $paths[] = 'document-attachments/'.$internalName;
                if (! $disk->putFileAs('document-attachments', $file, $internalName, 'private')) {
                    throw new RuntimeException('Could not store the document attachment.');
                }
                $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name);
                $attachments[] = [
                    'uploaded_by' => $actor->id,
                    'original_filename' => Str::limit($name ?: 'Attachment', 255, ''),
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                    'source' => $data['attachment_sources'][$index] ?? 'upload',
                    'display_order' => count($attachments) + 1,
                ];
            }

            return DB::transaction(function () use ($actor, $data, $number, $token, $attachments) {
                [$sender, $recipient] = $this->participants($actor, (int) $data['recipient_id'], (int) $data['department_id']);
                $document = Document::create($number + [
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'priority' => $data['priority'] ?? DocumentPriority::DEFAULT->value,
                    'creation_token' => $token,
                    'created_by' => $sender->id,
                ]);
                $route = $this->assign($document, $sender, $recipient, $data['remarks'] ?? null);
                $this->event($document, $route, $sender, 'created', new: ['title' => $document->title, 'description' => $document->description]);
                $this->event($document, $route, $sender, 'sent', remarks: $data['remarks'] ?? null);
                $document->attachments()->createMany($attachments);

                return $document;
            }, 3);
        } catch (Throwable $failure) {
            foreach ($paths as $path) {
                try {
                    if (! $disk->delete($path)) {
                        report(new RuntimeException('Could not clean up staged attachment '.$path));
                    }
                } catch (Throwable $cleanupFailure) {
                    report($cleanupFailure);
                }
            }
            if ($failure instanceof UniqueConstraintViolationException && ($document = $existing())) {
                return $document;
            }

            throw $failure;
        }
    }

    public function transition(User $actor, Document $document, string $action, array $data): Document
    {
        abort_unless(in_array($action, ['receive', 'decline', 'forward', 'close'], true), 404);

        return DB::transaction(function () use ($actor, $document, $action, $data) {
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $route = DocumentRoute::whereKey($document->current_route_id)->lockForUpdate()->firstOrFail();
            $document->setRelation('currentRoute', $route);
            if ((int) $data['route_id'] !== $route->id) {
                throw ValidationException::withMessages(['route_id' => 'This assignment has changed. Reload the document before acting.']);
            }
            // Check ownership before resolving return/forward recipients.
            Gate::forUser($actor)->authorize($action, $document);
            if ($action === 'forward') {
                [$actor, $recipient] = $this->participants($actor, (int) $data['recipient_id'], (int) $data['department_id']);
            } elseif ($action === 'decline') {
                $previous = User::find($route->from_user_id);
                if (! $previous || ! $previous->department_id) {
                    throw ValidationException::withMessages(['reason' => 'The previous sender is unavailable. The document has not been changed.']);
                }
                [$actor, $recipient] = $this->participants($actor, $previous->id, $previous->department_id, returning: true);
            } else {
                $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            }
            Gate::forUser($actor)->authorize($action, $document);
            $remarks = $data['remarks'] ?? null;
            if ($action === 'receive') {
                $route->update(['status' => 'received', 'received_at' => now()]);
                $this->event($document, $route, $actor, 'received');
            } elseif ($action === 'decline') {
                if (trim($data['reason'] ?? '') === '') {
                    throw ValidationException::withMessages(['reason' => 'A decline reason is required.']);
                }
                $route->update(['status' => 'declined', 'declined_at' => now()]);
                $this->event($document, $route, $actor, 'declined', remarks: $data['reason']);
                $returned = $this->assign($document, $actor, $recipient, $data['reason']);
                $this->event($document, $returned, $actor, 'returned', remarks: $data['reason']);
            } elseif ($action === 'forward') {
                if (isset($data['title']) && $data['title'] !== $document->title) {
                    $oldTitle = $document->title;
                    $document->update(['title' => $data['title']]);
                    $this->event($document, $route, $actor, 'title_changed', ['title' => $oldTitle], ['title' => $data['title']]);
                }
                $route->update(['status' => 'forwarded']);
                $next = $this->assign($document, $actor, $recipient, $remarks);
                $this->event($document, $next, $actor, 'forwarded', ['route_id' => $route->id], ['route_id' => $next->id], $remarks);
            } else {
                $route->update(['status' => 'closed', 'closed_at' => now()]);
                $this->event($document, $route, $actor, 'closed', remarks: $remarks);
            }
            $document->touch();

            return $document->unsetRelation('currentRoute');
        }, 3);
    }

    public function view(User $actor, Document $document): Document
    {
        return DB::transaction(function () use ($actor, $document) {
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $route = $document->current_route_id === null && $document->legacy_state !== null
                ? null : DocumentRoute::whereKey($document->current_route_id)->lockForUpdate()->firstOrFail();
            $document->setRelation('currentRoute', $route);
            $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('view', $document);
            if ($route === null) {
                $projection = $document->routingProjection()->lockForUpdate()->first();
                if ($projection?->delivered_at && ! $projection->seen_at
                    && in_array($projection->state, LegacyRoutingProjection::OUTSTANDING, true)
                    && LegacyRecordLinks::routingAssociation($actor)->where('a.legacy_user_id', $projection->holder_id)->lockForUpdate()->first()) {
                    $projection->update(['seen_at' => now()]);
                    $this->projectedEvent($document, $projection, $actor, 'seen');
                }

                return $document->setRelation('routingProjection', $projection);
            }
            if ($document->legacy_state === 'review') {
                return $document;
            }
            if ($route->to_user_id === $actor->id && in_array($route->status, ['pending', 'received'], true) && ! $route->seen_at) {
                $route->update(['seen_at' => now()]);
                $this->event($document, $route, $actor, 'seen');
                $document->touch();
            }

            return $document;
        }, 3);
    }

    public function continueHistorical(User $actor, Document $document, string $action, array $data): void
    {
        DB::transaction(function () use ($actor, $document, $action, $data) {
            $document = Document::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $projection = $document->routingProjection()->lockForUpdate()->first();
            abort_unless($projection, 403);
            if ($document->current_route_id !== null || $projection->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This assignment has changed. Reload the document before acting.']);
            }

            $departments = Department::orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->email_verified_at && $actor->hasCompleteProfile(), 403);
            $association = LegacyRecordLinks::routingAssociation($actor)->lockForUpdate()->first();
            abort_unless($association && (int) $association->legacy_user_id === $projection->holder_id, 403);
            if ((int) $association->id !== (int) $data['association_id']) {
                throw ValidationException::withMessages(['association_id' => 'Your historical account has changed. Reload the document before acting.']);
            }
            $allowed = match ($projection->state) {
                'pending' => ['receive', 'decline'],
                'received', 'returned' => ['forward', 'close'],
                default => [],
            };
            abort_unless(in_array($action, $allowed, true), 403);

            $route = null;
            $history = ['before' => $projection->state, 'holder' => $projection->holder_id];
            $changes = ['version' => $projection->version + 1];
            if ($action === 'receive') {
                $changes += ['state' => 'received', 'received_at' => now()];
                $boundSender = DB::table('legacy_record_associations')
                    ->where('reserved_legacy_user_id', $projection->sender_id)
                    ->where('evidence', '!=', LegacyRecordLinks::PROFILE_CLAIM_EVIDENCE)
                    ->whereColumn('legacy_user_id', 'reserved_legacy_user_id')->whereColumn('user_id', 'reserved_user_id')
                    ->whereIn('status', ['confirmed', 'linked'])->whereNull('unlinked_at')->lockForUpdate()->first();
                $sender = $boundSender ? User::whereKey($boundSender->user_id)->lockForUpdate()->first() : null;
                if ($sender?->is_active && $sender->hasCompleteProfile() && $sender->email_verified_at
                    && $departments->get($sender->department_id)?->is_active && $departments->get($actor->department_id)?->is_active) {
                    $route = $document->routes()->create([
                        'from_user_id' => $sender->id, 'from_department_id' => $sender->department_id,
                        'to_user_id' => $actor->id, 'to_department_id' => $actor->department_id,
                        'status' => 'received', 'sent_at' => $projection->assigned_at, 'received_at' => now(),
                        'seen_at' => $projection->seen_at ?? now(),
                    ]);
                }
            } elseif ($action === 'decline') {
                $changes += ['state' => 'returned', 'holder_id' => $projection->sender_id, 'sender_id' => $projection->holder_id,
                    'delivered_at' => now(), 'seen_at' => null];
            } elseif ($action === 'close') {
                $changes += ['state' => 'closed', 'holder_id' => null];
            } else {
                [$actor, $recipient] = $this->participants($actor, (int) $data['recipient_id'], (int) $data['department_id']);
                $route = $this->assign($document, $actor, $recipient, $data['remarks'] ?? null);
                if (isset($data['title']) && $data['title'] !== $document->title) {
                    $oldTitle = $document->title;
                    $document->update(['title' => $data['title']]);
                    $this->event($document, $route, $actor, 'title_changed', ['title' => $oldTitle], ['title' => $data['title']]);
                }
                $changes['state'] = 'consumed';
            }

            if ($route) {
                $document->forceFill(['current_route_id' => $route->id, 'legacy_state' => 'continued'])->save();
                $changes['state'] = 'consumed';
                $changes['native_route_id'] = $route->id;
            }
            $projection->update($changes);
            $this->projectedEvent($document, $projection, $actor, match ($action) {
                'receive' => 'received', 'decline' => 'declined', 'close' => 'closed', 'forward' => 'forwarded',
            }, $route, $data['reason'] ?? $data['remarks'] ?? null, $history);
            $document->touch();
        }, 3);
    }

    private function projectedEvent(Document $document, LegacyRoutingProjection $projection, User $actor, string $type, ?DocumentRoute $route = null, ?string $remarks = null, ?array $before = null): void
    {
        $route?->loadMissing(['sender', 'recipient', 'fromDepartment', 'toDepartment']);
        $identities = DB::table('legacy_users')->whereIn('id', array_filter([$projection->sender_id, $projection->holder_id]))->get()->keyBy('id');
        $source = $identities->get($projection->sender_id);
        $holder = $identities->get($projection->holder_id);
        $document->events()->create([
            'document_route_id' => $route?->id, 'actor_id' => $actor->id, 'event_type' => $type, 'remarks' => $remarks,
            'created_at' => now(),
            'previous_value' => $before, 'new_value' => ['state' => $projection->state, 'holder' => $projection->holder_id],
            'context' => [
                'actor' => $actor->name, 'actor_department' => $actor->department?->name,
                'sender' => $route?->sender->name ?? trim(($source->fname ?? '').' '.($source->lname ?? '')),
                'recipient' => $route?->recipient->name ?? trim(($holder->fname ?? '').' '.($holder->lname ?? '')),
                'from_department' => $route?->fromDepartment->name ?? '', 'to_department' => $route?->toDepartment->name ?? '',
                'legacy_document_id' => $projection->legacy_document_id, 'terminal_log_id' => $projection->terminal_log_id,
                'projection_version' => $projection->version,
            ],
        ]);
    }

    private function participants(User $actor, int $recipientId, int $departmentId, bool $returning = false): array
    {
        // Department -> user lock order matches account management. Revalidate after locking.
        $departments = Department::orderBy('id')->lockForUpdate()->get();
        $users = User::whereIn('id', [$actor->id, $recipientId])->orderBy('id')->lockForUpdate()->get();
        $actor = $users->firstWhere('id', $actor->id);
        $recipient = $users->firstWhere('id', $recipientId);
        abort_unless($actor?->is_active, 403);
        if (! $recipient?->is_active || $recipient->department_id !== $departmentId || ! $departments->firstWhere('id', $departmentId)?->is_active) {
            throw ValidationException::withMessages([$returning ? 'reason' : 'recipient_id' => $returning
                ? 'The previous sender or their department is inactive or unavailable. The document has not been changed.'
                : 'Choose an active recipient in the selected active department.']);
        }
        // Returning must remain possible even if the declining recipient's department was deactivated.
        if (! $actor->department_id || (! $returning && ! $departments->firstWhere('id', $actor->department_id)?->is_active)) {
            throw ValidationException::withMessages(['department_id' => 'Your account must belong to an active department to send documents.']);
        }

        return [$actor, $recipient];
    }

    private function assign(Document $document, User $sender, User $recipient, ?string $remarks): DocumentRoute
    {
        $route = $document->routes()->create([
            'from_user_id' => $sender->id, 'from_department_id' => $sender->department_id,
            'to_user_id' => $recipient->id, 'to_department_id' => $recipient->department_id,
            'status' => 'pending', 'sent_at' => now(), 'remarks' => $remarks,
        ]);
        $document->update(['current_route_id' => $route->id]);

        return $route;
    }

    private function event(Document $document, DocumentRoute $route, User $actor, string $type, ?array $previous = null, ?array $new = null, ?string $remarks = null): void
    {
        $actor->loadMissing('department');
        $route->loadMissing(['sender', 'recipient', 'fromDepartment', 'toDepartment']);
        DocumentEvent::create([
            'document_id' => $document->id, 'document_route_id' => $route->id, 'actor_id' => $actor->id,
            'event_type' => $type, 'previous_value' => $previous, 'new_value' => $new, 'remarks' => $remarks, 'created_at' => now(),
            'context' => [
                'actor' => $actor->name, 'actor_department' => $actor->department?->name,
                'sender' => $route->sender->name, 'from_department' => $route->fromDepartment->name,
                'recipient' => $route->recipient->name, 'to_department' => $route->toDepartment->name,
            ],
        ]);
    }
}

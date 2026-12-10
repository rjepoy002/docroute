<?php

namespace App\Models;

use App\Services\LegacyRecordLinks;
use App\Support\DocumentPriority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;

class Document extends Model
{
    public const REGISTRY_COLUMNS = [
        'id', 'legacy_document_id', 'legacy_state', 'tracking_number', 'original_tracking_number',
        'title', 'priority', 'created_by', 'current_route_id', 'created_at', 'updated_at',
    ];

    private const PRIORITY_SQL = 'LOWER(TRIM(documents.priority))';

    protected $fillable = ['document_number_id', 'tracking_number', 'title', 'description', 'created_by', 'current_route_id', 'document_type', 'priority', 'creation_token'];

    protected $hidden = ['creation_token'];

    protected function casts(): array
    {
        return ['document_number_id' => 'integer', 'created_by' => 'integer', 'current_route_id' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function currentRoute(): BelongsTo
    {
        return $this->belongsTo(DocumentRoute::class, 'current_route_id');
    }

    public function routes(): HasMany
    {
        return $this->hasMany(DocumentRoute::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DocumentAttachment::class)->orderBy('display_order');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DocumentEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function routingProjection(): HasOne
    {
        return $this->hasOne(LegacyRoutingProjection::class);
    }

    public function effectiveStatus(): ?string
    {
        if ($this->legacy_state === 'review' && ! $this->routingProjection) {
            return 'review';
        }
        if ($this->currentRoute) {
            return $this->currentRoute->status;
        }

        $state = $this->routingProjection?->state;

        return match ($state) {
            'unresolved' => 'review',
            'pending', 'received', 'returned', 'closed' => $state,
            default => $this->legacy_state,
        };
    }

    public function effectivePriority(): ?DocumentPriority
    {
        return $this->legacy_document_id === null ? DocumentPriority::fromStored($this->priority) : null;
    }

    public function scopeWithPriority(Builder $query, DocumentPriority $priority): Builder
    {
        return $query->whereNull('documents.legacy_document_id')
            ->whereIn(new Expression(self::PRIORITY_SQL), $priority->storedValues());
    }

    public function scopeOrderByPriority(Builder $query, bool $highestFirst): Builder
    {
        // Imported rows inherit the column default, even though the source has no priority.
        $rank = 'CASE WHEN documents.legacy_document_id IS NULL THEN CASE '.self::PRIORITY_SQL;
        $bindings = [];
        foreach (DocumentPriority::cases() as $priority) {
            foreach ($priority->storedValues() as $value) {
                $rank .= ' WHEN ? THEN ?';
                $bindings[] = $value;
                $bindings[] = $priority->rank();
            }
        }
        $rank .= ' END END';

        return $query->orderByRaw("COALESCE($rank, ?) ".($highestFirst ? 'DESC' : 'ASC'), [...$bindings, $highestFirst ? 0 : DocumentPriority::Urgent->rank() + 1])
            ->orderByDesc('documents.updated_at')->orderByDesc('documents.id');
    }

    public function scopeWithEffectiveStatus(Builder $query, string $status): Builder
    {
        return $query->where(fn (Builder $state) => $state
            ->whereHas('currentRoute', fn (Builder $route) => $route->where('status', $status))
            ->orWhere(fn (Builder $historical) => $historical->whereNull('current_route_id')
                ->where(fn (Builder $source) => $source
                    ->whereHas('routingProjection', fn (Builder $projection) => $projection->where('state', $status === 'review' ? 'unresolved' : $status))
                    ->orWhere(fn (Builder $original) => $original->whereDoesntHave('routingProjection')->where('legacy_state', $status)))));
    }

    public function scopeQueue(Builder $query, User $user, string $queue): Builder
    {
        $association = LegacyRecordLinks::activeAssociations($user->id)->select('a.legacy_user_id');

        return $query->where(fn (Builder $branch) => $branch
            ->where(function (Builder $native) use ($user, $queue) {
                if ($queue === 'outgoing') {
                    $native->where(fn (Builder $sent) => $sent
                        ->where(fn (Builder $created) => $created->whereNull('legacy_document_id')->whereNull('legacy_state')->where('created_by', $user->id))
                        ->orWhere(fn (Builder $continued) => $continued->where('legacy_state', 'continued')
                            ->whereHas('currentRoute', fn (Builder $route) => $route->where('from_user_id', $user->id))
                            ->where(fn (Builder $sent) => $sent
                                ->whereDoesntHave('routingProjection', fn (Builder $projection) => $projection->whereColumn('native_route_id', 'documents.current_route_id'))
                                ->orWhereHas('events', fn (Builder $event) => $event->where('event_type', 'forwarded')
                                    ->whereColumn('document_route_id', 'documents.current_route_id')))));

                    return;
                }

                $native->assignedTo($user);
                if ($queue === 'pending') {
                    $native->whereHas('currentRoute', fn (Builder $route) => $route->where('status', 'pending'));
                } elseif ($queue === 'unseen') {
                    $native->whereHas('currentRoute', fn (Builder $route) => $route->whereNull('seen_at'));
                }
            })
            ->orWhere(fn (Builder $historical) => $historical->whereNull('current_route_id')
                ->whereHas('routingProjection', function (Builder $projection) use ($queue, $association) {
                    $projection->whereIn($queue === 'outgoing' ? 'sender_id' : 'holder_id', $association)
                        ->whereIn('state', in_array($queue, ['outgoing', 'pending'], true) ? ['pending'] : LegacyRoutingProjection::OUTSTANDING);
                    if ($queue === 'unseen') {
                        $projection->whereNotNull('delivered_at')->whereNull('seen_at');
                    }
                })));
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->when(! $user->isAdmin(), fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $operational) => $operational
                ->where(fn (Builder $state) => $state->whereNull('legacy_state')->orWhere('legacy_state', '!=', 'review'))
                ->operationalParticipation($user))
            ->orWhere(fn (Builder $historical) => $historical->historicalParticipation($user))));
    }

    public function scopeRegistryVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(fn (Builder $registry) => $registry
            ->where(fn (Builder $shared) => $shared
                ->where(fn (Builder $state) => $state->whereNull('legacy_state')->orWhere('legacy_state', '!=', 'review')
                    ->orWhere(fn (Builder $resolved) => $resolved->whereNull('current_route_id')
                        ->whereHas('routingProjection', fn (Builder $projection) => $projection
                            ->whereIn('state', ['pending', 'received', 'returned', 'closed']))))
                ->whereDoesntHave('routingProjection', fn (Builder $projection) => $projection->where('state', 'unresolved')))
            ->orWhere(fn (Builder $workspace) => $workspace->visibleTo($user)));
    }

    public function scopeParticipatedBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $participation) => $participation->operationalParticipation($user)
            ->orWhere(fn (Builder $historical) => $historical->historicalParticipation($user)));
    }

    public function scopeHistoricalParticipation(Builder $query, User $user): Builder
    {
        $identities = LegacyRecordLinks::authorizedArchiveIdentities($user);
        $historical = LegacyRecordLinks::historicalUser($user);
        $involvesIdentity = fn (QueryBuilder $participant) => $participant
            ->whereIn('l.sender', $identities)->orWhereIn('l.receiver', $identities);

        return $query->whereNotNull('documents.legacy_document_id')
            ->where(fn (Builder $evidence) => $evidence
                ->whereIn('documents.created_by', $historical)
                ->orWhereHas('routes', fn (Builder $route) => $route->whereIn('from_user_id', $historical)->orWhereIn('to_user_id', $historical))
                ->orWhereExists(fn (QueryBuilder $author) => $author->selectRaw('1')->from('legacy_documents as archive')
                    ->whereColumn('archive.id', 'documents.legacy_document_id')->whereIn('archive.author', $identities))
                ->orWhereExists(fn (QueryBuilder $logs) => $logs->selectRaw('1')->from('legacy_document_logs as l')
                    ->whereColumn('l.legacy_document_id', 'documents.legacy_document_id')->where('l.match_status', 'matched')
                    ->where($involvesIdentity))
                ->orWhereExists(fn (QueryBuilder $approved) => $approved->selectRaw('1')->from('legacy_log_resolutions as resolution')
                    ->join('legacy_document_logs as l', 'l.id', '=', 'resolution.legacy_log_id')
                    ->whereColumn('resolution.document_id', 'documents.id')->where($involvesIdentity)));
    }

    public function scopeOperationalParticipation(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user) {
            $query->where('created_by', $user->id)
                ->orWhereHas('routes', fn (Builder $route) => $route->where('from_user_id', $user->id)->orWhere('to_user_id', $user->id));
        });
    }

    public function scopeAssignedTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $state) => $state->whereNull('legacy_state')->orWhere('legacy_state', '!=', 'review'))
            ->whereHas('currentRoute', fn (Builder $route) => $route->where('to_user_id', $user->id)->whereIn('status', ['pending', 'received']));
    }
}

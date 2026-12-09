<?php

namespace App\Support;

use App\Models\Document;
use App\Models\User;
use App\Services\LegacyRecordLinks;

class DocumentOverview
{
    /** Completed = closed documents created by this user OR closed by this user, counted once. */
    public function forUser(User $user): array
    {
        $counts = [];
        foreach (['incoming', 'outgoing', 'pending', 'unseen'] as $queue) {
            $counts[$queue] = Document::queue($user, $queue)->count();
        }

        $historical = LegacyRecordLinks::historicalUserId($user) ?? 0;
        $counts['completed'] = Document::visibleTo($user)->withEffectiveStatus('closed')
            ->where(fn ($query) => $query->where('created_by', $user->id)
                ->orWhereHas('currentRoute', fn ($route) => $route->where('to_user_id', $user->id))
                ->orWhereHas('events', fn ($event) => $event->where('actor_id', $user->id)->where('event_type', 'closed'))
                ->orWhere(fn ($legacy) => $legacy->whereNotNull('legacy_document_id')
                    ->where(fn ($alias) => $alias->where('created_by', $historical)
                        ->orWhereHas('currentRoute', fn ($route) => $route->where('to_user_id', $historical)))))
            ->count();

        return $counts;
    }

    public function urgentAwaitingActionForUser(User $user): int
    {
        return Document::queue($user, 'incoming')->withPriority(DocumentPriority::Urgent)->count();
    }

    public function sidebarCounts(User $user, ?array $queueCounts = null): array
    {
        $queueCounts ??= $this->forUser($user);
        $workspace = Document::visibleTo($user)->toBase()
            ->selectRaw('COUNT(*) AS all_count, COUNT(legacy_document_id) AS historical_count')->first();

        return $queueCounts + ['index' => (int) $workspace->all_count, 'historical' => (int) $workspace->historical_count];
    }

    public function historicalForUser(User $user): array
    {
        $history = Document::visibleTo($user)
            ->join('legacy_documents as archive', 'archive.id', '=', 'documents.legacy_document_id')
            ->selectRaw('COUNT(*) AS historical')
            ->selectRaw("SUM(CASE WHEN archive.status = 'open' THEN 1 ELSE 0 END) AS historical_open")
            ->selectRaw("SUM(CASE WHEN archive.status = 'closed' THEN 1 ELSE 0 END) AS historical_closed")
            ->toBase()->first();

        return array_map('intval', (array) $history);
    }

    public function recentForUser(User $user)
    {
        return Document::visibleTo($user)->participatedBy($user)
            ->with(['currentRoute.recipient', 'currentRoute.toDepartment', 'routingProjection'])->latest('updated_at')->orderByDesc('id')->limit(5)->get();
    }
}

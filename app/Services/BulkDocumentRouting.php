<?php

namespace App\Services;

use App\Models\Document;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class BulkDocumentRouting
{
    public function __construct(private DocumentWorkflow $workflow) {}

    public function selections(User $actor, LengthAwarePaginator $documents): array
    {
        $documents->getCollection()->loadMissing('currentRoute.sender.department');
        $associations = $documents->contains(fn (Document $document) => $document->current_route_id === null)
            ? LegacyRecordLinks::routingAssociation($actor)->pluck('a.id', 'a.legacy_user_id')
            : collect();

        $selections = [];
        foreach ($documents as $document) {
            $route = $document->currentRoute;
            $source = $document->legacy_document_id === null ? 'native' : 'legacy';
            $id = $document->legacy_document_id ?? $document->id;

            if ($route) {
                $receive = $actor->can('receive', $document);
                $decline = $actor->can('decline', $document) && $actor->department_id
                    && $route->sender->is_active && $route->sender->department?->is_active;
                if (! $receive && ! $decline) {
                    continue;
                }
                $selections[$document->id] = [
                    'token' => "$source:$id:route:{$route->id}",
                    'receive' => $receive,
                    'decline' => $decline,
                ];
            } elseif (! $route && ($projection = $document->routingProjection)
                && ($association = $associations->get($projection->holder_id))
                && in_array('receive', $projection->routingActions(), true)) {
                $selections[$document->id] = [
                    'token' => "legacy:$id:projection:{$projection->version}:$association",
                    'receive' => true,
                    'decline' => true,
                ];
            }
        }

        return $selections;
    }

    public function process(User $actor, string $action, array $tokens, ?string $reason): array
    {
        $result = ['action' => $action, 'processed' => 0, 'skipped' => 0, 'failed' => 0, 'issues' => [], 'retry' => []];

        foreach ($tokens as $token) {
            $parts = explode(':', $token);
            [$source, $id, $kind, $assignment] = $parts;
            $document = null;
            try {
                $document = $source === 'legacy'
                    ? Document::where('legacy_document_id', $id)->firstOrFail()
                    : Document::whereNull('legacy_document_id')->findOrFail($id);

                if ($kind === 'projection') {
                    $this->workflow->continueHistorical($actor, $document, $action, [
                        'version' => $assignment, 'association_id' => $parts[4], 'reason' => $reason,
                    ]);
                } else {
                    $this->workflow->transition($actor, $document, $action, ['route_id' => $assignment, 'reason' => $reason]);
                }
                $result['processed']++;
            } catch (Throwable $exception) {
                $skipped = $exception instanceof AuthorizationException
                    || $exception instanceof ModelNotFoundException
                    || $exception instanceof ValidationException
                    || ($exception instanceof HttpExceptionInterface && in_array($exception->getStatusCode(), [403, 404], true));
                $result[$skipped ? 'skipped' : 'failed']++;
                if ($document) {
                    $result['issues'][$document->id] = $skipped
                        ? 'The assignment changed or the document is no longer eligible for this action.'
                        : 'Processing failed.';
                    if (! $skipped) {
                        $result['retry'][] = $token;
                    }
                }
                if (! $skipped) {
                    report($exception);
                }
            }
        }

        return $result;
    }
}

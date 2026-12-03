<?php

namespace App\Services;

class LegacyRoutingReplay
{
    public function project(object $document, iterable $logs, iterable $ambiguous, array $participants): array
    {
        $state = 'empty';
        $assignment = $receipt = $terminal = $previous = $invalid = null;
        $holder = $sender = null;
        $sameSecond = $inversion = false;
        $failure = null;
        $rows = [];
        foreach ($logs as $log) {
            $rows[] = [$log->id, $log->date, $log->sender, $log->receiver, $log->status];
            $sameSecond = $sameSecond || $previous?->date === $log->date;
            $inversion = $inversion || ($previous && $previous->id > $log->id);
            $previous = $log;
            if ($failure !== null) {
                continue;
            }

            if ($log->date < $document->datecreated || $log->sender === $log->receiver
                || ! isset($participants[$log->sender], $participants[$log->receiver])) {
                $failure = 'invalid_time_or_participant';
            } elseif ($log->status === 'Change Title' && in_array($state, ['received', 'returned'], true) && $holder === $log->sender) {
                continue;
            } elseif ($log->status === 'Pending'
                && (($state === 'empty' && $log->sender === $document->author)
                    || (in_array($state, ['received', 'returned'], true) && $holder === $log->sender))) {
                $state = 'pending';
                $assignment = $log;
                $receipt = null;
                $sender = $log->sender;
                $holder = $log->receiver;
            } elseif ($log->status === 'Received' && $state === 'pending'
                && $assignment->sender === $log->sender && $assignment->receiver === $log->receiver) {
                $state = 'received';
                $receipt = $log;
            } elseif ($log->status === 'Declined' && $state === 'pending'
                && $assignment->receiver === $log->sender && $assignment->sender === $log->receiver) {
                $state = 'returned';
                $holder = $log->receiver;
            } elseif ($log->status === 'Closed' && $state === 'received'
                && $assignment->receiver === $log->sender && $assignment->sender === $log->receiver) {
                $state = 'closed';
                $holder = null;
            } else {
                $failure = 'invalid_transition';
            }

            if ($failure !== null) {
                $invalid = $log->id;
            } else {
                $terminal = $log;
            }
        }

        $competing = [];
        foreach ($ambiguous as $log) {
            if ($log->date >= $document->datecreated) {
                $competing[] = $log->id;
            }
        }
        $reason = match (true) {
            $competing !== [] => 'ambiguous_relationship',
            $rows === [] => 'missing_history',
            $inversion || ($sameSecond && $failure !== null) => 'uncertain_order',
            $failure !== null => $failure,
            ($document->status === 'closed') !== ($state === 'closed') => 'conflicting_status',
            default => null,
        };

        return [
            'state' => $reason === null ? $state : 'unresolved',
            'unresolved_reason' => $reason,
            'sender_id' => $sender,
            'holder_id' => $reason === null ? $holder : null,
            'assignment_log_id' => $assignment?->id,
            'receipt_log_id' => $receipt?->id,
            'terminal_log_id' => $terminal?->id,
            'assigned_at' => $assignment ? LegacyRoutingEvidence::utc($assignment->date)->toDateTimeString() : null,
            'received_at' => $receipt ? LegacyRoutingEvidence::utc($receipt->date)->toDateTimeString() : null,
            'evidence' => json_encode([
                'archive_digest' => hash('sha256', json_encode([$document->id, $document->id_track, $document->author, $document->datecreated, $document->status, $rows, $competing], JSON_THROW_ON_ERROR)),
                'competing_log_ids' => $competing,
                'failed_log_id' => $invalid,
            ], JSON_THROW_ON_ERROR),
        ];
    }
}

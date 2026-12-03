<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class LegacyRoutingEvidence
{
    public static function utc(string $date): Carbon
    {
        return Carbon::parse($date, 'Asia/Taipei')->utc();
    }

    /** Only a consistent sequence can establish historical closure automatically. */
    public function state(object $document, iterable $logs): string
    {
        if ($document->tracking_conflict || $document->status !== 'closed') {
            return 'review';
        }

        $leg = null;
        $received = false;
        $closed = false;
        foreach ($logs as $log) {
            if ($closed || $log->date < $document->datecreated || $log->sender === $log->receiver) {
                return 'review';
            }
            if ($log->status === 'Change Title') {
                if (! $received || $leg->receiver !== $log->sender) {
                    return 'review';
                }

                continue;
            }
            if ($log->status === 'Pending') {
                if ($log->sender !== ($leg ? $leg->receiver : $document->author) || ($leg && ! $received)) {
                    return 'review';
                }
                $leg = $log;
                $received = false;

                continue;
            }
            if ($log->status === 'Received' && $leg && ! $received
                && $leg->sender === $log->sender && $leg->receiver === $log->receiver) {
                $received = true;

                continue;
            }
            if ($log->status === 'Closed' && $received
                && $leg->receiver === $log->sender && $leg->sender === $log->receiver) {
                $closed = true;

                continue;
            }

            return 'review';
        }

        return $closed ? 'closed' : 'review';
    }
}

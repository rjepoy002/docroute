<?php

namespace App\Console\Commands;

use App\Services\LegacyRoutingReplay;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReconstructLegacyRouting extends Command
{
    protected $signature = 'docroute:reconstruct-legacy-routing
        {--dry-run : Read the archive and print the classification without writing}
        {--apply : Publish the reviewed reconstruction}
        {--reconcile : Refresh untouched unresolved projections from reviewed log evidence}
        {--expect-database= : Refuse to run against any other database}
        {--fingerprint= : SHA-256 from the reviewed dry-run}';

    protected $description = 'Reconstruct historical responsibilities without manufacturing native transactions';

    public function handle(LegacyRoutingReplay $replay): int
    {
        $apply = $this->option('apply');
        $reconcile = $this->option('reconcile');
        $expected = (string) $this->option('fingerprint');
        if ($apply === $this->option('dry-run') || ($apply && ! preg_match('/^[a-f0-9]{64}$/D', $expected)) || ($reconcile && ! $apply)) {
            $this->error('Choose --dry-run or --apply with a reviewed --fingerprint.');

            return self::INVALID;
        }
        $database = DB::connection()->getDatabaseName();
        if ($this->option('expect-database') && $this->option('expect-database') !== $database) {
            $this->error("Configured database is $database. No reconstruction ran.");

            return self::INVALID;
        }
        $this->line("Database: $database");

        try {
            $result = DB::transaction(function () use ($replay, $apply, $expected, $reconcile) {
                $hash = hash_init('sha256');
                hash_update($hash, "legacy-routing-v1\n");
                $counts = [];
                $statuses = [];
                $published = 0;
                $reconciled = 0;
                $staged = $apply ? tmpfile() : null;
                if ($staged === false) {
                    throw new RuntimeException('Unable to stage the reconstruction.');
                }
                $participants = DB::table('legacy_users')->pluck('id', 'id')->all();
                $projection = DB::table('legacy_documents as a')->join('documents as d', 'd.legacy_document_id', '=', 'a.id')
                    ->select('a.*', 'd.id as document_id');

                if ((clone $projection)->count() !== DB::table('legacy_documents')->count()) {
                    throw new RuntimeException('The operational crosswalk does not cover the archive.');
                }

                $projection->chunkById(250, function ($batch) use ($replay, $participants, $hash, $staged, &$counts, &$statuses) {
                    $ids = $batch->pluck('id');
                    $logs = DB::table('legacy_document_logs as l')
                        ->leftJoin('legacy_log_resolutions as x', 'x.legacy_log_id', '=', 'l.id')
                        ->leftJoin('documents as resolved', 'resolved.id', '=', 'x.document_id')
                        ->where(fn ($q) => $q->whereIn('resolved.legacy_document_id', $ids)
                            ->orWhere(fn ($q) => $q->whereNull('x.legacy_log_id')->where('l.match_status', 'matched')->whereIn('l.legacy_document_id', $ids)))
                        ->orderBy('l.date')->orderBy('l.id')
                        ->get(['l.*', 'resolved.legacy_document_id as resolved_id'])
                        ->groupBy(fn ($row) => $row->resolved_id ?? $row->legacy_document_id);
                    $ambiguous = DB::table('legacy_document_logs as l')
                        ->leftJoin('legacy_log_resolutions as x', 'x.legacy_log_id', '=', 'l.id')
                        ->whereNull('x.legacy_log_id')->where('l.match_status', 'ambiguous')->whereIn('l.id_track', $batch->pluck('id_track'))
                        ->orderBy('l.date')->orderBy('l.id')->get(['l.id', 'l.date', 'l.id_track'])
                        ->groupBy(fn ($row) => strtolower(rtrim($row->id_track)));

                    foreach ($batch as $document) {
                        $row = $replay->project($document, $logs->get($document->id, []), $ambiguous->get(strtolower(rtrim($document->id_track)), []), $participants);
                        $row += ['document_id' => $document->document_id, 'legacy_document_id' => $document->id];
                        $line = json_encode($row, JSON_THROW_ON_ERROR)."\n";
                        hash_update($hash, $line);
                        $class = $row['unresolved_reason'] ?? $row['state'];
                        $counts[$class] = ($counts[$class] ?? 0) + 1;
                        $statuses[$document->status][$class] = ($statuses[$document->status][$class] ?? 0) + 1;
                        if ($staged && fwrite($staged, $line) !== strlen($line)) {
                            throw new RuntimeException('Unable to stage all reconstruction rows.');
                        }
                    }
                    $this->line('Replayed '.array_sum($counts).' documents');
                }, 'a.id', 'id');

                $fingerprint = hash_final($hash);
                if ($apply && ! hash_equals($expected, $fingerprint)) {
                    throw new RuntimeException("Fingerprint mismatch. Nothing published. Current fingerprint: $fingerprint");
                }
                if ($staged) {
                    rewind($staged);
                    $batch = [];
                    while (($line = fgets($staged)) !== false) {
                        $batch[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                        if (count($batch) === 250) {
                            $this->publish($batch, $reconcile, $published, $reconciled);
                            $batch = [];
                        }
                    }
                    if ($batch !== []) {
                        $this->publish($batch, $reconcile, $published, $reconciled);
                    }
                    fclose($staged);
                }

                ksort($counts);

                return compact('fingerprint', 'counts', 'statuses', 'published', 'reconciled');
            }, 3);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function publish(array $rows, bool $reconcile, int &$published, int &$reconciled): void
    {
        $ids = array_column($rows, 'document_id');
        $documents = DB::table('documents')->whereIn('id', $ids)->orderBy('id')
            ->lockForUpdate()->get(['id', 'current_route_id'])->keyBy('id');
        $existing = DB::table('legacy_routing_projections')->whereIn('document_id', $ids)
            ->lockForUpdate()->get()->keyBy('document_id');
        $fresh = [];
        foreach ($rows as $row) {
            $id = $row['document_id'];
            $prior = $existing->get($id);
            if (! $prior) {
                $fresh[] = $row + ['created_at' => now(), 'updated_at' => now()];
            } elseif ($reconcile && $prior->state === 'unresolved' && $prior->version === 1
                && $documents[$id]->current_route_id === null
                && ! DB::table('document_events')->where('document_id', $id)->exists()
                && json_decode($prior->evidence, true) !== json_decode($row['evidence'], true)) {
                DB::table('legacy_routing_projections')->where('document_id', $id)->update($row + ['updated_at' => now()]);
                $reconciled++;
            }
        }
        if ($fresh !== []) {
            DB::table('legacy_routing_projections')->insert($fresh);
            $published += count($fresh);
        }
    }
}

<?php

namespace App\Services;

use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\LostConnectionException;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class LegacyArchiveImporter
{
    public function verifyArchive(Connection $destination): string
    {
        $hashes = [];
        foreach (self::TABLES as [$table, $expected, $columns]) {
            if ($destination->table($table)->count() !== $expected) {
                throw new DomainException("Archive count does not reconcile: $table.");
            }
            $hash = hash_init('sha256');
            $this->hashRows($hash, $destination->table($table)->select([...$columns, ...self::DERIVED[$table]])->lazyById(500));
            $hashes[$table] = hash_final($hash);
        }
        $fingerprint = hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
        $stored = $destination->table('legacy_import_runs')->where('status', 'complete')->value('fingerprint');
        if (! is_string($stored) || ! hash_equals($stored, $fingerprint)) {
            throw new DomainException('The archive differs from its completed import fingerprint.');
        }

        return $fingerprint;
    }

    private const TABLES = [
        'dr_users' => ['legacy_users', 94, ['id', 'name', 'fname', 'mname', 'lname', 'designation', 'department', 'username', 'paleco_username', 'paleco_user_id', 'type', 'status', 'isgroup', 'datecreated']],
        'dr_documents' => ['legacy_documents', 10400, ['id', 'id_track', 'title', 'description', 'author', 'datecreated', 'status']],
        'dr_logs' => ['legacy_document_logs', 52479, ['id', 'id_track', 'sender', 'temp_department', 'receiver', 'status', 'date', 'remarks']],
    ];

    private const DERIVED = [
        'legacy_users' => [],
        'legacy_documents' => ['tracking_conflict'],
        'legacy_document_logs' => ['legacy_document_id', 'match_status'],
    ];

    public function run(bool $dryRun, ?string $expectedFingerprint, callable $progress): string
    {
        $config = DB::connection()->getConfig();

        if (! $this->isLocalDestination($config)) {
            throw new DomainException('The destination must be the local docroute_v2 MySQL or MariaDB database.');
        }

        $sourceName = 'legacy_archive_source';
        $destinationName = 'legacy_archive_destination';
        unset($config['name'], $config['url'], $config['read'], $config['write']);
        $config['options'][PDO::ATTR_PERSISTENT] = false;

        try {
            $destination = $this->connect($destinationName, $config);
            if ($destination->selectOne('SELECT DATABASE() AS db', [], false)->db !== 'docroute_v2') {
                throw new DomainException('Connected database does not match the intended destination.');
            }
            $locked = (int) $destination->selectOne("SELECT GET_LOCK('docroute_v2.legacy_archive', 0) AS acquired", [], false)->acquired === 1;
            if (! $locked) {
                throw new DomainException('Another legacy import or dry run holds the import lock.');
            }

            $source = $this->connect($sourceName, array_replace($config, ['database' => 'docrxzp_pal_db']));
            $source->unprepared('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $source->unprepared('SET SESSION TRANSACTION READ ONLY');

            return $source->transaction(fn () => $this->import($source, $destination, $dryRun, $expectedFingerprint, $progress));
        } finally {
            DB::purge($sourceName);
            DB::purge($destinationName); // Closing the dedicated session releases its advisory lock.
        }
    }

    private function connect(string $name, array $config): Connection
    {
        // Reconnecting would discard the advisory lock or the read-only session settings.
        return DB::connectUsing($name, $config)->setReconnector(static fn () => throw new LostConnectionException('Legacy import session disconnected.'));
    }

    private function isLocalDestination(array $config): bool
    {
        return in_array($config['driver'], ['mysql', 'mariadb'], true)
            && in_array($config['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
            && empty($config['unix_socket']) && empty($config['read']) && empty($config['write'])
            && $config['database'] === 'docroute_v2';
    }

    private function import(Connection $source, Connection $destination, bool $dryRun, ?string $expectedFingerprint, callable $progress): string
    {
        $counts = $this->validate($source, $destination);
        $progress('Source counts: '.json_encode($counts, JSON_THROW_ON_ERROR));

        // Source collation determines which tracking strings share a group.
        $tracks = $source->table('dr_documents')->selectRaw('id_track, COUNT(*) AS matches, MIN(id) AS document_id')->groupBy('id_track');
        $queries = [
            'dr_users' => $source->table('dr_users'),
            'dr_documents' => $source->table('dr_documents')->leftJoinSub($tracks, 'tracks', 'dr_documents.id_track', '=', 'tracks.id_track'),
            'dr_logs' => $source->table('dr_logs')->leftJoinSub($tracks, 'tracks', 'dr_logs.id_track', '=', 'tracks.id_track'),
        ];

        $sourceHashes = [];
        $exceptions = ['duplicate_tracking_documents' => 0, 'ambiguous_logs' => 0, 'orphan_logs' => 0];
        foreach ($this->batches($queries) as [$table, $rows]) {
            $sourceHashes[$table] ??= hash_init('sha256');
            $this->hashRows($sourceHashes[$table], $rows);

            foreach ($rows as $row) {
                if ((int) ($row['tracking_conflict'] ?? 0) === 1) {
                    $exceptions['duplicate_tracking_documents']++;
                }
                if (in_array($row['match_status'] ?? null, ['ambiguous', 'orphan'], true)) {
                    $exceptions[$row['match_status'].'_logs']++;
                }
            }
        }
        $hashes = array_map(hash_final(...), $sourceHashes);
        $fingerprint = hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
        $progress('Snapshot fingerprint: '.$fingerprint);
        $progress('Exceptions: '.json_encode($exceptions, JSON_THROW_ON_ERROR));

        if ($expectedFingerprint !== null && ! hash_equals($fingerprint, $expectedFingerprint)) {
            throw new DomainException('Source fingerprint differs from the requested snapshot.');
        }
        $previous = $destination->table('legacy_import_runs')->where('status', 'complete')->first();
        if ($previous !== null && ! hash_equals($previous->fingerprint, $fingerprint)) {
            throw new DomainException('Source fingerprint differs from the previously imported snapshot.');
        }

        $this->reconcile($destination, $previous !== null ? $hashes : []);
        if ($dryRun) {
            return 'Dry run passed. No rows written.';
        }
        if ($previous === null && $expectedFingerprint === null) {
            throw new DomainException('First import requires --fingerprint from a reviewed dry run.');
        }
        // A connection loss rolls back the entire archive transaction. Its audit row survives.
        $destination->table('legacy_import_runs')->where('status', 'running')
            ->update(['status' => 'interrupted', 'finished_at' => now()]);
        if ($previous !== null) {
            return 'Archive already matches the snapshot. No records imported.';
        }

        $run = $destination->table('legacy_import_runs')->insertGetId([
            'fingerprint' => $fingerprint,
            'status' => 'running',
            'counts' => json_encode(['rows' => $counts, 'exceptions' => $exceptions], JSON_THROW_ON_ERROR),
            'started_at' => now(),
        ]);

        try {
            $destination->transaction(function () use ($destination, $queries, $hashes, $run, $progress) {
                $processed = [];
                foreach ($this->batches($queries) as [$table, $rows]) {
                    $destination->table($table)->insert($rows);
                    $processed[$table] = ($processed[$table] ?? 0) + count($rows);
                    $progress("$table: ".$processed[$table]);
                }
                $this->reconcile($destination, $hashes);
                $destination->table('legacy_import_runs')->where('id', $run)
                    ->update(['status' => 'complete', 'finished_at' => now()]);
            });
        } catch (Throwable $exception) {
            $destination->table('legacy_import_runs')->where('id', $run)->where('status', 'running')
                ->update(['status' => 'failed', 'finished_at' => now()]);
            throw $exception;
        }

        return 'Archive imported and reconciled.';
    }

    private function validate(Connection $source, Connection $destination): array
    {
        $counts = [];
        $differences = [];
        foreach (self::TABLES as $from => [$to, $expected, $columns]) {
            $this->validateTable($source, $from, $from === 'dr_users' ? [...$columns, 'password'] : $columns);
            $counts[$from] = $source->table($from)->count();
            if ($counts[$from] !== $expected) {
                $differences[] = "$from expected $expected, found ".$counts[$from];
            }
        }
        if ($differences !== []) {
            throw new DomainException('Source counts changed: '.implode('; ', $differences));
        }

        foreach (self::TABLES as [$to, , $columns]) {
            $this->validateTable($destination, $to, [...$columns, ...self::DERIVED[$to]]);
        }
        $this->validateTable($destination, 'legacy_import_runs', ['id', 'fingerprint', 'status', 'counts', 'started_at', 'finished_at']);
        $documentReference = collect($destination->getSchemaBuilder()->getForeignKeys('legacy_document_logs'))
            ->firstWhere('columns', ['legacy_document_id']);
        if (($documentReference['foreign_schema'] ?? null) !== $destination->getDatabaseName()
            || ($documentReference['foreign_table'] ?? null) !== 'legacy_documents'
            || ($documentReference['foreign_columns'] ?? []) !== ['id']) {
            throw new DomainException('Unexpected archive document reference on legacy_document_logs.');
        }

        return $counts;
    }

    private function validateTable(Connection $connection, string $table, array $expected): void
    {
        $schema = $connection->getSchemaBuilder();
        $columns = collect($schema->getColumns($table))->keyBy('name');
        $primary = collect($schema->getIndexes($table))->firstWhere('primary', true);
        $metadata = collect($schema->getTables())->firstWhere('name', $table);
        if (array_diff($expected, $columns->keys()->all()) || $columns->count() !== count($expected)
            || ($primary['columns'] ?? []) !== ['id'] || strtolower($metadata['engine'] ?? '') !== 'innodb'
            || ($columns->has('id_track') && ($columns['id_track']['type'] !== 'varchar(15)' || $columns['id_track']['collation'] !== 'utf8mb4_general_ci'))
            || ($columns->has('legacy_document_id') && ! $columns['legacy_document_id']['nullable'])) {
            throw new DomainException("Unexpected or missing table structure: $table.");
        }
        foreach (array_intersect($expected, ['datecreated', 'date', 'started_at', 'finished_at']) as $column) {
            if ($columns[$column]['type'] !== 'datetime') {
                throw new DomainException("Expected a timezone-neutral DATETIME: $table.$column.");
            }
        }
    }

    private function batches(array $queries): iterable
    {
        foreach (self::TABLES as $from => [$to, , $columns]) {
            $query = (clone $queries[$from])->select(array_map(fn ($column) => "$from.$column", $columns));
            if ($from === 'dr_documents') {
                $query->selectRaw('CASE WHEN tracks.matches > 1 THEN 1 ELSE 0 END AS tracking_conflict');
            } elseif ($from === 'dr_logs') {
                $query->selectRaw("CASE WHEN tracks.matches = 1 THEN tracks.document_id END AS legacy_document_id,
                    CASE WHEN tracks.matches IS NULL THEN 'orphan' WHEN tracks.matches > 1 THEN 'ambiguous' ELSE 'matched' END AS match_status");
            }

            foreach ($query->lazyById(500, "$from.id", 'id')->chunk(500) as $chunk) {
                yield [$to, $chunk->map(fn ($row) => (array) $row)->values()->all()];
            }
        }
    }

    private function hashRows(\HashContext $hash, iterable $rows): void
    {
        foreach ($rows as $row) {
            $values = array_map(fn ($value) => $value === null ? null : (string) $value, (array) $row);
            hash_update($hash, json_encode($values, JSON_THROW_ON_ERROR)."\n");
        }
    }

    private function reconcile(Connection $destination, array $hashes): void
    {
        foreach (self::TABLES as [$table, $expected, $columns]) {
            $imported = isset($hashes[$table]);
            if ($destination->table($table)->count() !== ($imported ? $expected : 0)) {
                throw new DomainException("Destination count does not reconcile: $table.");
            }
            if (! $imported) {
                continue;
            }
            $hash = hash_init('sha256');
            $this->hashRows($hash, $destination->table($table)->select([...$columns, ...self::DERIVED[$table]])->lazyById(500));
            if (! hash_equals($hashes[$table], hash_final($hash))) {
                throw new DomainException("Destination rows do not match the snapshot: $table.");
            }
        }
    }
}

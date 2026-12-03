<?php

namespace App\Services;

use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Database\LostConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PDO;

class LegacyOperationalImporter
{
    public function run(bool $dryRun, callable $progress): void
    {
        $config = DB::connection()->getConfig();
        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)
            || ! in_array($config['host'] ?? null, ['localhost', '127.0.0.1', '::1'], true)
            || $config['database'] !== 'docroute_v2' || ! empty($config['unix_socket'])
            || ! empty($config['read']) || ! empty($config['write'])) {
            throw new DomainException('The destination must be the local docroute_v2 database.');
        }
        $name = 'legacy_operational_import';
        unset($config['name'], $config['url']);
        $config['options'][PDO::ATTR_PERSISTENT] = false;

        try {
            $db = DB::connectUsing($name, $config)->setReconnector(static fn () => throw new LostConnectionException('Integration session disconnected.'));
            if ($db->selectOne('SELECT DATABASE() AS db')->db !== 'docroute_v2') {
                throw new DomainException('Connected database differs from the intended target.');
            }
            if ((int) $db->selectOne("SELECT GET_LOCK('docroute_v2.legacy_operations', 0) AS acquired")->acquired !== 1) {
                throw new DomainException('Another integration holds the database lock.');
            }
            $db->unprepared('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            if ($dryRun) {
                $db->unprepared('SET SESSION TRANSACTION READ ONLY');
            }
            $db->transaction(fn () => $this->integrate($db, $dryRun, $progress));
        } finally {
            DB::purge($name);
        }
    }

    private function integrate(Connection $db, bool $dryRun, callable $progress): void
    {
        $fingerprint = app(LegacyArchiveImporter::class)->verifyArchive($db);
        $progress('Verified archive fingerprint: '.$fingerprint);
        $routing = app(LegacyRoutingEvidence::class);
        $departments = $db->table('departments')->pluck('id', 'code');
        $users = $db->table('legacy_identity_mappings')->pluck('user_id', 'legacy_user_id')->all();
        $existingUsers = $users;
        foreach ($db->table('legacy_users')->orderBy('id')->get() as $legacy) {
            if (! isset($departments[$legacy->department])) {
                throw new DomainException('A legacy department code is missing from the destination.');
            }
            if (isset($users[$legacy->id])) {
                continue;
            }
            $email = 'legacy-user-'.$legacy->id.'@docroute.invalid';
            if ($db->table('users')->where('email', $email)->exists()) {
                throw new DomainException('Reserved historical account email is already in use.');
            }
            $users[$legacy->id] = $dryRun ? null : $db->table('users')->insertGetId([
                'name' => trim($legacy->name) ?: trim("$legacy->fname $legacy->mname $legacy->lname"),
                'first_name' => $legacy->fname,
                'last_name' => $legacy->lname,
                'middle_initial' => mb_substr(trim($legacy->mname), 0, 1) ?: null,
                'email' => $email,
                'password' => Hash::make(Str::random(64)),
                'department_id' => $departments[$legacy->department],
                'designation' => $legacy->designation,
                'role' => 'employee',
                'is_active' => false,
                'created_at' => $legacy->datecreated ? LegacyRoutingEvidence::utc($legacy->datecreated) : null,
            ]);
            if (! $dryRun) {
                $db->table('legacy_identity_mappings')->insert([
                    'legacy_user_id' => $legacy->id, 'user_id' => $users[$legacy->id],
                    'state' => $legacy->isgroup ? 'group' : 'unverified',
                ]);
            }
        }

        $new = 0;
        $trackingKeys = [];
        $counts = ['review' => 0, 'closed' => 0, 'continued' => 0];
        foreach ($db->table('legacy_documents')->lazyById(500)->chunk(500) as $batch) {
            $ids = $batch->pluck('id');
            $previous = $db->table('documents')->whereIn('legacy_document_id', $ids)->get()->keyBy('legacy_document_id');
            $logs = $db->table('legacy_document_logs')->whereIn('legacy_document_id', $ids)
                ->orderBy('date')->orderBy('id')->get()->groupBy('legacy_document_id');
            $rows = [];
            foreach ($batch as $source) {
                if (! array_key_exists($source->author, $users)) {
                    throw new DomainException('A document author has no legacy identity.');
                }
                $tracking = $source->tracking_conflict ? $source->id_track.'-L'.$source->id : $source->id_track;
                $key = strtolower(rtrim($tracking));
                if (isset($trackingKeys[$key])) {
                    throw new DomainException('Operational tracking aliases are not unique across the snapshot.');
                }
                $trackingKeys[$key] = true;
                if (isset($previous[$source->id])) {
                    $current = $previous[$source->id];
                    if ($current->created_by != $users[$source->author] || $current->tracking_number !== $tracking
                        || $current->original_tracking_number !== $source->id_track || ! isset($counts[$current->legacy_state])) {
                        throw new DomainException('An existing operational mapping differs from the archive crosswalk.');
                    }
                    $counts[$current->legacy_state]++;

                    continue;
                }
                $history = $logs->get($source->id, collect());
                $state = $routing->state($source, $history);
                $counts[$state]++;
                $new++;
                $rows[] = [
                    'tracking_number' => $tracking,
                    'original_tracking_number' => $source->id_track,
                    'legacy_document_id' => $source->id,
                    'legacy_state' => $state,
                    'title' => $source->title,
                    'description' => $source->description,
                    'created_by' => $users[$source->author],
                    'created_at' => LegacyRoutingEvidence::utc($source->datecreated),
                    'updated_at' => LegacyRoutingEvidence::utc(max($source->datecreated, $history->last()->date ?? $source->datecreated)),
                ];
            }
            $aliases = array_column($rows, 'tracking_number');
            if ($aliases && $db->table('documents')->whereIn('tracking_number', $aliases)->exists()) {
                throw new DomainException('An operational tracking number conflicts with an existing record.');
            }
            if (! $dryRun && $rows !== []) {
                $db->table('documents')->insert($rows);
            }
            $progress('Documents reconciled: '.array_sum($counts));
        }
        if (count($users) !== 94 || array_sum($counts) !== 10400) {
            throw new DomainException('Operational totals did not reconcile.');
        }
        if (! $dryRun && ($new || count($existingUsers) !== count($users))) {
            if ($db->table('legacy_identity_mappings')->count() !== 94
                || $db->table('documents')->whereNotNull('legacy_document_id')->count() !== 10400) {
                throw new DomainException('Destination mapping counts did not reconcile.');
            }
            LegacyMigrationReview::audit($db, null, 'legacy.integrated', null, [
                'fingerprint' => $fingerprint, 'documents' => $counts, 'identities' => count($users),
            ]);
        }
        $progress(($dryRun ? 'Dry run' : 'Integration').' reconciled: '.json_encode($counts, JSON_THROW_ON_ERROR)."; new documents: $new");
    }
}

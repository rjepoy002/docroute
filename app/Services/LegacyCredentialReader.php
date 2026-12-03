<?php

namespace App\Services;

use Illuminate\Database\LostConnectionException;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class LegacyCredentialReader
{
    public function bcryptFor(int $legacyId, string $archiveUsername): ?string
    {
        $username = config('legacy-auth.username');
        if (! is_string($username) || $username === '' || strtolower($username) === 'root'
            || ! filled(config('legacy-auth.password'))) {
            return null;
        }

        $name = 'legacy_credential_reader';
        try {
            $db = DB::connectUsing($name, [
                'driver' => 'mysql', 'host' => config('legacy-auth.host'), 'port' => config('legacy-auth.port'),
                'database' => 'docrxzp_pal_db', 'username' => $username, 'password' => config('legacy-auth.password'),
                'charset' => 'utf8mb4', 'collation' => 'utf8mb4_general_ci',
                'options' => [PDO::ATTR_PERSISTENT => false, PDO::ATTR_TIMEOUT => 3],
            ])->setReconnector(static fn () => throw new LostConnectionException('Credential reader disconnected.'));
            $db->unprepared('SET SESSION TRANSACTION READ ONLY');

            return $db->transaction(function () use ($db, $legacyId, $archiveUsername) {
                $matches = $db->table('dr_users')->whereRaw('LOWER(TRIM(username)) = ?', [mb_strtolower(trim($archiveUsername))])
                    ->limit(2)->get(['id', 'username', 'status', 'isgroup', 'password']);
                $row = $matches->count() === 1 ? $matches->first() : null;
                if (! $row || (int) $row->id !== $legacyId || $row->username !== $archiveUsername || (int) $row->isgroup !== 0
                    || ! LegacyAuthentication::eligibleStatus($row->status)) {
                    return null;
                }

                return password_get_info($row->password)['algoName'] === 'bcrypt' ? $row->password : null;
            });
        } catch (Throwable) {
            return null;
        } finally {
            DB::purge($name);
        }
    }
}

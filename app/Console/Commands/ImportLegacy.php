<?php

namespace App\Console\Commands;

use App\Services\LegacyArchiveImporter;
use Illuminate\Console\Command;
use Throwable;

class ImportLegacy extends Command
{
    protected $signature = 'docroute:import-legacy
        {--dry-run : Validate the snapshot without writing}
        {--fingerprint= : Snapshot fingerprint from a reviewed dry run (required on first import)}';

    protected $description = 'Import the historical DocRoute archive into the local v2 database';

    public function handle(LegacyArchiveImporter $importer): int
    {
        try {
            $result = $importer->run(
                $this->option('dry-run'),
                $this->option('fingerprint'),
                fn (string $message) => $this->line($message),
            );
            $this->info($result);

            return self::SUCCESS;
        } catch (\DomainException $exception) {
            $this->error($exception->getMessage());
        } catch (Throwable $exception) {
            $this->error('Legacy import failed. Database details are suppressed. Error class: '.class_basename($exception));
        }

        return self::FAILURE;
    }
}

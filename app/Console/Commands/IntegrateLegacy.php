<?php

namespace App\Console\Commands;

use App\Services\LegacyOperationalImporter;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

class IntegrateLegacy extends Command
{
    protected $signature = 'docroute:integrate-legacy {--dry-run : Validate and plan without writing}';

    protected $description = 'Integrate the immutable legacy archive into operational documents';

    public function handle(LegacyOperationalImporter $importer): int
    {
        try {
            $importer->run($this->option('dry-run'), fn (string $message) => $this->line($message));

            return self::SUCCESS;
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());
        } catch (Throwable $exception) {
            $this->error('Operational integration failed. Details suppressed. Error class: '.class_basename($exception));
        }

        return self::FAILURE;
    }
}

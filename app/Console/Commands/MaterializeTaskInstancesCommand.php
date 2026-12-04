<?php

namespace App\Console\Commands;

use App\Models\TaskDefinition;
use App\Services\Tasks\TaskMaterializer;
use Illuminate\Console\Command;

/**
 * Daily cron entrypoint: materialize dc_task_instance for active definitions.
 * Stub-friendly — safe to schedule before digest polish lands.
 */
class MaterializeTaskInstancesCommand extends Command
{
    protected $signature = 'dc:materialize-tasks
                            {--dry-run : Show how many definitions would be processed without writing}';

    protected $description = 'Materialize open task instances from active definitions (fixed calendar)';

    public function handle(TaskMaterializer $materializer): int
    {
        if ($this->option('dry-run')) {
            $count = TaskDefinition::query()->where('is_active', true)->count();
            $this->info("Dry run: {$count} active definition(s) would be materialized.");

            return self::SUCCESS;
        }

        $created = $materializer->materializeAll();
        $this->info("Materialized {$created} new task instance(s).");

        return self::SUCCESS;
    }
}

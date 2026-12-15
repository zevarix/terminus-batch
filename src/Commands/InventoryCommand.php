<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch\Commands;

use Pantheon\Terminus\Commands\TerminusCommand;
use Zevarix\TerminusBatch\Inventory;
use Zevarix\TerminusBatch\Report;

final class InventoryCommand extends TerminusCommand
{
    /**
     * List Drupal modules and themes across selected Pantheon environments.
     *
     * @command batch:inventory
     * @param array $targets One or more site.env targets, or site names with --env.
     * @param array $options Command options.
     * @option stdin Read targets from standard input, one per line.
     * @option env Environment for bare site names, including a Multidev name.
     * @option module Filter by exact module machine name, or a comma-separated list.
     * @option type Filter by extension type (all, module, theme).
     * @option status Filter by status (all, enabled, disabled).
     * @option jobs Maximum simultaneous queries (1 to 8).
     * @option timeout Maximum seconds per target (1 to 600).
     * @option format Output format (table, json, csv).
     * @usage example-one.test example-two.dev --module=webform Compare a module across environments.
     * @usage --stdin --env=test --format=json Read site names from standard input.
     */
    public function inventory(array $targets, array $options = [
        'stdin' => false,
        'env' => '',
        'module' => '',
        'type' => 'all',
        'status' => 'all',
        'jobs' => 1,
        'timeout' => 120,
        'format' => 'table',
    ]): int {
        try {
            $inventory = new Inventory($options);
            $targets = $inventory->targets($targets);
        } catch (\InvalidArgumentException $error) {
            $this->log()->error($error->getMessage());
            return 2;
        }

        $rows = $inventory->run($targets);
        Report::write($this->output(), $rows, $options['format']);
        return in_array('error', array_column($rows, 'result'), true) ? 1 : 0;
    }
}

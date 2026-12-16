<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch\Commands;

use InvalidArgumentException;
use Pantheon\Terminus\Commands\TerminusCommand;
use Zevarix\TerminusBatch\BatchRunner;
use Zevarix\TerminusBatch\Inventory;
use Zevarix\TerminusBatch\Query;
use Zevarix\TerminusBatch\Report;
use Zevarix\TerminusBatch\Targets;

/** @phpstan-import-type Options from BatchRunner */
final class BatchCommand extends TerminusCommand
{
    private const COMMON = [
        'stdin' => false,
        'org' => '',
        'tag' => '',
        'env' => '',
        'dry-run' => false,
        'jobs' => 1,
        'timeout' => 120,
        'progress' => false,
        'format' => 'table',
    ];
    private const SUMMARY = self::COMMON + ['summary' => false];
    private const INVENTORY = self::SUMMARY + [
        'module' => '',
        'theme' => '',
        'project' => '',
        'type' => 'all',
        'status' => 'all',
        'no-core' => false,
    ];

    /**
     * Compare Drupal modules and themes across selected Pantheon environments.
     *
     * @command batch:inventory
     * @param array $targets One or more site.env targets, or site names with --env.
     * @param array $options Command options.
     * @phpstan-param list<string> $targets
     * @phpstan-param Options $options
     * @option stdin Read targets from standard input, one per line.
     * @option org Select sites by organization name, label or ID. Requires --env.
     * @option tag Limit --org to sites with this tag.
     * @option env Environment for bare site names, including a Multidev name.
     * @option dry-run Show selected targets without running Drush.
     * @option jobs Maximum simultaneous queries (1 to 8).
     * @option timeout Maximum seconds per query (1 to 600).
     * @option progress Print progress to stderr, including when redirected.
     * @option format Output format (table, json, csv).
     * @option module Filter by comma-separated module machine names.
     * @option theme Filter by comma-separated theme machine names.
     * @option project Include extensions with these comma-separated Drush project names.
     * @option type Filter by extension type (all, module, theme).
     * @option status Filter by status (all, enabled, disabled).
     * @option no-core Exclude modules and themes under Drupal core.
     * @option summary Group extension counts by version and show totals.
     * @usage --org=example --tag=portfolio --env=test --module=webform --summary Compare versions.
     */
    public function inventory(array $targets, array $options = self::INVENTORY): int
    {
        return $this->executeReport(Query::Inventory, $targets, $options);
    }

    /**
     * Report Drupal, PHP, Drush, database connection and bootstrap status.
     *
     * @command batch:status
     * @param array $targets One or more site.env targets, or site names with --env.
     * @param array $options Command options.
     * @phpstan-param list<string> $targets
     * @phpstan-param Options $options
     * @option stdin Read targets from standard input, one per line.
     * @option org Select sites by organization name, label or ID. Requires --env.
     * @option tag Limit --org to sites with this tag.
     * @option env Environment for bare site names, including a Multidev name.
     * @option dry-run Show selected targets without running Drush.
     * @option jobs Maximum simultaneous queries (1 to 8).
     * @option timeout Maximum seconds per query (1 to 600).
     * @option progress Print progress to stderr, including when redirected.
     * @option format Output format (table, json, csv).
     * @usage example-one.dev example-two.test Compare site runtimes.
     */
    public function status(array $targets, array $options = self::COMMON): int
    {
        return $this->executeReport(Query::Status, $targets, $options);
    }

    /**
     * Show differences between active configuration and the sync directory.
     *
     * @command batch:config
     * @param array $targets One or more site.env targets, or site names with --env.
     * @param array $options Command options.
     * @phpstan-param list<string> $targets
     * @phpstan-param Options $options
     * @option stdin Read targets from standard input, one per line.
     * @option org Select sites by organization name, label or ID. Requires --env.
     * @option tag Limit --org to sites with this tag.
     * @option env Environment for bare site names, including a Multidev name.
     * @option dry-run Show selected targets without running Drush.
     * @option jobs Maximum simultaneous queries (1 to 8).
     * @option timeout Maximum seconds per query (1 to 600).
     * @option progress Print progress to stderr, including when redirected.
     * @option format Output format (table, json, csv).
     * @option summary Show counts by configuration state for each target.
     * @usage example-one.test --summary Count configuration differences.
     */
    public function config(array $targets, array $options = self::SUMMARY): int
    {
        return $this->executeReport(Query::Config, $targets, $options);
    }

    /**
     * List pending Drupal database updates and post-updates without applying them.
     *
     * @command batch:updates
     * @param array $targets One or more site.env targets, or site names with --env.
     * @param array $options Command options.
     * @phpstan-param list<string> $targets
     * @phpstan-param Options $options
     * @option stdin Read targets from standard input, one per line.
     * @option org Select sites by organization name, label or ID. Requires --env.
     * @option tag Limit --org to sites with this tag.
     * @option env Environment for bare site names, including a Multidev name.
     * @option dry-run Show selected targets without running Drush.
     * @option jobs Maximum simultaneous queries (1 to 8).
     * @option timeout Maximum seconds per query (1 to 600).
     * @option progress Print progress to stderr, including when redirected.
     * @option format Output format (table, json, csv).
     * @option summary Show the pending update count for each target.
     * @usage example-one.test --format=json List pending hooks.
     */
    public function updates(array $targets, array $options = self::SUMMARY): int
    {
        return $this->executeReport(Query::Updates, $targets, $options);
    }

    /**
     * @param list<string> $targets
     * @param Options $options
     */
    private function executeReport(Query $query, array $targets, array $options): int
    {
        try {
            foreach (array_keys($options) as $key) {
                if (
                    $this->input()->hasParameterOption("--$key")
                    && in_array($this->input()->getOption($key), [null, ''], true)
                ) {
                    throw new InvalidArgumentException("Provide a value for --$key.");
                }
            }
            $runner = new BatchRunner($options);
            $inventory = $query === Query::Inventory ? new Inventory($options) : null;
            $targets = Targets::resolve($targets, $options);
        } catch (InvalidArgumentException $error) {
            $this->log()->error($error->getMessage());
            return 2;
        } catch (\RuntimeException $error) {
            $this->log()->error($error->getMessage());
            return 1;
        }

        if ($options['dry-run']) {
            $rows = [];
            foreach ($targets as $target) {
                [$site, $env] = explode('.', $target);
                $rows[] = ['site' => $site, 'env' => $env, 'command' => $query->value];
            }
            Report::write($this->output(), $rows, $options['format']);
            return 0;
        }

        $rows = $runner->run($targets, $query, $inventory, !$this->output()->isQuiet());
        $failed = in_array('error', array_column($rows, 'result'), true);
        if ($inventory && ($options['summary'] ?? false)) {
            $rows = Inventory::summary($rows, count($targets));
        }
        Report::write($this->output(), $rows, $options['format']);
        return $failed ? 1 : 0;
    }
}

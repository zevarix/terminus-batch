<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class BatchRunner
{
    public function __construct(private readonly array $options)
    {
        if (!in_array($options['format'], ['table', 'json', 'csv'], true)) {
            throw new InvalidArgumentException('Use --format with table, json or csv.');
        }
        foreach (['jobs' => 8, 'timeout' => 600] as $key => $max) {
            if (!preg_match('/\A[1-9][0-9]*\z/', (string) $options[$key]) || $options[$key] > $max) {
                throw new InvalidArgumentException("Use an integer from 1 to $max for --$key.");
            }
        }
    }

    /** Limit parallelism while preserving input order in the final report. */
    public function run(array $targets, Query $query, ?Inventory $inventory, bool $verbose): array
    {
        $jobs = (int) $this->options['jobs'];
        $timeout = (int) $this->options['timeout'];
        $total = count($targets);
        $summary = $this->options['summary'] ?? false;
        $progress = $verbose && ($this->options['progress'] || ($total > 1 && stream_isatty(STDERR)));
        $arguments = $query->arguments($this->options['no-core'] ?? false);
        $active = [];
        $results = [];
        $next = 0;
        while ($next < $total || $active) {
            while ($next < $total && count($active) < $jobs) {
                $target = $targets[$next++];
                $process = new Process([
                    'terminus', '--no-interaction', '--no-ansi', 'remote:drush', $target, '--', ...$arguments,
                ]);
                $process->setTimeout($timeout);
                try {
                    $process->start();
                    $active[$target] = $process;
                } catch (\RuntimeException) {
                    $results[$target] = self::error('Could not start Terminus');
                    if ($progress) {
                        self::progress(count($results), $total, $target, 'error');
                    }
                }
            }
            foreach ($active as $target => $process) {
                try {
                    $process->checkTimeout();
                    if ($process->isRunning()) {
                        continue;
                    }
                    $results[$target] = $process->isSuccessful()
                        ? $query->read($process->getOutput(), $process->getErrorOutput(), $summary, $inventory)
                        : self::error('Terminus exit ' . $process->getExitCode());
                } catch (ProcessTimedOutException) {
                    $results[$target] = self::error('Timed out');
                } catch (\JsonException | \UnexpectedValueException) {
                    $results[$target] = self::error('Invalid Drush response');
                } catch (\RuntimeException) {
                    $results[$target] = self::error('Process failed');
                }
                unset($active[$target]);
                if ($progress) {
                    self::progress(count($results), $total, $target, $results[$target][0]['result']);
                }
            }
            if ($active && ($next === $total || count($active) >= $jobs)) {
                usleep(25000);
            }
        }

        $empty = array_fill_keys($query->columns($summary), '');
        $rows = [];
        foreach ($targets as $target) {
            [$site, $env] = explode('.', $target);
            foreach ($results[$target] as $row) {
                $rows[] = compact('site', 'env') + array_replace($empty, $row);
            }
        }
        return $rows;
    }

    private static function error(string $detail): array
    {
        return [['result' => 'error', 'detail' => $detail]];
    }

    private static function progress(int $completed, int $total, string $target, string $result): void
    {
        $state = $result === 'error' ? 'failed' : 'done';
        fwrite(STDERR, "[$completed/$total] $target $state\n");
    }
}

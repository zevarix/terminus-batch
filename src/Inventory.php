<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class Inventory
{
    private array $modules = [];

    public function __construct(private readonly array $options)
    {
        foreach (['format' => ['table', 'json', 'csv'], 'type' => ['all', 'module', 'theme'],
            'status' => ['all', 'enabled', 'disabled']] as $key => $choices) {
            if (!in_array($options[$key], $choices, true)) {
                throw new InvalidArgumentException("Use --$key with one of " . implode(', ', $choices) . '.');
            }
        }
        foreach (['jobs' => 8, 'timeout' => 600] as $key => $max) {
            if (!preg_match('/\A[1-9][0-9]*\z/', (string) $options[$key]) || $options[$key] > $max) {
                throw new InvalidArgumentException("Use an integer from 1 to $max for --$key.");
            }
        }
        if ($options['module'] !== '') {
            if ($options['type'] === 'theme') {
                throw new InvalidArgumentException('Cannot combine --module with --type=theme.');
            }
            $this->modules = array_unique(explode(',', (string) $options['module']));
            foreach ($this->modules as $module) {
                if (!preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $module)) {
                    throw new InvalidArgumentException('Use comma-separated module machine names with --module.');
                }
            }
        }
    }

    /** Validate the whole selection before starting any child processes. */
    public function targets(array $targets): array
    {
        if ($this->options['stdin']) {
            if ($targets) {
                throw new InvalidArgumentException('Choose positional targets or --stdin.');
            }
            while (($line = fgets(STDIN)) !== false) {
                if (trim($line) !== '') {
                    $targets[] = trim($line);
                }
            }
        }
        if (!$targets) {
            throw new InvalidArgumentException('Provide at least one site.env target or use --stdin.');
        }
        $env = $this->options['env'];
        $unique = [];
        foreach ($targets as $target) {
            if ($env !== '') {
                $target .= '.' . $env;
            }
            if (!preg_match('/\A[a-z0-9][a-z0-9-]*\.[a-z0-9][a-z0-9-]*\z/', $target)) {
                throw new InvalidArgumentException('Use site.env targets or bare site names with --env.');
            }
            $unique[$target] = true;
        }
        return array_keys($unique);
    }

    /** Keep at most --jobs children active and return results in input order. */
    public function run(array $targets): array
    {
        $next = 0;
        $active = [];
        $results = [];
        while ($next < count($targets) || $active) {
            while ($next < count($targets) && count($active) < $this->options['jobs']) {
                $target = $targets[$next++];
                $process = new Process([
                    'terminus', '--no-interaction', '--no-ansi', 'remote:drush', $target, '--',
                    'pm:list', '--fields=name,type,status,version,project', '--format=json',
                ]);
                $process->setTimeout((int) $this->options['timeout']);
                try {
                    $process->start();
                    $active[$target] = $process;
                } catch (\RuntimeException) {
                    $results[$target] = [['result' => 'error', 'detail' => 'Could not start Terminus']];
                }
            }
            foreach ($active as $target => $process) {
                try {
                    $process->checkTimeout();
                    if ($process->isRunning()) {
                        continue;
                    }
                    if (!$process->isSuccessful()) {
                        $results[$target] = [[
                            'result' => 'error',
                            'detail' => 'Terminus exit ' . $process->getExitCode(),
                        ]];
                    } else {
                        $results[$target] = $this->extensions($process->getOutput());
                    }
                } catch (ProcessTimedOutException) {
                    $results[$target] = [['result' => 'error', 'detail' => 'Timed out']];
                } catch (\JsonException | \UnexpectedValueException) {
                    $results[$target] = [['result' => 'error', 'detail' => 'Invalid Drush response']];
                } catch (\RuntimeException) {
                    $results[$target] = [['result' => 'error', 'detail' => 'Process failed']];
                }
                unset($active[$target]);
            }
            if ($active && ($next === count($targets) || count($active) >= $this->options['jobs'])) {
                usleep(25000);
            }
        }

        $rows = [];
        foreach ($targets as $target) {
            [$site, $env] = explode('.', $target);
            foreach ($results[$target] as $row) {
                $rows[] = compact('site', 'env') + $row;
            }
        }
        return $rows;
    }

    /** A missing module is meaningful only after validating the full response. */
    private function extensions(string $output): array
    {
        $extensions = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($extensions) || !$extensions) {
            throw new \UnexpectedValueException();
        }
        $found = [];
        foreach ($extensions as $extension) {
            if (
                !is_array($extension)
                || !is_string($extension['name'] ?? null)
                || !preg_match('/\A[a-zA-Z0-9_-]+\z/', $extension['name'])
                || !in_array($extension['type'] ?? null, ['module', 'theme'], true)
                || !is_string($extension['status'] ?? null)
                || !in_array(strtolower($extension['status']), ['enabled', 'disabled'], true)
                || !is_scalar($extension['version'] ?? '')
                || !is_scalar($extension['project'] ?? '')
            ) {
                throw new \UnexpectedValueException();
            }
            $type = $extension['type'];
            $name = $extension['name'];
            $status = strtolower($extension['status']);
            $version = (string) ($extension['version'] ?? '');
            $project = (string) ($extension['project'] ?? '');
            $found["$type/$name"] = compact('type', 'name', 'status', 'version', 'project');
        }

        $rows = [];
        $status = $this->options['status'];
        if ($this->modules) {
            foreach ($this->modules as $name) {
                $extension = $found["module/$name"] ?? null;
                if (!$extension) {
                    $rows[] = ['type' => 'module', 'name' => $name, 'result' => 'missing'];
                } elseif ($status !== 'all' && $status !== $extension['status']) {
                    $rows[] = ['type' => 'module', 'name' => $name, 'result' => 'no_match'];
                } else {
                    $rows[] = $extension + ['result' => 'ok'];
                }
            }
            return $rows;
        }

        ksort($found);
        foreach ($found as $extension) {
            if (
                ($this->options['type'] === 'all' || $this->options['type'] === $extension['type'])
                && ($status === 'all' || $status === $extension['status'])
            ) {
                $rows[] = $extension + ['result' => 'ok'];
            }
        }
        return $rows ?: [['result' => 'no_match']];
    }
}

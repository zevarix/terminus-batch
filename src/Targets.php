<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;

/** @phpstan-import-type Options from BatchRunner */
final class Targets
{
    /**
     * Validate the entire selection before issuing any Drush queries.
     *
     * @param list<string> $targets
     * @param Options $options
     * @return non-empty-list<string>
     */
    public static function resolve(array $targets, array $options): array
    {
        $env = $options['env'];
        $org = $options['org'];
        $tag = $options['tag'];
        if ($env !== '' && !preg_match('/\A[a-z0-9][a-z0-9-]*\z/', $env)) {
            throw new InvalidArgumentException('Use an environment name with --env.');
        }
        $sources = [(bool) $targets, $options['stdin'], $org !== ''];
        if (count(array_filter($sources)) !== 1) {
            throw new InvalidArgumentException('Choose one target source from positional arguments, --stdin or --org.');
        }
        if ($tag !== '' && $org === '') {
            throw new InvalidArgumentException('Use --tag with --org.');
        }
        if ($org !== '') {
            if ($env === '') {
                throw new InvalidArgumentException('Specify --env when using --org.');
            }
            foreach ([$org, $tag] as $value) {
                if (trim($value) !== $value || str_starts_with($value, '-') || preg_match('/[\x00-\x1f]/', $value)) {
                    throw new InvalidArgumentException('Invalid organization or tag.');
                }
            }
            $targets = self::organization($org, $tag, (int) $options['timeout']);
        } elseif ($options['stdin']) {
            while (($line = fgets(STDIN)) !== false) {
                if (trim($line) !== '') {
                    $targets[] = trim($line);
                }
            }
        }
        if (!$targets) {
            throw new InvalidArgumentException('No sites selected.');
        }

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

    /** @return list<string> */
    private static function organization(string $org, string $tag, int $timeout): array
    {
        $args = ['terminus', '--no-interaction', '--no-ansi', 'org:site:list', $org, '--fields=name', '--format=json'];
        if ($tag !== '') {
            $args[] = '--tag=' . $tag;
        }
        try {
            $process = new Process($args);
            $process->setTimeout($timeout)->mustRun();
            $rows = json_decode($process->getOutput(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\RuntimeException | \JsonException) {
            throw new RuntimeException('Organization lookup failed. Check terminus org:site:list and authentication.');
        }
        if (!is_array($rows)) {
            throw new RuntimeException('Invalid organization site list.');
        }
        $sites = [];
        foreach ($rows as $row) {
            if (!is_string($row['name'] ?? null) || !preg_match('/\A[a-z0-9][a-z0-9-]*\z/', $row['name'])) {
                throw new RuntimeException('Invalid site name in organization list.');
            }
            $sites[] = $row['name'];
        }
        return $sites;
    }
}

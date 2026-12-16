<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use InvalidArgumentException;
use UnexpectedValueException;

/** @phpstan-import-type Options from BatchRunner */
final class Inventory
{
    /** @var list<string> */
    private array $names = [];
    private string $filter = '';

    /** @param Options $options */
    public function __construct(private readonly array $options)
    {
        if (!in_array($options['type'] ?? null, ['all', 'module', 'theme'], true)) {
            throw new InvalidArgumentException('Use --type with all, module or theme.');
        }
        if (!in_array($options['status'] ?? null, ['all', 'enabled', 'disabled'], true)) {
            throw new InvalidArgumentException('Use --status with all, enabled or disabled.');
        }
        foreach (['module', 'theme', 'project'] as $key) {
            if (($options[$key] ?? '') === '') {
                continue;
            }
            if ($this->filter !== '') {
                throw new InvalidArgumentException('Choose one of --module, --theme or --project.');
            }
            if ($key !== 'project' && !in_array($options['type'], ['all', $key], true)) {
                throw new InvalidArgumentException("Incompatible --type and --$key.");
            }
            $this->filter = $key;
            $this->names = array_values(array_unique(explode(',', $options[$key])));
            foreach ($this->names as $name) {
                if (!preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_-]*\z/', $name)) {
                    throw new InvalidArgumentException("Use comma-separated machine names with --$key.");
                }
            }
        }
    }

    /**
     * Validate every extension before deciding whether a name is missing.
     *
     * @param array<array-key, mixed> $extensions
     * @return non-empty-list<array<string, string>>
     */
    public function extensions(array $extensions): array
    {
        if (!$extensions) {
            throw new UnexpectedValueException();
        }
        $found = [];
        $excluded = [];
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
                throw new UnexpectedValueException();
            }
            $type = $extension['type'];
            $name = $extension['name'];
            $status = strtolower($extension['status']);
            $version = (string) ($extension['version'] ?? '');
            $project = (string) ($extension['project'] ?? '');
            $key = "$type/$name";
            if (isset($found[$key]) || isset($excluded[$key])) {
                throw new UnexpectedValueException();
            }
            if ($this->options['no-core'] ?? false) {
                $path = $extension['path'] ?? null;
                if (!is_string($path) || $path === '' || str_starts_with($path, '/')) {
                    throw new UnexpectedValueException();
                }
                if (str_starts_with($path, 'core/')) {
                    $excluded[$key] = true;
                    continue;
                }
            }
            $found[$key] = compact('type', 'name', 'status', 'version', 'project') + ['result' => 'ok'];
        }

        ksort($found);
        $rows = [];
        $type = $this->options['type'] ?? 'all';
        $status = $this->options['status'] ?? 'all';
        $matches = static fn(array $row): bool =>
            ($type === 'all' || $type === $row['type']) && ($status === 'all' || $status === $row['status']);

        if (!$this->names) {
            return array_values(array_filter($found, $matches)) ?: [['result' => 'no_match']];
        }
        foreach ($this->names as $name) {
            if ($this->filter === 'project') {
                $candidates = array_filter($found, static fn(array $row): bool => $row['project'] === $name);
                $fallback = ['project' => $name, 'result' => 'no_match'];
            } else {
                $key = $this->filter . '/' . $name;
                $candidates = isset($found[$key]) ? [$found[$key]] : [];
                $fallback = [
                    'type' => $this->filter,
                    'name' => $name,
                    'result' => ($candidates || isset($excluded[$key])) ? 'no_match' : 'missing',
                ];
            }
            $selected = array_values(array_filter($candidates, $matches));
            array_push($rows, ...($selected ?: [$fallback]));
        }
        return $rows;
    }

    /**
     * Count extensions by version. Targets in the total row count distinct environments.
     *
     * @param list<array<string, string|int>> $rows
     * @return non-empty-list<array<string, string|int>>
     */
    public static function summary(array $rows, int $targets): array
    {
        $empty = ['enabled' => 0, 'disabled' => 0, 'missing' => 0, 'no_match' => 0, 'errors' => 0];
        $counts = $empty;
        $groups = [];
        $failures = [];
        foreach ($rows as $row) {
            if ($row['result'] === 'error') {
                $counts['errors']++;
                $failures[] = $row['site'] . '.' . $row['env'] . ' (' . $row['detail'] . ')';
                continue;
            }
            $type = $row['type'] ?: ($row['project'] !== '' ? 'project' : '');
            $name = $row['name'] ?: $row['project'];
            $version = $row['version'];
            $key = json_encode([$type, $name, $version], JSON_THROW_ON_ERROR);
            $groups[$key] ??= compact('type', 'name', 'version') + $empty + ['targets' => 0, 'detail' => ''];
            $category = $row['result'] === 'ok' ? $row['status'] : $row['result'];
            if (!in_array($category, ['enabled', 'disabled', 'missing', 'no_match'], true)) {
                throw new UnexpectedValueException('Unknown inventory result.');
            }
            $groups[$key][$category]++;
            $groups[$key]['targets']++;
            $counts[$category]++;
        }
        ksort($groups, SORT_NATURAL);
        $groups[] = ['type' => 'total', 'name' => '', 'version' => ''] + $counts
            + ['targets' => $targets, 'detail' => implode(', ', $failures)];
        return array_values($groups);
    }
}

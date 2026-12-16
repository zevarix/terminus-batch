<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use UnexpectedValueException;

/** The complete list of Drush operations that batch reports can run. */
enum Query: string
{
    case Inventory = 'pm:list';
    case Status = 'core:status';
    case Config = 'config:status';
    case Updates = 'updatedb:status';

    /** @return non-empty-list<string> */
    private function fields(): array
    {
        return match ($this) {
            self::Inventory => ['name', 'type', 'status', 'version', 'project'],
            self::Status => [
                'drupal-version', 'php-version', 'drush-version', 'bootstrap', 'db-status', 'theme', 'admin-theme',
            ],
            self::Config => ['name', 'state'],
            self::Updates => ['module', 'update_id', 'type', 'description'],
        };
    }

    /** @return non-empty-list<string> */
    public function arguments(bool $noCore): array
    {
        $fields = $this->fields();
        if ($this === self::Inventory && $noCore) {
            // Drush 13's native --no-core filter can retain core themes.
            $fields[] = 'path';
        }
        return [$this->value, '--fields=' . implode(',', $fields), '--format=json'];
    }

    /** @return non-empty-list<string> */
    public function columns(bool $summary): array
    {
        $columns = match ($this) {
            self::Inventory => ['type', 'name', 'status', 'version', 'project'],
            self::Config => $summary ? ['different', 'db_only', 'sync_only', 'count'] : $this->fields(),
            self::Updates => $summary ? ['count'] : $this->fields(),
            self::Status => $this->fields(),
        };
        return [...$columns, 'result', 'detail'];
    }

    /** @return non-empty-list<array<string, string|int>> */
    public function read(string $stdout, string $stderr, bool $summary, ?Inventory $inventory): array
    {
        // Drush 13 can exit successfully with a notice on stderr and no JSON.
        if ($this === self::Updates && trim($stdout) === '' && str_contains($stderr, 'No database updates required.')) {
            $stdout = '[]';
        }
        $data = json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data) || (!$data && trim($stdout) !== '[]')) {
            throw new UnexpectedValueException();
        }
        return match ($this) {
            self::Inventory => ($inventory ?? throw new \LogicException('Missing inventory filters.'))
                ->extensions($data),
            self::Status => $this->status($data),
            self::Config => $this->config($data, $summary),
            self::Updates => $this->updates($data, $summary),
        };
    }

    /**
     * @param array<array-key, mixed> $data
     * @return non-empty-list<array<string, string|int>>
     */
    private function status(array $data): array
    {
        // Only emit the requested fields, even if Drush returns additional metadata.
        $row = [];
        foreach ($this->fields() as $field) {
            if (!is_string($data[$field] ?? '')) {
                throw new UnexpectedValueException();
            }
            $row[$field] = $data[$field] ?? '';
        }
        if ($row['drupal-version'] === '' || $row['bootstrap'] !== 'Successful' || $row['db-status'] !== 'Connected') {
            return [$row + ['result' => 'error', 'detail' => 'Drupal bootstrap or database unconfirmed']];
        }
        return [$row + ['result' => 'ok']];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return non-empty-list<array<string, string|int>>
     */
    private function config(array $data, bool $summary): array
    {
        $states = ['Different' => 'different', 'Only in DB' => 'db_only', 'Only in sync dir' => 'sync_only'];
        $counts = array_fill_keys(array_values($states), 0);
        $rows = [];
        foreach ($data as $item) {
            $name = $item['name'] ?? null;
            $state = $item['state'] ?? null;
            if (!is_string($name) || $name === '' || !is_string($state) || !isset($states[$state])) {
                throw new UnexpectedValueException();
            }
            $counts[$states[$state]]++;
            $rows[] = compact('name', 'state') + ['result' => 'drift'];
        }
        if ($summary) {
            return [$counts + ['count' => count($data), 'result' => $rows ? 'drift' : 'clean']];
        }
        return $rows ?: [['result' => 'clean']];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return non-empty-list<array<string, string|int>>
     */
    private function updates(array $data, bool $summary): array
    {
        $rows = [];
        foreach ($data as $item) {
            $id = $item['update_id'] ?? null;
            if (
                !is_string($item['module'] ?? null) || $item['module'] === ''
                || (!is_int($id) && !is_string($id)) || $id === ''
                || !is_string($item['type'] ?? null) || $item['type'] === ''
                || !is_string($item['description'] ?? '')
            ) {
                throw new UnexpectedValueException();
            }
            $rows[] = [
                'module' => $item['module'],
                'update_id' => (string) $id,
                'type' => $item['type'],
                'description' => $item['description'] ?? '',
                'result' => 'pending',
            ];
        }
        if ($summary) {
            return [['count' => count($rows), 'result' => $rows ? 'pending' : 'current']];
        }
        return $rows ?: [['result' => 'current']];
    }
}

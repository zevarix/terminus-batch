<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

final class Report
{
    public static function write(OutputInterface $output, array $rows, string $format): void
    {
        $columns = array_keys($rows[0]);
        if ($format === 'json') {
            $output->writeln(json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), OutputInterface::OUTPUT_RAW);
            return;
        }
        if ($format === 'csv') {
            $stream = fopen('php://temp', 'w+');
            fputcsv($stream, $columns, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(self::csvCell(...), $row), ',', '"', '');
            }
            rewind($stream);
            $output->write(stream_get_contents($stream), false, OutputInterface::OUTPUT_RAW);
            fclose($stream);
            return;
        }

        $table = new Table($output);
        $table->setStyle('compact')->setHeaders(array_map(self::heading(...), $columns));
        foreach ($rows as $row) {
            $table->addRow(array_map(static function (string|int $value): string {
                return OutputFormatter::escape(preg_replace('/[\x00-\x1F\x7F]/', ' ', (string) $value));
            }, array_values($row)));
        }
        $table->render();
    }

    private static function heading(string $column): string
    {
        return match ($column) {
            'drupal-version' => 'Drupal',
            'php-version' => 'PHP',
            'drush-version' => 'Drush',
            'db-status' => 'Database',
            'db_only' => 'DB only',
            'update_id' => 'Update ID',
            default => ucfirst(str_replace(['_', '-'], ' ', $column)),
        };
    }

    private static function csvCell(string|int $value): string|int
    {
        // Prevent spreadsheet applications from evaluating extension metadata.
        return is_string($value) && preg_match('/^\s*[=+@-]/', $value) ? "'" . $value : $value;
    }
}

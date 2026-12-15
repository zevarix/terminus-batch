<?php

declare(strict_types=1);

namespace Zevarix\TerminusBatch;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Output\OutputInterface;

final class Report
{
    private const COLUMNS = ['site', 'env', 'type', 'name', 'status', 'version', 'project', 'result', 'detail'];

    public static function write(OutputInterface $output, array $rows, string $format): void
    {
        $empty = array_fill_keys(self::COLUMNS, '');
        foreach ($rows as $index => $row) {
            $rows[$index] = array_replace($empty, $row);
        }

        if ($format === 'json') {
            $output->writeln(json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), OutputInterface::OUTPUT_RAW);
            return;
        }
        if ($format === 'csv') {
            $stream = fopen('php://temp', 'w+');
            fputcsv($stream, self::COLUMNS, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(self::csvCell(...), $row), ',', '"', '');
            }
            rewind($stream);
            $output->write(stream_get_contents($stream), false, OutputInterface::OUTPUT_RAW);
            fclose($stream);
            return;
        }

        $table = new Table($output);
        $table->setStyle('compact')->setHeaders(array_map('ucfirst', self::COLUMNS));
        foreach ($rows as $row) {
            $table->addRow(array_map(static function (string $value): string {
                return OutputFormatter::escape(preg_replace('/[\x00-\x1F\x7F]/', ' ', $value));
            }, array_values($row)));
        }
        $table->render();
    }

    private static function csvCell(string $value): string
    {
        // Prevent spreadsheet applications from evaluating extension metadata.
        return preg_match('/^\s*[=+@-]/', $value) ? "'" . $value : $value;
    }
}

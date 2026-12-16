<?php

declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function queryCount(string $path): int
{
    $queries = file($path);
    if ($queries === false) {
        throw new RuntimeException('Cannot read the query log.');
    }
    return count($queries);
}

/** @param list<string> $args */
function run(
    array $args,
    int $exit = 0,
    string $stdin = '',
    string $command = 'inventory',
    string &$diagnostics = ''
): string {
    $cli = $_SERVER['argv'][1] ?? null;
    if (!is_string($cli) || !is_executable($cli)) {
        throw new RuntimeException('Pass the absolute path to the Terminus executable.');
    }
    $process = proc_open(
        [$cli, '--no-ansi', '--no-interaction', 'batch:' . $command, ...$args],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    if ($process === false) {
        throw new RuntimeException('Cannot start Terminus.');
    }
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $actual = proc_close($process);
    if ($stdout === false || $stderr === false) {
        throw new RuntimeException('Cannot read Terminus output.');
    }
    $diagnostics = $stderr;
    check($actual === $exit, implode(' ', $args) . " expected $exit, got $actual\n$stdout\n$stderr");
    check(!str_contains($stdout . $stderr, 'private remote diagnostic'), 'Child diagnostics leaked');
    return $stdout;
}

/**
 * @param list<string> $args
 * @return list<array<string, string|int>>
 */
function report(
    array $args,
    int $exit = 0,
    string $stdin = '',
    string $command = 'inventory',
    string &$diagnostics = ''
): array {
    $json = run([...$args, '--format=json'], $exit, $stdin, $command, $diagnostics);
    return json_decode($json, true, 32, JSON_THROW_ON_ERROR);
}

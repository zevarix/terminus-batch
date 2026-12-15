<?php

declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function run(array $args, int $exit = 0, string $stdin = ''): string
{
    global $argv;
    $process = proc_open(
        [$argv[1], '--no-ansi', '--no-interaction', 'batch:inventory', ...$args],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes
    );
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $actual = proc_close($process);
    check($actual === $exit, implode(' ', $args) . " expected $exit, got $actual\n$stdout\n$stderr");
    check(!str_contains($stdout . $stderr, 'private remote diagnostic'), 'Child diagnostics leaked');
    return $stdout;
}

function report(array $args, int $exit = 0, string $stdin = ''): array
{
    return json_decode(run([...$args, '--format=json'], $exit, $stdin), true, 32, JSON_THROW_ON_ERROR);
}

foreach ([
    [], ['--stdin'], ['one.test', 'bad'], ['one', '--env=bad.name'], ['one.test', '--env=test'],
    ['one.test', '--stdin'], ['one.test', '--jobs=0'], ['one.test', '--jobs=9'],
    ['one.test', '--timeout=-1'], ['one.test', '--module=a,,b'], ['one.test', '--type=theme', '--module=node'],
    ['one.test', '--status=unknown'], ['one.test', '--format=html'],
] as $args) {
    run($args, 2);
}
check(!file_exists(getenv('HOME') . '/queries'), 'An invalid selection made a remote call');
echo "PASS  Input validation before execution\n";

$rows = report(['slow.test', 'fast.dev', 'slow.test', '--jobs=2', '--module=webform,node,missing,node']);
check(array_column($rows, 'site') === ['slow', 'slow', 'slow', 'fast', 'fast', 'fast'], 'Unstable order');
check(count(file(getenv('HOME') . '/queries')) === 2, 'Duplicate query');
check($rows[0]['status'] === 'disabled' && $rows[0]['version'] === '6.2.0', 'Disabled module');
check($rows[1]['status'] === 'enabled' && $rows[1]['project'] === 'drupal', 'Enabled module');
check($rows[2]['result'] === 'missing' && $rows[2]['name'] === 'missing', 'Missing module');
echo "PASS  Parallel execution, ordering, deduplication and module comparison\n";

$rows = report(['--stdin', '--env=preview', '--type=theme'], 0, "site-a\r\n\nsite-b\nsite-a");
check(array_column($rows, 'site') === ['site-a', 'site-b'], 'Piped names');
check($rows[0]['env'] === 'preview' && $rows[0]['version'] === '', 'Multidev and unknown version');
$rows = report(['one.test', '--module=webform', '--status=enabled']);
check($rows[0]['result'] === 'no_match', 'Disabled module was reported as missing');
$rows = report(['one.dev', '--status=enabled', '--type=module']);
check(array_column($rows, 'name') === ['example', 'node'], 'Filtering or ordering');
echo "PASS  Piped names, type and status filters, unknown version\n";

$rows = report(['failed.test', 'good.dev', 'broken.test', 'empty.test', 'partial.test', 'timeout.test',
    '--jobs=3', '--timeout=1', '--module=node'], 1);
check(array_column($rows, 'result') === ['error', 'ok', 'error', 'error', 'error', 'error'], 'Failure handling');
check($rows[0]['detail'] === 'Terminus exit 17' && $rows[5]['detail'] === 'Timed out', 'Failure details');
echo "PASS  Partial failure, timeouts, empty and malformed Drush output\n";

$csv = run(['one.test', '--format=csv', '--module=example']);
[$header, $data] = explode("\n", trim($csv));
check($header === 'site,env,type,name,status,version,project,result,detail', 'Unexpected CSV schema');
$cells = str_getcsv($data, ',', '"', '');
check($cells[5] === "'=1+1" && $cells[6] === 'Example, Inc.', 'CSV quoting');
$table = run(['one.test']);
check(str_contains($table, 'example_theme') && str_contains($table, 'webform'), 'Table is incomplete');
echo "PASS  CSV and table output\n";

<?php

declare(strict_types=1);

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function run(array $args, int $exit = 0, string $stdin = '', string $command = 'inventory'): string
{
    global $argv, $stderr;
    $process = proc_open(
        [$argv[1], '--no-ansi', '--no-interaction', 'batch:' . $command, ...$args],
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

function report(array $args, int $exit = 0, string $stdin = '', string $command = 'inventory'): array
{
    return json_decode(run([...$args, '--format=json'], $exit, $stdin, $command), true, 32, JSON_THROW_ON_ERROR);
}

foreach ([
    [], ['--stdin'], ['one.test', 'bad'], ['one', '--env=bad.name'], ['one.test', '--env=test'],
    ['one.test', '--stdin'], ['one.test', '--jobs=0'], ['one.test', '--jobs=9'],
    ['one.test', '--timeout=-1'], ['one.test', '--module=a,,b'], ['one.test', '--type=theme', '--module=node'],
    ['--org=example'], ['--tag=x', '--env=test'], ['one', '--org=x', '--env=test'],
    ['--org=x', '--stdin', '--env=test'], ['--org=x', '--env=test', '--tag='],
    ['--org=x', '--env=bad.env'], ['--org=example', '--env=test', '--module=node', '--project=x'],
    ['one.test', '--theme=example', '--type=module'], ['one.test', '--project=a,,b'],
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

$log = getenv('HOME') . '/queries';
$before = count(file($log));
$rows = report(['--org=Example Org', '--tag=shared sites', '--env=preview', '--dry-run']);
check(array_column($rows, 'site') === ['one', 'two'] && $rows[0]['env'] === 'preview', 'Organization selection');
check($rows[0]['command'] === 'pm:list' && count(file($log)) === $before + 1, 'Dry run invoked Drush');
foreach (['config', 'status', 'updates'] as $command) {
    report(['one.test', '--dry-run'], command: $command);
}
check(count(file($log)) === $before + 1, 'Explicit dry run invoked a subprocess');
foreach (['empty' => 2, 'broken' => 1, 'failed' => 1] as $org => $exit) {
    run(["--org=$org", '--env=dev'], $exit);
}
check(count(file($log)) === $before + 4, 'An invalid site list ran Drush');
echo "PASS  Organization and tag selection, invalid lists and previews\n";

$rows = report(['--org=all-sites', '--env=test', '--module=webform', '--summary', '--progress']);
check(str_contains($stderr, '[2/2]'), 'Missing progress on stderr');
check(array_column($rows, 'version') === ['6.2.0', '6.3.0', ''], 'Version distribution');
check($rows[0]['disabled'] === 1 && $rows[1]['enabled'] === 1 && $rows[2]['targets'] === 2, 'Summary counts');
$rows = report(['one.test', 'failed.test', '--theme=example_theme,absent', '--summary'], 1);
$total = end($rows);
check($total['enabled'] === 1 && $total['missing'] === 1 && $total['errors'] === 1, 'Missing and failed counts');
check($total['targets'] === 2 && str_contains($total['detail'], 'failed.test'), 'Partial summary');
$rows = report(['one.test', '--project=webform']);
check(array_column($rows, 'name') === ['webform', 'webform_ui'], 'Project submodules');
$rows = report(['one.test', '--no-core']);
check(array_column($rows, 'name') === ['example'], 'Core exclusion');
check(!isset($rows[0]['path']), 'Local extension path leaked');
$rows = report(['one.test', '--module=node,missing', '--no-core']);
check(array_column($rows, 'result') === ['no_match', 'missing'], 'Exclusion and absence must differ');
$rows = report(['one.test', '--theme=claro', '--no-core']);
check($rows[0]['result'] === 'no_match', 'Core theme was included');
echo "PASS  Progress, versions, themes, projects, core exclusion and totals\n";

$rows = report(['one.test', 'offline.test', 'failed.test'], 1, command: 'status');
check(array_column($rows, 'result') === ['ok', 'error', 'error'], 'Incomplete bootstrap');
check($rows[0]['db-status'] === 'Connected' && !isset($rows[0]['other']), 'Status output fields');
$rows = report(['one.test', 'clean.test'], command: 'config');
check(array_column($rows, 'state') === ['Different', 'Only in DB', 'Only in sync dir', ''], 'Configuration states');
$rows = report(['one.test', 'clean.test', 'bad.test', '--summary'], 1, command: 'config');
check(array_column($rows, 'result') === ['drift', 'clean', 'error'], 'Configuration summary');
check($rows[0]['different'] === 1 && $rows[0]['db_only'] === 1 && $rows[0]['sync_only'] === 1, 'Drift totals');
check(array_column($rows, 'count') === [3, 0, ''], 'Unknown drift shown as zero');
echo "PASS  Site status, configuration drift and incomplete reports\n";

$rows = report(['one.test', 'clean.test', 'current.test', 'bad.test', 'silent.test'], 1, command: 'updates');
check(array_column($rows, 'result') === ['pending', 'pending', 'current', 'current', 'error', 'error'], 'Update status');
check(array_column($rows, 'update_id') === ['11001', 'rebuild', '', '', '', ''], 'Hook IDs');
$rows = report(['one.test', 'clean.test', 'failed.test', '--summary'], 1, command: 'updates');
check(array_column($rows, 'count') === [2, 0, ''], 'Update totals');
echo "PASS  Database hooks, post-updates and empty output handling\n";

foreach (['status' => 'Database', 'config' => 'DB only', 'updates' => 'Update ID'] as $command => $header) {
    $args = $command === 'config' ? ['one.test', '--summary'] : ['one.test'];
    $table = run($args, command: $command);
    check(str_contains($table, $header), "Missing table heading for $command");
    $csv = run([...$args, '--format=csv'], command: $command);
    check(str_starts_with($csv, 'site,env,') && str_contains($csv, "\none,test,"), "Invalid CSV for $command");
}
echo "PASS  Table and CSV output across reports\n";

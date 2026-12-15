# Terminus Batch

[![CI](https://github.com/zevarix/terminus-batch/actions/workflows/ci.yml/badge.svg)](https://github.com/zevarix/terminus-batch/actions/workflows/ci.yml)

Compare Drupal modules and themes across Pantheon sites with one Terminus command.

```sh
terminus batch:inventory example-one.test example-two.dev --module=webform
```

| Site | Env | Type | Name | Status | Version | Project | Result | Detail |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| example-one | test | module | webform | enabled | 6.2.0 | webform | ok | |
| example-two | dev | module | webform | | | | missing | |

The sample shows a module available and enabled on one site and absent from the other. A failed query gets its own `error` row. A disabled module keeps its version and reports `disabled`.

## Install

Use PHP 8.2 or newer, Composer 2, Git and Terminus 4. Make sure `terminus` is on your `PATH`. Each site needs a working [remote Drush connection](https://docs.pantheon.io/terminus/commands/remote-drush) and support for `pm:list` with JSON output.

```sh
terminus self:plugin:install https://github.com/zevarix/terminus-batch.git
terminus help batch:inventory
```

This installs from the repository's default branch. Authenticate with Terminus before running queries.

## Select sites

Choose explicit environments, including Multidevs. No environment is selected by default.

```sh
terminus batch:inventory example-one.dev example-two.preview --module=webform,token
```

To compare the same environment across sites, pass bare names with `--env`.

```sh
terminus batch:inventory example-one example-two --env=test --type=theme
```

For a larger group, preview the site list in Terminus. Pipe one site name per line into the plugin when the selection looks right.

```sh
terminus org:site:list example-org --tag=portfolio --field=name
terminus org:site:list example-org --tag=portfolio --field=name |
  terminus batch:inventory --stdin --env=test --module=webform --jobs=3 --format=csv > inventory.csv
```

You can also pipe fully qualified targets or read them from a file.

```sh
printf '%s\n' example-one.dev example-two.test |
  terminus batch:inventory --stdin --status=enabled --format=json > inventory.json
```

Blank lines are skipped. The command validates the entire selection before starting, queries each target once and preserves input order. Use positional arguments or `--stdin`, and keep bare names and qualified targets separate.

## Options

| Option | Default | Purpose |
| --- | --- | --- |
| `--stdin` | off | Read one target per line. |
| `--env` | unset | Apply one environment to bare site names. |
| `--module` | unset | Check one or more comma-separated module machine names. |
| `--type` | `all` | Choose `module`, `theme` or `all`. |
| `--status` | `all` | Choose `enabled`, `disabled` or `all`. |
| `--jobs` | `1` | Run 1 to 8 queries concurrently. |
| `--timeout` | `120` | Limit each query to 1 to 600 seconds. |
| `--format` | `table` | Choose `table`, `json` or `csv`. |

## Interpret the report

Every target produces at least one row. JSON returns an array of objects. CSV uses the same fields with a header row and prefixes formula-like cells with an apostrophe for spreadsheets.

| Result | Meaning |
| --- | --- |
| `ok` | Drush reported a matching extension. A blank version means Drush supplied no version. |
| `missing` | A valid inventory did not include the requested module. |
| `no_match` | The requested filters excluded the extension or all rows for that target. |
| `error` | The query failed, timed out or returned unusable data. The inventory for this target is unknown. |

Exit code **0** means all queries succeeded, including missing modules and empty filter results. **1** means one or more targets failed. Successful rows are still available. **2** means the plugin rejected the input before querying sites.

The only remote operation is the following read-only query. Use it directly to diagnose a failed target. Batch reports omit raw remote diagnostics.

```sh
terminus remote:drush example-one.test -- pm:list --fields=name,type,status,version,project --format=json
```

This report describes extensions and versions as [Drush sees them](https://www.drush.org/13.x/commands/pm_list/). An enabled module alone does not establish which Views or other configuration use it. Composer constraints and available updates are outside the report.

## Development

From a checkout, run the checks with Bash, PHP, Composer and Terminus on your path.

```sh
composer --no-plugins validate --strict
composer --no-plugins test
```

The tests install the checkout into a temporary Terminus profile, run the real command and substitute local fixtures for child queries. Installation requires network access. Tests require no Pantheon account.

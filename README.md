# Terminus Batch

[![CI](https://github.com/zevarix/terminus-batch/actions/workflows/ci.yml/badge.svg)](https://github.com/zevarix/terminus-batch/actions/workflows/ci.yml)

Run four read-only Drupal reports across Pantheon environments with Terminus 4. Preview a selection, compare sites
and export results without changing site configuration or applying updates.

| Command | Question | Drush source |
| --- | --- | --- |
| `batch:inventory` | Which extensions and versions are present? | [pm:list](https://www.drush.org/13.x/commands/pm_list/) |
| `batch:status` | Which Drupal, PHP and Drush versions are running? Did Drupal bootstrap and connect to the database? | [core:status](https://www.drush.org/13.x/commands/core_status/) |
| `batch:config` | Where does active configuration differ from the sync directory? | [config:status](https://www.drush.org/13.x/commands/config_status/) |
| `batch:updates` | Which database updates and post-updates are pending? | [updatedb:status](https://www.drush.org/13.x/commands/updatedb_status/) |

## Install

Use PHP 8.2 or newer, Composer 2, Git and Terminus 4. Put `terminus` on your `PATH`. Each Drupal site needs working
[remote Drush](https://docs.pantheon.io/terminus/commands/remote-drush) with JSON support. The report formats were
checked with Drush 13.

Install [v0.1.0](CHANGELOG.md) from a directory where you can keep the checkout.

```sh
git clone --branch v0.1.0 --depth 1 https://github.com/zevarix/terminus-batch.git
terminus self:plugin:install "$PWD/terminus-batch"
terminus list batch
terminus help batch:inventory
```

Keep the checkout in place while the plugin is installed. Authenticate with Terminus before querying a site or
organization.

## Review a group of sites

Start with a preview. Replace the example organization and tag with your own.

```sh
terminus batch:inventory --org=example --tag=portfolio --env=test --dry-run
```

Check the selected environments. Run a version comparison, then export individual rows if you need to identify
specific sites.

```sh
terminus batch:inventory --org=example --tag=portfolio --env=test --module=webform --summary
terminus batch:inventory --org=example --tag=portfolio --env=test --module=webform --format=csv > inventory.csv
```

An illustrative summary for four environments might look like this.

| Type | Name | Version | Enabled | Disabled | Missing | No match | Errors | Targets | Detail |
| --- | --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| module | webform | | 0 | 0 | 1 | 0 | 0 | 1 | |
| module | webform | 6.2.0 | 0 | 1 | 0 | 0 | 0 | 1 | |
| module | webform | 6.3.0 | 1 | 0 | 0 | 0 | 0 | 1 | |
| total | | | 1 | 1 | 1 | 0 | 1 | 4 | example-four.test (Timed out) |

The failed environment needs a retry. Its module status is unknown. The total counts each target once, even when
checking multiple extensions. Enabled, disabled, missing and no-match counts refer to extension rows and can exceed
the target count.

## Choose targets

All four commands accept the same inputs. Pick one source per run.

| Source | Example |
| --- | --- |
| Explicit environments, including Multidevs | `terminus batch:status example-one.dev example-two.preview` |
| Site names with one environment | `terminus batch:config example-one example-two --env=test` |
| Standard input, one site name per line | `terminus batch:updates --stdin --env=test < sites.txt` |
| Standard input, one site.env per line | `terminus batch:status --stdin < targets.txt` |
| Organization, optionally filtered by tag | `terminus batch:config --org=example --tag=portfolio --env=test` |

Use `--env` only with bare names or an organization. No environment is selected by default. Organization selection
uses [org:site:list](https://docs.pantheon.io/terminus/commands/org-site-list) and may include non-Drupal sites. Use
a tag or an explicit list to narrow the selection.

`--dry-run` lists the target and Drush command without running Drush. An organization preview still looks up the site
list. A later run resolves the selection again. Use a saved list when a review requires a fixed set of sites.

Blank input lines are ignored. The full selection is validated before any Drush query starts. Duplicate targets are
queried once, with results in input order.

## Inventory

```sh
terminus batch:inventory example-one.test example-two.dev --module=webform,token
terminus batch:inventory example-one.test --theme=claro,olivero
terminus batch:inventory example-one.test --project=webform --status=enabled
terminus batch:inventory example-one.test --no-core --type=module --format=json
```

| Option | Behavior |
| --- | --- |
| `--module`, `--theme` | Match exact machine names, including disabled extensions. |
| `--project` | Match the project field reported by Drush, including related submodules. Missing project metadata can prevent a match. |
| `--type` | Choose `module`, `theme` or `all` (default). |
| `--status` | Choose `enabled`, `disabled` or `all` (default). |
| `--no-core` | Exclude modules and themes whose Drupal-relative paths start with `core/`. Paths stay out of reports. |
| `--summary` | Group counts by extension and version. Include target totals and failure details. |

Choose at most one of `--module`, `--theme` and `--project`. Each accepts comma-separated names. A matching extension
is `ok`. A blank version means Drush supplied no version.

`missing` means a valid inventory lacked an explicitly requested module or theme. `no_match` means a filter excluded
the result or no project metadata matched. An enabled module alone does not establish which Views or other
configuration use it.

## Runtime, configuration and database updates

```sh
terminus batch:status example-one.test example-two.test --jobs=2
terminus batch:config example-one.test example-two.test --summary
terminus batch:config example-one.test --format=json
terminus batch:updates example-one.test example-two.test --summary
terminus batch:updates example-one.test
```

**Status** includes runtime versions, bootstrap, database connection and default and admin themes. An unconfirmed
Drupal bootstrap or database connection produces an error. It does not check the public HTTP response.

**Configuration** compares active configuration with each environment's own sync directory. Results are `clean` or
`drift`. The summary counts differing values, items present only in the database and items present only in the sync
directory. If everything appears only in the database, check that the sync directory contains the expected export.
The report never exports or imports configuration.

**Updates** lists pending update hooks and post-updates, with module, update ID, type and description. Use
`--summary` for counts per environment. Results are `current` or `pending`. This checks database work for deployed
code. It does not check Composer for newer packages.

## Execution and automation

| Option | Default | Purpose |
| --- | --- | --- |
| `--jobs` | `1` | Run 1 to 8 queries concurrently. |
| `--timeout` | `120` | Limit each query, including organization lookup, to 1 to 600 seconds. |
| `--format` | `table` | Choose `table`, `json` or `csv`. |
| `--progress` | Automatic on interactive stderr for multiple sites | Force progress to stderr when redirected. |

JSON returns an array of objects. CSV includes headers and prefixes formula-like cells with an apostrophe for
spreadsheets. Redirect stdout to capture the report. Treat exports as site data and keep them out of source control.

| Exit code | Meaning |
| --- | --- |
| `0` | Queries succeeded or a preview completed. Check report values for drift, missing extensions or pending updates. |
| `1` | Discovery or at least one query failed. Successful results remain available when other sites fail. |
| `2` | The plugin rejected the selection or options before querying Drush. |

A failed query returns `error`, never a clean report or a zero count. Raw remote diagnostics are omitted. To
investigate an environment, run the corresponding Drush command directly, for example
`terminus remote:drush example-one.test -- config:status --format=json`.

## Development

Use the Terminus 4 PHAR on your `PATH` as `terminus`. PHPStan loads its classes to analyze the same API
used by the CLI tests. Contributors also need Bash, Node.js 22 or newer, npm,
[ShellCheck](https://github.com/koalaman/shellcheck), [actionlint](https://github.com/rhysd/actionlint)
and [editorconfig-checker](https://github.com/editorconfig-checker/editorconfig-checker).

From the repository root, install the locked development dependencies and run the full suite.

```sh
composer install --no-plugins --no-scripts
npm ci --ignore-scripts
composer check
```

The [CI workflow](.github/workflows/ci.yml) runs the same command with PHP 8.2 and 8.5 on pushes to
`main` and on pull requests. The **Quality gate** check passes only when both combinations pass.

| Command | Checks |
| --- | --- |
| `composer validate --strict` | Package metadata and lock consistency |
| `composer cs` | PHP_CodeSniffer with the Terminus PSR-12 rules |
| `composer phpstan` | PHPStan level 8 and deprecation rules, including test code |
| `composer lint:shell` | Bash syntax and ShellCheck |
| `composer lint:actions` | Workflow syntax and expressions with actionlint |
| `composer lint:docs` | Markdownlint across project documentation |
| `composer lint:editor` | EditorConfig formatting |
| `composer test` | PHP syntax and functional CLI tests |

Tests install the checkout into a temporary Terminus profile. They run the real CLI with local stand-ins for
organization discovery and remote Drush. Installation requires network access. The tests require no Pantheon account.

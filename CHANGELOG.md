# Changelog

## [0.1.0](https://github.com/zevarix/terminus-batch/releases/tag/v0.1.0) — 2026-12-15

Initial release for Terminus 4 and PHP 8.2 or newer.

- `batch:inventory` compares Drupal modules and themes by version and status.
- `batch:status` reports runtime versions, database connectivity and Drupal bootstrap status.
- `batch:config` shows differences between active configuration and each site's sync directory.
- `batch:updates` lists pending database updates and post-updates without applying them.

All four commands support explicit targets, piped site lists and organization selection with optional tag filtering.
Preview targets with `--dry-run` and export results as a table, JSON or CSV. A failed query returns a nonzero exit
code and preserves successful rows from other environments.

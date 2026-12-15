#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
cli=$(command -v terminus)
sandbox=$(mktemp -d)
trap 'rm -rf "$sandbox"' EXIT

# Keep the user's plugins, session and Composer configuration out of the test.
export HOME="$sandbox" TERMINUS_USER_HOME="$sandbox"
export XDG_CONFIG_HOME="$sandbox/.config" COMPOSER_HOME="$sandbox/.composer"
unset TERMINUS_MACHINE_TOKEN TERMINUS_TOKEN COMPOSER_AUTH GH_TOKEN GITHUB_TOKEN
"$cli" --no-interaction self:plugin:install "$PWD"
for report in inventory status config updates; do
  "$cli" help "batch:$report" | grep "batch:$report" >/dev/null
done

# Invoke the real CLI by absolute path. Only its child queries use the double.
mkdir "$sandbox/bin"
cp tests/remote.sh "$sandbox/bin/terminus"
chmod +x "$sandbox/bin/terminus"
export PATH="$sandbox/bin:$PATH"
test "$(command -v terminus)" = "$sandbox/bin/terminus"
php tests/check.php "$cli"

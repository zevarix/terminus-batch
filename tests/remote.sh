#!/usr/bin/env bash
set -eu

printf '%s\n' "$*" >> "$HOME/queries"
[[ $# == 8 && "$1 $2 $3" == "--no-interaction --no-ansi remote:drush" ]]
[[ "$5 $6 $7 $8" == "-- pm:list --fields=name,type,status,version,project --format=json" ]]

case "$4" in
  slow.test)
    for i in {1..50}; do
      [[ -f "$HOME/fast-started" ]] && break
      sleep 0.05
    done
    test -f "$HOME/fast-started"
    sleep 0.1 ;;
  fast.dev) touch "$HOME/fast-started" ;;
  failed.test) echo 'private remote diagnostic' >&2; exit 17 ;;
  timeout.test) exec sleep 10 ;;
  broken.test) echo 'invalid json'; exit 0 ;;
  empty.test) echo '{}'; exit 0 ;;
  partial.test) echo '[{"type":"module","name":"node","status":"Enabled"},{}]'; exit 0 ;;
esac

cat <<'JSON'
{
  "example_theme": {"name":"example_theme","type":"theme","status":"Enabled","version":null,"project":""},
  "webform": {"name":"webform","type":"module","status":"Disabled","version":"6.2.0","project":"webform"},
  "node": {"name":"node","type":"module","status":"Enabled","version":"11.4.0","project":"drupal"},
  "example": {"name":"example","type":"module","status":"Enabled","version":"=1+1","project":"Example, Inc."}
}
JSON

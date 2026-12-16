#!/usr/bin/env bash
set -eu

printf '%s\n' "$*" >> "$HOME/queries"
[[ "$1 $2" == "--no-interaction --no-ansi" ]]
if [[ "$3" == org:site:list ]]; then
  [[ "$5 $6" == "--fields=name --format=json" ]]
  case "$4" in
    "Example Org")
      [[ $# == 7 && "$7" == "--tag=shared sites" ]]
      echo '{"uuid1":{"name":"one"},"uuid2":{"name":"two"},"uuid3":{"name":"one"}}' ;;
    empty) echo '[]' ;;
    broken) echo '[{"name":"one"},{"name":"two.test"}]' ;;
    failed) echo 'private remote diagnostic' >&2; exit 11 ;;
    all-sites) [[ $# == 6 ]]; echo '[{"name":"one"},{"name":"two"}]' ;;
    *) exit 72 ;;
  esac
  exit 0
fi

[[ "$3" == remote:drush && "$5" == -- && "$8" == --format=json ]]
case "$4" in
  slow.test)
    for _ in {1..50}; do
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
  silent.test) exit 0 ;;
  partial.test) echo '[{"type":"module","name":"node","status":"Enabled"},{}]'; exit 0 ;;
esac

case "$6" in
  core:status)
    [[ $# == 8 && "$7" == --fields=drupal-version,php-version,drush-version,bootstrap,db-status,theme,admin-theme ]]
    if [[ "$4" == offline.test ]]; then
      echo '{"drupal-version":"11.4.0","php-version":"8.4","drush-version":"13.8"}'
    else
      echo '{"drupal-version":"11.4.0","php-version":"8.4","drush-version":"13.8","bootstrap":"Successful","db-status":"Connected","theme":"example","admin-theme":"admin","other":"private remote diagnostic"}'
    fi ;;
  config:status)
    [[ $# == 8 && "$7" == --fields=name,state ]]
    case "$4" in
      clean.test) echo '[]' ;;
      bad.test) echo '[{"name":"broken","state":"unrecognized"}]' ;;
      *) echo '{"one":{"name":"one","state":"Different"},"two":{"name":"two","state":"Only in DB"},"three":{"name":"three","state":"Only in sync dir"}}' ;;
    esac ;;
  updatedb:status)
    [[ $# == 8 && "$7" == --fields=module,update_id,type,description ]]
    case "$4" in
      clean.test) echo ' [success] No database updates required.' >&2 ;;
      current.test) echo '[]' ;;
      bad.test) echo '[{"module":"node"}]' ;;
      *) echo '[{"module":"example","update_id":11001,"type":"hook_update_n","description":"Add field."},{"module":"example","update_id":"rebuild","type":"post-update","description":"Rebuild."}]' ;;
    esac ;;
  pm:list)
    [[ $# == 8 ]]
    if [[ "$7" == --fields=name,type,status,version,project,path ]]; then
      cat <<'JSON'
{
  "example": {"name":"example","type":"module","status":"Enabled","version":"1.0","project":"example","path":"modules/custom/example"},
  "node": {"name":"node","type":"module","status":"Enabled","path":"core/modules/node"},
  "claro": {"name":"claro","type":"theme","status":"Enabled","path":"core/themes/claro"}
}
JSON
    elif [[ "$7" != --fields=name,type,status,version,project ]]; then
      exit 74
    elif [[ "$4" == two.test ]]; then
      echo '{"webform":{"name":"webform","type":"module","status":"Enabled","version":"6.3.0","project":"webform"}}'
    else
      [[ $# == 8 ]]
      cat <<'JSON'
{
  "example_theme": {"name":"example_theme","type":"theme","status":"Enabled","version":null,"project":""},
  "webform": {"name":"webform","type":"module","status":"Disabled","version":"6.2.0","project":"webform"},
  "webform_ui": {"name":"webform_ui","type":"module","status":"Disabled","version":"6.2.0","project":"webform"},
  "node": {"name":"node","type":"module","status":"Enabled","version":"11.4.0","project":"drupal"},
  "example": {"name":"example","type":"module","status":"Enabled","version":"=1+1","project":"Example, Inc."}
}
JSON
    fi ;;
  *) exit 73 ;;
esac

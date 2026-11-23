#!/bin/bash
set -euo pipefail
PATCH_DIR="$(cd -- "$(dirname -- "$0")" && pwd -P)"
if [ "$(id -u)" != 0 ]; then
  exec /usr/bin/sudo /bin/bash "$PATCH_DIR/apply-mac.command" "$@"
fi
case "${1:-}" in ''|--apply) ;; *) echo 'Use no argument to check, or --apply to install.' >&2; exit 1;; esac
PLIST='/Library/LaunchDaemons/com.lightem.standalone.http.plist'
STATE='/Library/Application Support/LightemStandalone'
check_private_path() {
  local ITEM="$1" MODE
  while [ "$ITEM" != / ]; do
    [ -e "$ITEM" ] && [ ! -L "$ITEM" ] || { echo 'Standalone service metadata is missing or redirected.' >&2; exit 1; }
    [ "$(/usr/bin/stat -f %u "$ITEM")" = 0 ] || { echo 'Standalone metadata ownership is invalid.' >&2; exit 1; }
    MODE=$(/usr/bin/stat -f %Lp "$ITEM")
    [ $((8#$MODE & 0022)) -eq 0 ] || { echo 'Standalone metadata is writable by another account.' >&2; exit 1; }
    ITEM=$(dirname -- "$ITEM")
  done
}
check_private_path "$STATE"
check_private_path "$PLIST"
HTTPD=$(/usr/libexec/PlistBuddy -c 'Print :ProgramArguments:0' "$PLIST")
[[ "$HTTPD" =~ ^/Library/Lightem/runtime/[0-9]{14}/bin/httpd$ ]] || { echo 'The standalone runtime path is not recognized.' >&2; exit 1; }
PHP="${HTTPD%/httpd}/php"
[ -x "$PHP" ] && [ ! -L "$PHP" ] || { echo 'The private PHP runtime is unavailable.' >&2; exit 1; }
check_private_path "$PHP"
unset PHPRC DYLD_LIBRARY_PATH DYLD_INSERT_LIBRARIES
export PHP_INI_SCAN_DIR=''
"$PHP" -n "$PATCH_DIR/hotfix.php" "$@"

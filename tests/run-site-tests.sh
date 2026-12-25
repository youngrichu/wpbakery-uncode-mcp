#!/bin/sh
# Runs tests/site/*-test.php inside a local WordPress test site, one after the other
# because they share its database. Usage: tests/run-site-tests.sh [name ...]
WP="${MCP_TEST_WP:-$HOME/wp-test-sites/uncode-mcp/wp}"
DIR="$(cd "$(dirname "$0")/site" && pwd)"
FAILED=0
[ $# -eq 0 ] && set -- $(cd "$DIR" && ls *-test.php | sed 's/-test.php$//')
for NAME in "$@"; do
	OUT="$("$WP" eval-file "$DIR/$NAME-test.php" 2>&1)" || FAILED=1
	echo "$OUT" | grep -E '^(FAIL|PASS|[a-z-]+: )|Fatal|Uncaught' | grep -v 'Deprecated'
	echo "$OUT" | grep -qE "^$NAME-test: ok" || FAILED=1
done
exit $FAILED

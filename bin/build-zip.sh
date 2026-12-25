#!/bin/sh
# Makes the plugin zip for WordPress from the last commit. What is left out is listed in .gitattributes.
# Usage: bin/build-zip.sh [folder for the zip]
set -e
OUT="$(cd "${1:-$(dirname "$0")/..}" && pwd)"
cd "$(dirname "$0")/.."
SLUG=wpbakery-uncode-mcp
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
	echo "There are changes that are not committed, so the zip would miss them. Commit first." >&2
	exit 1
fi
VERSION="$(sed -n 's/^ \* Version: *//p' $SLUG.php)"
if ! grep -q "'WPBAKERY_UNCODE_MCP_VERSION', '$VERSION'" $SLUG.php; then
	echo "The two version numbers in $SLUG.php differ." >&2
	exit 1
fi
ZIP="$OUT/$SLUG-$VERSION.zip"
git archive --format=zip --prefix=$SLUG/ -o "$ZIP" HEAD
echo "$ZIP"

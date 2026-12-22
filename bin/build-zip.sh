#!/usr/bin/env bash
# Makes dist/quicksms-<version>.zip, the file people upload under Plugins > Add New > Upload Plugin.
# Only what the plugin needs goes in (see .gitattributes); the folder inside the zip is "quicksms".
set -euo pipefail
cd "$(dirname "$0")/.."
version=$(grep -m1 "Version:" quicksms.php | sed 's/.*Version: *//')
mkdir -p dist
git archive --format=zip --prefix=quicksms/ -o "dist/quicksms-${version}.zip" HEAD
echo "dist/quicksms-${version}.zip"

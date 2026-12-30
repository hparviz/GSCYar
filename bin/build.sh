#!/usr/bin/env bash
# Builds search-console-yar.zip (the folder search-console-yar/) in the repository root.
set -euo pipefail
cd "$(dirname "$0")/.."
rm -f search-console-yar.zip
zip -qr search-console-yar.zip search-console-yar -x '*.DS_Store'
echo "built search-console-yar.zip"

#!/usr/bin/env bash
# Builds, in the repository root:
#   search-console-yar.zip         the plugin (folder search-console-yar/), as uploaded to WordPress.org
#   search-console-yar-fa_IR.zip   Persian language pack (.po/.mo) for wp-content/languages/plugins/
# Translation files are not bundled in the plugin, as WordPress.org asks; they come from
# translate.wordpress.org once the plugin is listed there.
set -euo pipefail
cd "$(dirname "$0")/.."
rm -f search-console-yar.zip search-console-yar-fa_IR.zip
zip -qr search-console-yar.zip search-console-yar -x '*.DS_Store'
(cd languages && zip -q ../search-console-yar-fa_IR.zip search-console-yar-fa_IR.po search-console-yar-fa_IR.mo)
echo "built search-console-yar.zip and search-console-yar-fa_IR.zip"

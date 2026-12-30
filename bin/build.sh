#!/usr/bin/env bash
# Builds the two editions of the plugin (same idea as WPNoinlink):
#   dist/search-console-yar.zip                  GitHub edition: Persian translation bundled, updates itself
#                                                from GitHub releases.
#   dist/search-console-yar-wordpress-org.zip    WordPress.org edition: no self-updater and no .po/.mo
#                                                (only the .pot); translations come from translate.wordpress.org.
#   dist/search-console-yar-fa_IR.po             Persian translation, to import on translate.wordpress.org.
# Both zips unzip to search-console-yar/ and share settings; only one edition can be active.
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf dist && mkdir -p dist/github dist/wporg

# GitHub edition: the folder as it is in the repository.
cp -R search-console-yar dist/github/
find dist/github -name '.DS_Store' -delete
(cd dist/github && zip -qr ../search-console-yar.zip search-console-yar)

# WordPress.org edition.
W=dist/wporg/search-console-yar
cp -R search-console-yar dist/wporg/
find dist/wporg -name '.DS_Store' -delete
rm "$W/includes/updater.php" "$W/includes/i18n.php"
sed -i.bak '/^ \* Update URI:/d' "$W/search-console-yar.php" && rm "$W/search-console-yar.php.bak"
mv "$W"/languages/*.po dist/
rm -f "$W"/languages/*.mo "$W"/languages/*.json
(cd dist/wporg && zip -qr ../search-console-yar-wordpress-org.zip search-console-yar)

ls -l dist

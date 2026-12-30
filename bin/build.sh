#!/usr/bin/env bash
# Builds the two editions of the plugin (same idea as WPNoinlink):
#   dist/gscyar.zip                  GitHub edition: Persian translation bundled, updates itself from
#                                    GitHub releases. Also copied to dist/search-console-yar.zip, the
#                                    name that versions before 1.7 look for when they update.
#   dist/gscyar-wordpress-org.zip    WordPress.org edition: no self-updater, no .po/.mo (only the .pot)
#                                    and no search-console-yar.php compatibility file.
#   dist/gscyar-fa_IR.po             Persian translation, to import on translate.wordpress.org.
# Both zips unzip to gscyar/ and share settings; only one edition can be active.
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf dist && mkdir -p dist/github dist/wporg

# GitHub edition: the folder as it is in the repository.
cp -R gscyar dist/github/
find dist/github -name '.DS_Store' -delete
(cd dist/github && zip -qr ../gscyar.zip gscyar)
cp dist/gscyar.zip dist/search-console-yar.zip

# WordPress.org edition.
W=dist/wporg/gscyar
cp -R gscyar dist/wporg/
find dist/wporg -name '.DS_Store' -delete
rm "$W/includes/updater.php" "$W/includes/i18n.php" "$W/search-console-yar.php"
sed -i.bak '/^ \* Update URI:/d' "$W/gscyar.php" && rm "$W/gscyar.php.bak"
mv "$W"/languages/*.po dist/
rm -f "$W"/languages/*.mo "$W"/languages/*.json
(cd dist/wporg && zip -qr ../gscyar-wordpress-org.zip gscyar)

ls -l dist

#!/bin/bash
# Installs the runtime libraries of the PDF export (lib/composer.json) and
# removes what the plugin does not ship: VCS folders, tests, tools and the
# fonts of mPDF (the PDF export uses its own fonts in assets/fonts/pdf/).
# Run from the plugin folder: tools/prune-pdf-lib.sh
set -euo pipefail
cd "$(dirname "$0")/../lib"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
find vendor -type d -name .git -prune -exec rm -rf {} +
rm -rf vendor/mpdf/mpdf/tests vendor/mpdf/mpdf/utils vendor/mpdf/mpdf/tmp/* vendor/mpdf/mpdf/ttfonts \
	vendor/mpdf/mpdf/phpstan* vendor/mpdf/mpdf/phpunit.xml vendor/mpdf/mpdf/ruleset.xml vendor/mpdf/mpdf/AGENTS.md \
	vendor/mpdf/qrcode/tests vendor/setasign/fpdi/tests vendor/setasign/fpdi/local-tests \
	vendor/myclabs/deep-copy/doc vendor/myclabs/deep-copy/tests vendor/paragonie/random_compat/other vendor/paragonie/random_compat/dist vendor/paragonie/random_compat/tests
find vendor -maxdepth 3 \( -name '.github' -o -name '.gitattributes' -o -name '.gitignore' -o -name '.editorconfig' -o -name 'phpunit.xml*' -o -name 'phpcs.xml*' -o -name '.travis.yml' \) -prune -exec rm -rf {} +
du -sh vendor

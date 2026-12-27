#!/usr/bin/env bash
# Installs a throwaway Drupal site on SQLite, applies a recipe, switches on
# every university feature and runs the smoke test. Used by CI; runs locally too.
set -euo pipefail
cd "$(dirname "$0")/.."
DRUSH=vendor/bin/drush
DB="sqlite://sites/default/files/.ht.sqlite"
find web -name ".ht.sqlite*" -delete; rm -f web/sites/default/settings.php
chmod -R u+w web/sites/default || true
$DRUSH site:install minimal --db-url="$DB" -y --account-pass=admin --site-name="University Test"
# Members-only files need the private file system.
chmod u+w web/sites/default web/sites/default/settings.php
echo "\$settings['file_private_path'] = 'sites/default/files/test-private';" >> web/sites/default/settings.php
mkdir -p web/sites/default/files/test-private
$DRUSH cache:rebuild
$DRUSH recipe ../recipes/uni_university
$DRUSH recipe ../recipes/uni_full
# Languages: /es/… and /es/jsonapi/… need the language path processor.
$DRUSH php:eval 'if (!\Drupal::getContainer()->has("path_processor_language")) { throw new \RuntimeException("Language prefixes are off: the site is not multilingual."); }'
test "$($DRUSH cget system.theme default --format=string)" = "uni_base"
$DRUSH php:script tests/smoke.php
# The Next.js front end reads a read-only JSON:API.
$DRUSH recipe ../recipes/uni_headless
test "$($DRUSH cget jsonapi.settings read_only --format=string)" = "1"
jsonapi_on=$($DRUSH php:eval 'echo (int) \Drupal::moduleHandler()->moduleExists("jsonapi");')
test "$jsonapi_on" = "1"
echo "All uni checks passed."

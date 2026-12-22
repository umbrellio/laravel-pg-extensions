#!/usr/bin/env bash

psql postgres -U testing -tc "SELECT 1 FROM pg_database WHERE datname = 'github'" | grep -q 1 || psql testing -U testing -c "CREATE DATABASE github"
sed -e "s/\${USERNAME}/testing/" \
    -e "s/\${PASSWORD}//" \
    -e "s/\${DATABASE}/testing/" \
    -e "s/\${HOST}/127.0.0.1/" \
    phpunit.xml.dist > phpunit.xml
export XDEBUG_MODE=coverage
COMPOSER_MEMORY_LIMIT=-1 composer update
composer lint
IFS=',' read -ra EXCLUDED_GROUPS <<< "${EXCLUDE_GROUP:-WithoutSchema,forPHP7}"
EXCLUDE_GROUP_ARGS=()
for group in "${EXCLUDED_GROUPS[@]}"; do
    EXCLUDE_GROUP_ARGS+=(--exclude-group "$group")
done
php -d pcov.directory='.' vendor/bin/phpunit \
  "${EXCLUDE_GROUP_ARGS[@]}" \
  --coverage-html build \
  --coverage-text

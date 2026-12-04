#!/usr/bin/env bash

set -euo pipefail

# Определяем путь к приложению независимо от места запуска
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_DIR="$ROOT_DIR/symfony-app"

export APP_ENV=prod
export APP_DEBUG=0

fail() {
    echo "[ERROR] $1" >&2
    exit 1
}

success() {
    echo "[OK] $1"
}

echo "=== IT-SERVICE-DESK: Pre-deploy Check ==="

# 1. Проверяем необходимые программы
for command in php composer git; do
    command -v "$command" >/dev/null 2>&1 \
        || fail "$command is not installed"

    success "$command is available"
done

# 2. Проверяем версию PHP
php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' \
    || fail "PHP 8.4 or newer is required"

success "PHP version is compatible"

# 3. Проверяем обязательные расширения
for extension in pdo_mysql mbstring fileinfo gd; do
    php -r "exit(extension_loaded('$extension') ? 0 : 1);" \
        || fail "PHP extension $extension is missing"

    success "Extension $extension is available"
done

# Проверяем рекомендуемые расширения
for extension in intl "Zend OPcache"; do
    if ! php -r "exit(extension_loaded('$extension') ? 0 : 1);"; then
        echo "[WARNING] Extension $extension is recommended"
    fi
done

cd "$APP_DIR"

# 4. Проверяем зависимости
[[ -f vendor/autoload.php ]] \
    || fail "Composer dependencies are missing"

success "Composer dependencies are installed"

# 5. Проверяем наличие production-конфигурации
if [[ ! -s .env.prod.local ]]; then
    [[ -n "${APP_SECRET:-}" && -n "${DATABASE_URL:-}" ]] \
        || fail "Production configuration is missing"
fi

success "Production configuration is available"

# 6. Проверяем директории приложения
for directory in var var/cache var/log; do
    [[ -d "$directory" && -w "$directory" ]] \
        || fail "$directory is missing or not writable"

    success "$directory is writable"
done

# 7. Проверяем Composer
composer validate --strict
composer check-platform-reqs --no-dev

# 8. Проверяем конфигурацию Symfony
php -d variables_order=EGPCS bin/console lint:yaml config
php -d variables_order=EGPCS bin/console lint:twig templates
php -d variables_order=EGPCS bin/console lint:container --no-debug

# 9. Проверяем доступность базы данных
php -d variables_order=EGPCS bin/console dbal:run-sql \
    "SELECT 1 AS health" --no-debug

success "Database connection is available"

echo "========================================"
echo "[OK] All pre-deploy checks passed"
echo "========================================"
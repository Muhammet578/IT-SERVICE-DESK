#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_DIR="$ROOT_DIR/symfony-app"

export APP_ENV=prod
export APP_DEBUG=0

HEALTH_URL="${HEALTH_URL:-http://it-service-desk.local/health}"

# Обёртка для консольных команд Symfony
console() {
    php -d variables_order=EGPCS bin/console "$@" --env=prod --no-debug
}

# Защита от случайного запуска развёртывания
if [[ "${1:-}" != "--execute" ]]; then
    echo "Usage: bash deploy/deploy.sh --execute"
    echo "Back up the database before deployment."
    exit 0
fi

echo "=== IT-SERVICE-DESK: Deployment ==="

cd "$APP_DIR"

# Получаем отдельные учётные данные для миграций
if [[ -z "${MIGRATION_DATABASE_URL:-}" ]]; then
    read -rsp "Migration DATABASE_URL: " MIGRATION_DATABASE_URL
    echo
fi

[[ -n "$MIGRATION_DATABASE_URL" ]] || exit 1

# 1. Устанавливаем production-зависимости
echo "[1/8] Installing dependencies"

composer install \
    --no-dev \
    --optimize-autoloader \
    --no-interaction \
    --no-scripts

# 2. Подготавливаем директории
echo "[2/8] Preparing directories"

mkdir -p var/cache var/log var/storage/media

console cache:clear --no-warmup

# 3. Проверяем готовность приложения
echo "[3/8] Running pre-deploy checks"

bash "$ROOT_DIR/deploy/pre-deploy-check.sh"

# 4. Выполняем миграции отдельным пользователем
echo "[4/8] Running database migrations"

DATABASE_URL="$MIGRATION_DATABASE_URL" \
    php -d variables_order=EGPCS bin/console \
    doctrine:migrations:migrate \
    --env=prod --no-debug --no-interaction

unset MIGRATION_DATABASE_URL

# 5. Заполняем справочники
echo "[5/8] Initializing production data"

console app:initialize-production --no-interaction

# 6. Подготавливаем CSS и JavaScript
echo "[6/8] Preparing assets"

console importmap:install
console assets:install public
console asset-map:compile

# 7. Пересобираем кэш
echo "[7/8] Warming up production cache"

console cache:clear --no-warmup
console cache:warmup

# 8. Проверяем доступность приложения
echo "[8/8] Running health check"

curl --fail --silent --show-error --max-time 15 "$HEALTH_URL"

echo
echo "========================================"
echo "[OK] Deployment completed successfully"
echo "========================================"
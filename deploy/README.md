# Развёртывание IT-SERVICE-DESK

## 1. Назначение

Документация описывает подготовку, развёртывание, настройку и обслуживание IT-SERVICE-DESK в production-окружении.

## 2. Технологический стек

| Компонент | Технология |
|---|---|
| Язык программирования | PHP 8.4 |
| Framework | Symfony 7.4 LTS |
| ORM | Doctrine ORM |
| База данных | MariaDB |
| Веб-сервер | Apache 2.4 |
| Менеджер зависимостей | Composer |
| Frontend | Twig, Bootstrap, JavaScript |
| Управление ресурсами | Symfony AssetMapper |
| Файловое хранилище | Flysystem |
| Журналирование | Monolog |
| Автоматизация | Bash |

## 3. Содержимое директории deploy

```text
deploy/
├── apache/
│   └── it-service-desk.conf
├── .env.prod.example
├── pre-deploy-check.sh
├── deploy.sh
├── rollback.md
├── checklist.md
└── README.md
```

- `apache/` — шаблон конфигурации веб-сервера.
- `.env.prod.example` — пример переменных окружения.
- `pre-deploy-check.sh` — автоматическая проверка готовности приложения.
- `deploy.sh` — автоматическое развёртывание.
- `rollback.md` — инструкция по восстановлению предыдущей версии.
- `checklist.md` — контрольный список готовности к production.

## 4. Системные требования

Необходимые компоненты:

- PHP 8.4.
- Composer.
- Git.
- Bash.
- cURL.
- MariaDB.
- Apache с PHP-FPM.
- Расширения PHP: pdo_mysql, mbstring, fileinfo, gd, ctype, iconv, xml.

Рекомендуется установить Intl и OPcache, а для нового сервера использовать поддерживаемую версию MariaDB.

## 5. Получение исходного кода

```bash
git clone -b lab-11 https://github.com/Muhammet578/IT-SERVICE-DESK.git
cd IT-SERVICE-DESK
```

Для Linux рекомендуется размещение проекта в директории `/var/www/it-service-desk`.

Пути в конфигурации Apache должны соответствовать фактическому расположению приложения.

## 6. Настройка production-окружения

Создать локальный конфигурационный файл:

```bash
cp deploy/.env.prod.example symfony-app/.env.prod.local
```

Основные переменные окружения:

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=REPLACE_WITH_RANDOM_SECRET
DATABASE_URL="mysql://isd_user:PASSWORD@127.0.0.1:3306/it_service_desk_prod?serverVersion=10.4.28-MariaDB&charset=utf8mb4"
```

Для генерации APP_SECRET:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Необходимо заменить демонстрационные значения реальными параметрами подключения.

Пароль в DATABASE_URL должен быть URL-кодирован. Версия MariaDB в строке подключения должна соответствовать установленной версии сервера.

Файл `.env.prod.local` не должен попадать в Git. Доступ к нему необходимо ограничить.

## 7. Подготовка базы данных

Создание базы данных выполняется администратором MariaDB.

```sql
CREATE DATABASE it_service_desk_prod
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

CREATE USER 'isd_user'@'localhost'
    IDENTIFIED BY 'REPLACE_WITH_STRONG_PASSWORD';

CREATE USER 'isd_migrator'@'localhost'
    IDENTIFIED BY 'REPLACE_WITH_ANOTHER_STRONG_PASSWORD';

GRANT SELECT, INSERT, UPDATE, DELETE
ON it_service_desk_prod.*
TO 'isd_user'@'localhost';

GRANT SELECT, INSERT, UPDATE, DELETE,
      CREATE, ALTER, DROP, INDEX, REFERENCES
ON it_service_desk_prod.*
TO 'isd_migrator'@'localhost';
```

Пользователь приложения не обладает правами изменения структуры базы данных.

Для миграций используется отдельная учётная запись с расширенными полномочиями.

Указанные пароли являются шаблонами и должны быть заменены перед выполнением SQL.

## 8. Настройка Apache

Для Linux с Apache и PHP-FPM предусмотрен шаблон:

```text
deploy/apache/it-service-desk.conf
```

Пример подключения конфигурации на Debian или Ubuntu:

```bash
sudo cp deploy/apache/it-service-desk.conf \
    /etc/apache2/sites-available/it-service-desk.conf

sudo a2enmod proxy proxy_fcgi setenvif
sudo a2ensite it-service-desk.conf

sudo apache2ctl configtest
sudo systemctl reload apache2
```

DocumentRoot должен указывать на директорию:

```text
/var/www/it-service-desk/symfony-app/public
```

Необходимо проверить путь к сокету PHP-FPM, доменное имя, права доступа и наличие необходимых модулей Apache.

Пользователю веб-сервера требуется доступ на запись в директории кэша, журналов и файлового хранилища. Предоставление глобальных прав 777 не рекомендуется.

Перед публичным размещением необходимо настроить HTTPS.

## 9. Резервное копирование

Перед обновлением существующего приложения необходимо создать резервные копии базы данных и пользовательских файлов.

Пример резервного копирования базы:

```bash
mysqldump -h 127.0.0.1 \
    -u isd_migrator -p \
    --single-transaction \
    --quick \
    --skip-lock-tables \
    --no-tablespaces \
    --databases it_service_desk_prod \
    > /secure/backups/it_service_desk_prod_backup.sql
```

Директория резервного копирования должна существовать и иметь ограниченные права доступа.

Резервные копии запрещено размещать в Git-репозитории.

Пользовательские файлы хранятся в:

```text
symfony-app/var/storage/media/
```

## 10. Автоматическое развёртывание

Из корня репозитория:

```bash
bash deploy/deploy.sh --execute
```

Скрипт запрашивает строку подключения пользователя `isd_migrator` в скрытом режиме.

Процесс развёртывания включает:

1. Установку production-зависимостей Composer.
2. Подготовку директорий и кэша.
3. Проверку готовности приложения.
4. Выполнение миграций Doctrine.
5. Инициализацию справочников.
6. Компиляцию CSS и JavaScript.
7. Прогрев production-кэша.
8. Проверку Health Check.

При возникновении ошибки выполнение скрипта прекращается.

Для указания другого адреса приложения:

```bash
HEALTH_URL=http://127.0.0.1:8001/health \
    bash deploy/deploy.sh --execute
```

Автоматическое резервное копирование и автоматический откат текущей версией скрипта не предусмотрены.

## 11. Инициализация справочников

Для отдельного запуска инициализации:

```bash
cd symfony-app

php bin/console app:initialize-production \
    --env=prod --no-debug
```

Команда создаёт отсутствующие роли, категории, приоритеты и статусы.

Повторный запуск не приводит к дублированию справочных записей.

Демонстрационные Fixtures в production не используются.

## 12. Создание администратора

```bash
php bin/console app:create-admin \
    --env=prod --no-debug
```

Команда интерактивно запрашивает данные администратора и пароль.

Пароль вводится в скрытом режиме и сохраняется в виде хеша.

Администратор создаётся отдельно от процесса автоматического развёртывания.

## 13. Health Check

Проверка доступности приложения:

```bash
curl -i http://it-service-desk.local/health
```

При доступной базе данных возвращается HTTP 200:

```json
{
    "status": "ok",
    "application": "IT-SERVICE-DESK",
    "database": "up"
}
```

При недоступной базе данных возвращается HTTP 503:

```json
{
    "status": "error",
    "application": "IT-SERVICE-DESK",
    "database": "down"
}
```

Ответ не содержит параметров подключения и внутренних подробностей исключения.

## 14. Журналирование

Production-журналы находятся в директории:

```text
symfony-app/var/log/
```

Используется структурированный формат JSON.

Основные файлы:

```text
prod-YYYY-MM-DD.log
deprecation-YYYY-MM-DD.log
```

Настроена ротация журналов с ограничением количества файлов до 14 для каждого соответствующего обработчика Monolog.

Журналы не включаются в Git.

## 15. Проверка готовности

После установки зависимостей и подготовки окружения выполнить:

```bash
bash deploy/pre-deploy-check.sh
```

Дополнительный контроль безопасности зависимостей:

```bash
cd symfony-app
composer audit --no-dev
```

При выполнении автоматических тестов необходимо использовать отдельное тестовое окружение и тестовую базу данных.

## 16. Откат приложения

Порядок восстановления предыдущей рабочей версии описан в файле:

[rollback.md](rollback.md)

Контрольный список готовности:

[checklist.md](checklist.md)

## 17. Результаты практической проверки

В рамках лабораторной работы подтверждены:

- Работа Symfony в режиме production.
- Отключение режима отладки.
- Работа без зависимостей разработки.
- Подключение к отдельной production-базе.
- Разделение прав пользователей базы данных.
- Выполнение миграций Doctrine.
- Повторная инициализация справочников без дублирования.
- Создание администратора и авторизация.
- HTTP 200 и HTTP 503 для Health Check.
- Запись ошибки в production-журнал.
- Создание резервной копии базы данных размером 14 806 байт.
- Наличие определений 10 таблиц в резервной копии.
- Успешное выполнение pre-deploy-check.sh.
- Автоматическая остановка deploy.sh при ошибке подключения.
- Успешное повторное автоматическое развёртывание.
- Компиляция ресурсов и прогрев кэша.

## 18. Ограничения

Практическое развёртывание выполнено локально на Windows с использованием Git Bash, PHP 8.4.27 и MariaDB 10.4.28.

Конфигурация Apache для Linux подготовлена, но на отдельном Linux-сервере не проверялась.

Полное восстановление резервной копии, реальный откат версии, настройка HTTPS и проверка OPcache требуют дополнительного тестирования.

## 19. Заключение

В результате лабораторной работы подготовлена инфраструктура развёртывания IT-SERVICE-DESK, обеспечивающая воспроизводимую установку приложения, разделение окружений, управление зависимостями, миграции, мониторинг и журналирование.
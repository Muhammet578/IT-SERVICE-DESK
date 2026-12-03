IT Service Desk — plain PHP и Symfony
Учебный проект на PHP 8.4+: лабораторные №1–2 выполнены на чистом PHP, лабораторные №3–4 продолжаются на Symfony 7.4 в отдельном каталоге symfony-app/. В первой версии демонстрируются HTTP, Composer, PSR-4, ООП, Front Controller, обработка ошибок и PHPUnit.

Начиная с лабораторной работы №3, в этом же репозитории развивается отдельная версия на Symfony 7.4 (symfony-app/). Старая реализация на чистом PHP сохранена.
Важно: по условию ЛР №1 калькулятор /quote исключён. Вместо него добавлен учебный маршрут /tickets, соответствующий теме курсового проекта IT Service Desk. Это адаптация задания, а не реализация исходного калькулятора. Если преподаватель требует строго все маршруты из задания, /quote и QuoteCalculator придётся добавить отдельно.

Требования
- PHP 8.4+
- Composer 2
- расширение mbstring и xml (обычно нужны PHPUnit)
Проверить версии:
php -v
composer --version
Установка
Из каталога проекта:
composer install
composer dump-autoload
Запуск
php -S localhost:8000 -t public
Откройте в браузере:
- http://localhost:8000/
- http://localhost:8000/health
- http://localhost:8000/about
- http://localhost:8000/tickets
Проверка HTTP
curl -i http://localhost:8000/
curl -i http://localhost:8000/health
curl -i http://localhost:8000/about
curl -i http://localhost:8000/tickets
curl -i http://localhost:8000/unknown
curl -i -X POST http://localhost:8000/health
Ожидаемые результаты:
- GET /, /about, /tickets — 200 OK;
- GET /health — 200 OK и JSON;
- неизвестный маршрут — 404 Not Found;
- метод, отличный от GET для зарегистрированного пути, — 404 Not Found в этой минимальной реализации.
Тесты
composer test
Либо:
vendor/bin/phpunit
Структура
plain-php/
├── composer.json
├── composer.lock                 # появится после composer install
├── phpunit.xml
├── README.md
├── public/
│   └── index.php                # единая точка входа (Front Controller)
├── src/
│   ├── Controller/
│   │   ├── AboutController.php
│   │   ├── HealthController.php
│   │   ├── HomeController.php
│   │   └── TicketController.php
│   ├── Domain/
│   │   └── Ticket.php
│   ├── Http/
│   │   ├── Request.php
│   │   ├── Response.php
│   │   └── Router.php
│   └── Service/
│       └── TicketCatalog.php
├── tests/
│   ├── Domain/TicketTest.php
│   └── Service/TicketCatalogTest.php
└── docs/
    └── ai/
        └── lab-01.md
Примечание по архитектуре
- public/index.php получает HTTP-запрос, подключает автозагрузчик и запускает маршрутизацию.
- Request инкапсулирует данные входящего запроса.
- Response отвечает за HTTP-статус, заголовки и тело ответа.
- Router сопоставляет метод и путь с контроллером.
- Контроллеры формируют HTTP-ответы, но не хранят бизнес-логику.
- Ticket — доменная сущность заявки.
- TicketCatalog — сервис, предоставляющий демонстрационный набор заявок.
Данные заявок демонстрационные и хранятся в коде. База данных, регистрация пользователей, авторизация и создание заявок через форму в ЛР №1 не реализованы.
Git
git init
git add .
git commit -m "feat: create plain PHP service desk application"
git tag lab-01
Проверить тег:
git tag
git show lab-01
Лабораторная работа №2 — Работа с базой данных
Во второй лабораторной работе реализована интеграция
IT-SERVICE-DESK с MySQL/MariaDB.
Реализованный функционал
- Реляционная база данных it_service_desk
- Миграции и сидеры
- Репозитории PDO и MySQLi
- Общий интерфейс TicketRepositoryInterface
- CRUD-операции с заявками
- HTTP-маршруты GET, POST, PUT, DELETE
- Переключение драйвера через DB_DRIVER
- Подготовленные SQL-запросы
- Транзакции и тестирование SQL Injection
HTTP-маршруты
Метод	Маршрут	Описание
GET	/tickets	Список заявок
GET	/tickets/{id}	Просмотр заявки
POST	/tickets	Создание заявки
PUT	/tickets/{id}	Обновление заявки
DELETE	/tickets/{id}	Удаление заявки


Запуск проекта
Установить зависимости:
composer install
Создать файл .env на основе env.example
и указать параметры подключения к базе данных.

Выполнить миграции и сидеры:
php migrate.php
php seed.php
Запустить локальный сервер:
php -S 127.0.0.1:8000 -t public public/index.php
Тестирование
php test_connection.php
php test_pdo_repository.php
php test_sql_injection.php
vendor/bin/phpunit
Проведённые проверки PDO, MySQLi и SQL Injection
завершились успешно.

PHPUnit: 7 тестов, 11 утверждений.
Документация
Подробное описание второй лабораторной работы:

docs/ai/lab-02.md
Лабораторная работа №3 — Symfony: контроллеры, маршруты и Twig
Третья лабораторная работа посвящена переходу к фреймворку Symfony 7.4. Новое приложение размещено в каталоге symfony-app/. Исходная реализация на чистом PHP (ЛР №1–2) сохранена без замены.
Реализованный функционал
- Создано отдельное Symfony-приложение.
- Настроены контроллеры и маршрутизация Symfony.
- Используются PHP-атрибуты #[Route(...)] и конфигурация маршрутов.
- Реализована передача параметров маршрута в контроллер и обработка отсутствующих ресурсов через HTTP 404.
- Созданы Twig-шаблоны и общий базовый шаблон base.html.twig.
- HTML вынесен из контроллеров в отдельные шаблоны.
- Контроллеры передают в Twig переменные и данные сервисов.
- Добавлены маршруты диагностики HTTP-запроса и состояния приложения.
- Написаны функциональные тесты на основе WebTestCase.
Основные HTTP-маршруты
Метод	Маршрут	Описание
GET	/	Главная страница
GET	/about	О проекте
GET	/dashboard	Панель управления
GET	/health	Проверка работы приложения (JSON)
GET	/system-info	Системная информация
GET	/request-info	Получение сведений об HTTP-запросе
GET	/users	Список пользователей
GET	/tickets	Список заявок
GET	/tickets/{id}	Просмотр отдельной заявки


В ЛР №3 также существовал маршрут /users/{id} для просмотра пользователя. Позднее, при работе над ЛР №4, мы решили удалить отдельную страницу просмотра как избыточную. В текущей Symfony-версии для изменения пользователя используется /users/{id}/edit.
Структура Symfony-приложения
plain-php/
└── symfony-app/
    ├── bin/
    │   └── console
    ├── config/
    ├── public/
    │   └── index.php
    ├── src/
    │   ├── Controller/
    │   └── Service/
    ├── templates/
    │   ├── base.html.twig
    │   ├── home/
    │   ├── ticket/
    │   └── user/
    ├── tests/
    │   └── Controller/
    ├── composer.json
    └── phpunit.dist.xml
Установка и запуск
Перейти в каталог Symfony-приложения и установить зависимости:
cd symfony-app
composer install
Если установлена Symfony CLI, запустить сервер:
symfony server:start
Проверить зарегистрированные маршруты:
php bin/console debug:router
Тестирование
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console lint:container
php bin/phpunit
На момент завершения ЛР №3 результат PHPUnit составлял 6 тестов и 18 утверждений. В следующих лабораторных тесты были расширены и некоторые маршруты изменены.
Дальнейшее развитие
В лабораторной №4 Symfony-приложение было подключено к MariaDB через Doctrine DBAL. Появились формы создания и редактирования пользователей, валидация, поиск, сортировка и оформление Bootstrap 5. Это отдельный следующий этап, а не функциональность, которую мы приписываем ЛР №3.
Документация
Подробное описание третьей лабораторной работы:

docs/ai/lab-03.md
Git
Работа велась в отдельной ветке lab-03, затем была объединена с main. Итоговый тег: lab-03-final.
Лабораторная работа №4 — Twig, Symfony Forms и валидация
В четвёртой лабораторной работе продолжено развитие Symfony-версии IT-SERVICE-DESK из каталога symfony-app/. Реализован интерфейс работы с пользователями, подключена существующая MariaDB через Doctrine DBAL и добавлены проверки безопасности. Реализация на чистом PHP (ЛР №1–2) остаётся в проекте отдельно.
Реализованный функционал
- Общий шаблон templates/base.html.twig, наследование Twig, блоки, include, циклы и условия.
- Навигация, flash-уведомления, адаптивное оформление Bootstrap 5 из локальных файлов.
- Страницы главной, панели управления, описания проекта, списков пользователей и заявок, просмотра заявки.
- Создание пользователя через UserType / UserFormData с хешированием пароля.
- Редактирование имени и email через UserEditType / UserEditData без изменения пароля и роли.
- Проверка NotBlank, Length, Email через Symfony Validator.
- CSRF-защита форм и вывод сообщения о повторяющемся email.
- Поиск пользователей по имени и email; сортировка по белому списку id, name, email.
- Доступ к данным через Doctrine DBAL и параметризованные SQL-запросы.
HTTP-маршруты Symfony
Метод	Маршрут	Назначение
GET	/	Главная страница
GET	/dashboard	Панель управления
GET	/about	О проекте
GET	/users	Список, поиск и сортировка пользователей
GET, POST	/users/new	Создание пользователя
GET, POST	/users/{id}/edit	Редактирование пользователя
GET	/tickets	Список заявок
GET	/tickets/{id}	Просмотр заявки


Отдельный маршрут /users/{id} и шаблон просмотра пользователя удалены, поскольку для текущей версии достаточно списка и формы редактирования. Маршруты из ЛР №3 для диагностики (/health, /system-info, /request-info) сохранены.
Основные файлы лабораторной №4
symfony-app/
├── src/
│   ├── Controller/UserController.php
│   ├── Form/
│   │   ├── UserType.php
│   │   └── UserEditType.php
│   ├── Model/
│   │   ├── UserFormData.php
│   │   └── UserEditData.php
│   └── Service/UserCatalog.php
├── templates/
│   ├── base.html.twig
│   ├── partials/
│   │   ├── navbar.html.twig
│   │   └── flash.html.twig
│   ├── home/
│   ├── ticket/
│   └── user/
│       ├── index.html.twig
│       ├── new.html.twig
│       └── edit.html.twig
└── tests/Controller/
    ├── RoutesTest.php
    └── UserFormTest.php
Twig-фильтры
Для выполнения требования лабораторной используются или предусмотрены пять фильтров: upper, lower, length, trim, default. Перед сдачей следует убедиться, что все пять реально применяются в текущих .html.twig файлах (не только упоминаются в документации).
Установка и запуск Symfony-версии
Из корня репозитория:
cd symfony-app
composer install
Указать параметры MariaDB в локальном .env.local (не коммитить пароли и секреты). Для запуска можно использовать Symfony CLI:
symfony server:start
Для функциональных тестов используется отдельная БД it_service_desk_test и файл .env.test.local. В конфигурации Doctrine для окружения test может автоматически добавляться суффикс _test: необходимо проверить фактическую БД командой SELECT DATABASE() до запуска тестов с записью данных. Не запускать такие тесты на рабочей базе it_service_desk.
Тестирование
php bin/console lint:twig templates
php bin/console lint:container
php bin/console debug:router
php bin/phpunit --no-progress
Проверены маршруты, отображение формы и CSRF-поля, некорректный ввод, поддельный CSRF-токен, экранирование HTML и недопустимые значения сортировки. После исправления nullable-типов в моделях форм набор из 12 тестов прошёл успешно; точное число утверждений следует смотреть в выводе последнего запуска PHPUnit.
Ограничения и дальнейшее развитие
В Symfony-версии пока реализованы создание и редактирование пользователей, но не полноценный CRUD заявок. Авторизация и разграничение доступа к этим операциям ещё не добавлены — текущая реализация предназначена для локального учебного окружения. Переход на Doctrine ORM и развитие функциональности заявок запланированы на последующие этапы.
Документация
Подробный отчёт и AI Log: docs/ai/lab-04.md.

Работа ведётся в отдельной ветке lab-04; финальный merge и тег выполняются после успешной проверки и фиксации всех изменений.
Лабораторная работа №5 — Doctrine ORM, аналитика и пагинация
Пятая лабораторная посвящена переходу от прямых запросов DBAL к Doctrine ORM 3 для новых сценариев. В Symfony-приложении реализованы сущности и связи, миграция, Fixtures, агрегирующие выборки и Dashboard. Старые страницы и формы сохранены, когда их переработка не требовалась.
Адаптация задания: учебные сущности клиентов, товаров и заказов заменены предметной моделью IT Service Desk (пользователи, заявки, категории, статусы, комментарии). Это не буквальная реализация исходного задания про продажи; при строгой проверке предметной области необходимо согласовать адаптацию с преподавателем.

Doctrine Entity и связи
В symfony-app/src/Entity/ добавлены семь сущностей:
Entity	Назначение	Связи
Role	Роль пользователя	User → Role
User	Учётная запись	Ticket → User (автор и исполнитель)
Ticket	Заявка технической поддержки	Автор, исполнитель, категория, приоритет, статус
Category	Категория	Ticket → Category
Priority	Приоритет	Ticket → Priority
Status	Статус заявки, включая признак конечного состояния	Ticket → Status
Comment	Комментарий к заявке	Comment → Ticket, Comment → User


Используются атрибуты Doctrine, связи ManyToOne и внешние ключи. Для неназначенного исполнителя допускается NULL.
База данных, миграции и Fixtures
Для новой ORM-модели используется локальная база it_service_desk_orm. Существующая база it_service_desk прежних лабораторных не заменяется. Переменная подключения задаётся через .env.local.

Миграция находится в symfony-app/migrations/, фикстуры — в symfony-app/src/DataFixtures/AppFixtures.php. Демонстрационный набор включает 3 роли, 20 пользователей, 30 категорий, 4 приоритета, 4 статуса, 50 заявок и 100 комментариев. Загрузка Fixtures предназначена только для тестовой локальной БД: стандартная загрузка может очищать таблицы.
Репозитории, выборки и статистика
- TicketRepository — заявки по статусу, автору, периоду и постраничная выборка.
- UserRepository — активные пользователи, рейтинг по количеству заявок, поиск/сортировка/пагинация.
- CategoryRepository — топ категорий по количеству заявок.
- DashboardService — сбор статистики из ORM-репозиториев и DQL.
Для запросов используются QueryBuilder, DQL, агрегат COUNT, GROUP BY, сортировка, Doctrine Paginator и параметризованные условия. В списке пользователей сортировка ограничена полями id, name, email.

На странице /dashboard отображаются:
- число пользователей и заявок;
- число завершённых и незавершённых заявок по признаку Status::isFinal;
- среднее число заявок на пользователя;
- топ-5 пользователей и топ-5 категорий по числу заявок.
Пагинация интерфейса
Маршрут	Реализация
GET /tickets?page=N	По 10 заявок; Doctrine ORM/Paginator; просмотр заявки /tickets/{id} сохранён
GET /users?page=N	По 10 пользователей; поиск search, сортировка sort, параметры сохраняются при переключении страниц
GET /users/new	Существующая форма создания пользователя через DBAL
GET /users/{id}/edit	Существующая форма редактирования пользователя через DBAL


Отдельный маршрут /users/{id}/tickets не добавлялся. Фильтр по автору заявок и полный перевод форм на ORM остаются возможными следующими шагами.
Структура новых компонентов
symfony-app/
├── migrations/                     # Doctrine migrations
├── src/
│   ├── Entity/                     # 7 ORM-сущностей
│   ├── Repository/
│   │   ├── TicketRepository.php
│   │   ├── UserRepository.php
│   │   └── CategoryRepository.php
│   ├── DataFixtures/AppFixtures.php
│   ├── Service/DashboardService.php
│   └── Controller/
│       ├── HomeController.php
│       ├── TicketController.php
│       └── UserController.php
└── templates/
    ├── home/dashboard.html.twig
    ├── ticket/index.html.twig
    └── user/index.html.twig
Проверка и ограничения
Реализованные Dashboard и обе страницы с пагинацией проверены вручную в браузере. Миграция применялась успешно, соответствие Doctrine-маппинга и схемы проверялось в ходе разработки.

Новые автоматизированные тесты ЛР №5 (5 unit/integration и 5 функциональных) не выполнялись по решению разработчика. Поэтому требование задания по тестам остаётся невыполненным. Полная регрессионная проверка старых DBAL-форм на новой ORM-базе также отложена. Не следует считать ЛР №5 полностью соответствующей всем формальным критериям без этих проверок.
Документация
Подробный отчёт и AI Log: [`docs/ai/lab-05.md`](docs/ai/lab-05.md).
Git
Из корня репозитория, в ветке lab-05:
git status
git add README.md docs/ai/lab-05.md symfony-app/
git diff --cached --check
git commit -m "feat(lab-05): add Doctrine ORM dashboard pagination and docs"
git push -u origin lab-05
Перед коммитом убедитесь, что секреты .env.local, локальные дампы БД и временные файлы не попали в staging.

Лабораторная работа №6 — безопасность, роли и управление заявками
Шестая лабораторная развивает Symfony-версию IT-SERVICE-DESK: добавлены аутентификация, авторизация, управление доступом и сценарии работы с заявками. Основная предметная модель остаётся неизменной: User, Role, Ticket, Status, Category, Priority, Comment.
Symfony Security
- App\Entity\User реализует интерфейсы пользователя и пароля, хранит хеш пароля, роль и признак активности.
- Вход по email через app_login, выход — app_logout с CSRF-защитой.
- security.yaml включает password hasher, entity provider, main firewall, иерархию ролей и правила access_control.
- UserChecker запрещает вход неактивным пользователям.
- Публичная самостоятельная регистрация не используется как основной способ создания учётных записей: менеджер или администратор создаёт сотрудников через /users/new. Если старый /register ещё присутствует в рабочем дереве, его удаление/перенаправление необходимо проверить отдельно.
Заявки и разграничение доступа
- Пользователь работает со своими обращениями; специалист — со своими и назначенными ему, менеджер/администратор получают расширенный доступ по правилам приложения.
- TicketVoter контролирует операции VIEW, EDIT, CHANGE_STATUS, DELETE.
- Название и описание редактируются через Symfony Form; изменение статуса производится отдельным защищённым действием.
- Удаление отправляется POST-формой с CSRF-токеном и подтверждением на клиенте.
- Список заявок фильтруется по статусу с пагинацией; выбранный фильтр хранится в Session.
Аналитика и интерфейс
- Dashboard поддерживает периоды 7 дней / 30 дней / всё время. Количество пользователей и рейтинги показываются за всё время; показатели заявок зависят от выбранного периода.
- Twig-шаблоны оформлены на Bootstrap 5. Поддерживаются две цветовые схемы Classic и Vice City, адаптивные страницы, форма входа, профиль, пользователи и заявки.
- В Vice City на главной странице предусмотрен векторный фон заката с пальмами.
Ограничения и статус завершения
- В тестовом окружении успешно выполнены Doctrine-миграция, Fixtures и doctrine:schema:validate.
- Старые функциональные PHPUnit-тесты из предыдущих лабораторных требуют адаптации под Symfony Security; последний полный прогон не был успешным (12 тестов, 8 failures, 2 errors).
- Подготовленные тесты безопасности и модель угроз могут храниться в docs/security/ и symfony-app/tests/Functional/, если они добавлены в репозиторий; само их наличие не означает успешного запуска.
- Финальный тег lab-06-final создаётся после окончательной фиксации изменений; в README не утверждается, что он уже опубликован.
Git (после проверки содержимого коммита)
Из корня репозитория:
git switch lab-06
git add README.md
git diff --cached --check
git diff --cached --stat
git commit -m "docs: update README for lab 06 and project security"
git push origin lab-06
Проверяйте список файлов перед коммитом и не добавляйте локальные .env.local и .env.test.local в Git.

### Лабораторная работа №7 — Services и Dependency Injection

- Создание заявок через DTO и Symfony Forms.
- TicketService и CommentService.
- Dependency Injection и autowiring.
- Назначение исполнителей.
- Расширение TicketVoter.
- AJAX-чат внутри заявок.
- JavaScript Fetch API и Polling.
- Расширение пользовательского интерфейса.

[Документация лабораторной №7](docs/ai/lab-07.md)


Лабораторная работа №8 — REST API, FOSRestBundle, Serializer и OpenAPI
В Symfony-версии IT-SERVICE-DESK реализован REST API для категорий, пользователей и заявок. Существующий веб-интерфейс на Twig сохранён. API использует общие репозитории и сервисы приложения, поэтому правила работы с данными не дублируются в HTTP-контроллерах.

Реализованный функционал
- FOSRestBundle: JSON-ответы через view() и handleView(), настройка формата для маршрутов /api.
- Symfony Serializer: группы category:read, user:read, ticket:read; исключение паролей и других закрытых полей из ответов.
- DTO, Symfony Validator, MapQueryString и MapRequestPayload для обработки входных данных.
- Пагинация (page, limit), поиск (search), сортировка (sort), фильтрация заявок по ID статуса (status). Лимит — от 1 до 100, по умолчанию 20.
- Сессионная аутентификация, проверка ролей, TicketVoter, CSRF-токены для POST и PATCH.
- Повторное использование UserCatalog и TicketService, хеширование паролей, проверка допустимых переходов статуса заявки.
- Единый формат ошибок application/problem+json через ApiExceptionSubscriber без stack trace в ответе.
- NelmioApiDocBundle, OpenAPI и Swagger UI: документация 10 основных маршрутов и одного вспомогательного маршрута безопасности.
REST API
Метод	Маршрут	Назначение	Успешный код
GET	/api/categories	Список категорий	200
GET	/api/categories/{id}	Категория по ID	200
GET	/api/users	Список пользователей	200
GET	/api/users/{id}	Пользователь по ID	200
POST	/api/users	Создание пользователя	201
PATCH	/api/users/{id}	Изменение имени и/или email	204
GET	/api/tickets	Список доступных заявок	200
GET	/api/tickets/{id}	Заявка по ID	200
POST	/api/tickets	Создание заявки	201
PATCH	/api/tickets/{id}/status	Изменение статуса	204
GET	/api/csrf-token	Получение CSRF-токена	200


Пример запроса списка: GET /api/tickets?page=1&limit=5&status=1&sort=-createdAt.

Формат списков:
{
  "data": [],
  "meta": {"page": 1, "limit": 20, "total": 0}
}
Безопасность и бизнес-правила
- USER видит свои заявки; TECHNICIAN — свои и назначенные ему; MANAGER и ADMIN — все заявки.
- Изменять статус могут менеджер, администратор и назначенный специалист. Допустимая последовательность: Новая → В работе → Решена → Закрыта. Запрещённый переход возвращает 409.
- Просмотр и редактирование пользователей доступны администратору; создание — менеджеру и администратору. Новая учётная запись получает роль user.
- Для изменяющих запросов требуется заголовок X-CSRF-TOKEN. Вход выполняется через обычную форму /login.
Запуск и документация
Из корня репозитория:
cd symfony-app
composer install
php -S localhost:8000 -t public
Перед запуском необходимо настроить локальное подключение к MariaDB и иметь актуальную схему БД. Секреты не добавляются в Git.

После входа в приложение:
- Swagger UI: http://localhost:8000/api/doc
- OpenAPI JSON: http://localhost:8000/api/doc.json
- Для POST/PATCH в Swagger получить токен через /api/csrf-token и указать его в Authorize (csrfToken); сессионную cookie передаёт браузер при запросах к тому же приложению.
Тестирование
Используется отдельная БД it_service_desk_test. Перед тестами с записью данных необходимо убедиться, что окружение test подключено именно к ней.
php bin/console lint:container
php bin/console doctrine:schema:validate
php bin/console debug:router
php bin/console debug:config fos_rest
php bin/console debug:config nelmio_api_doc
php bin/console nelmio:apidoc:dump --format=json
php bin/phpunit
composer audit
Добавлено 43 функциональных API-теста: 11 для категорий, 15 для пользователей, 17 для заявок. Вместе с 12 предыдущими тестами набор содержит 55 тестов. Успешное прохождение итоговых проверок подтверждено разработчиком; точное число assertions следует смотреть в выводе PHPUnit.

Проверены негативные сценарии: некорректный JSON, неизвестные поля, неподдерживаемый Content-Type, неверные параметры пагинации, дублирование email, недостаточные права, отсутствие CSRF и недопустимые переходы статусов.

Подробный отчёт и AI Log: [lab-08.md](docs/ai/lab-08.md).

Работа ведётся в ветке lab-08. Итоговый тег lab-08-final создаётся после фиксации документации и окончательной проверки.


Лабораторная работа №9 — Загрузка файлов, изображения и Flysystem
Девятая лабораторная расширяет существующую систему технической поддержки: к заявкам можно прикреплять скриншоты ошибок и другие изображения. Вместо товарной сущности из задания используется Ticket, что соответствует предметной области IT-SERVICE-DESK.
Реализованный функционал
- Загрузка JPEG, PNG и WebP размером до 5 МБ и разрешением не более 6000×6000 пикселей.
- Проверка фактического MIME-типа и целостности изображения через Symfony Validator.
- Генерация случайного ключа хранения с расширением, выбранным по серверному MIME-типу.
- Сохранение метаданных в Doctrine ORM: исходное имя, MIME, размер, ширина, высота, SHA-256, дата загрузки, автор и заявка.
- Генерация миниатюр размером до 400×400 пикселей с сохранением пропорций и без увеличения небольших изображений.
- Чтение оригинала и миниатюры через защищённый HTTP-контроллер.
- Удаление обоих файлов и записи из БД; компенсационные операции при сбоях.
- Галерея вложений в карточке заявки, предварительный просмотр через JavaScript, отображение метаданных и подтверждение удаления.
Архитектура и хранение
Компонент	Ответственность
MediaUploadData	DTO и ограничения валидации
MediaUploadType	Symfony Form и CSRF-защита загрузки
MediaStorage	Хранение, SHA-256, миниатюры, чтение, удаление и компенсация ошибок
Media	ORM-сущность метаданных и связи с Ticket и User
MediaVoter	Права на загрузку, просмотр и удаление
MediaController	HTTP-запросы, ответы, проверки доступа


Flysystem использует сервис media.storage. В dev и prod файлы хранятся вне public/; в test применяется Memory Adapter.
symfony-app/var/storage/media/
├── originals/       # оригинальные изображения
└── thumbnails/     # миниатюры с тем же storageKey
HTTP-маршруты
Метод	Маршрут	Назначение
POST	/tickets/{id}/media	Загрузка изображения в заявку
GET	/media/{id}	Просмотр оригинала
GET	/media/{id}?thumbnail=1	Просмотр миниатюры
DELETE	/media/{id}	Удаление изображения


Загрузка и успешное удаление из веб-интерфейса завершаются перенаправлением HTTP 303. HTML-форма удаления использует POST с _method=DELETE и CSRF-токеном. Для просмотра используются потоковые ответы с корректным Content-Type и заголовком X-Content-Type-Options: nosniff.
Безопасность и ограничения
- Пользовательское имя не используется для построения пути хранения. Ключ формируется с помощью random_bytes() и bin2hex().
- Поддельный клиентский MIME, текст и PHP под видом изображения, HTML, SVG, пустые файлы и превышение ограничений проверяются негативными тестами.
- Доступ к изображению зависит от права просмотра связанной заявки; удалить вложение может его автор или администратор при наличии соответствующего доступа.
- Загрузка в закрытые заявки запрещена. CSRF проверяется для изменяющих операций.
- При ошибке загрузки предпринимается попытка удаления созданных файлов; при сбое удаления — восстановления резервных копий. Эти компенсации не являются атомарной транзакцией между БД и файловым хранилищем.
- Отдельный вводный практикум по JavaScript (часть 1) не выполнялся полностью; реализован прикладной предпросмотр изображений и обработка событий в интерфейсе. Основная часть по Flysystem реализована и протестирована.
Основные файлы
symfony-app/
├── config/packages/flysystem.yaml
├── migrations/
├── src/
│   ├── Controller/MediaController.php
│   ├── DTO/MediaUploadData.php
│   ├── Entity/Media.php
│   ├── Form/MediaUploadType.php
│   ├── Security/Voter/MediaVoter.php
│   └── Service/MediaStorage.php
├── templates/ticket/
│   ├── show.html.twig
│   └── media.html.twig
├── public/
│   ├── css/ticket-media.css
│   └── js/ticket-media.js
└── tests/
    ├── Validator/MediaUploadDataTest.php
    ├── Service/MediaStorageTest.php
    └── Controller/MediaControllerTest.php
Тестирование
Набор	Тестов	Результат
MediaUploadDataTest	15	OK
MediaStorageTest	12	OK
MediaControllerTest	15	OK
Новые тесты ЛР №9	42	OK
Все тесты Symfony-приложения	97	OK (974 assertions)


Проверены полный жизненный цикл изображений, уникальность ключей, безопасные пути, SHA-256, миниатюры, сбои записи в Flysystem и БД, восстановление при ошибке удаления, отсутствие физического файла, HTTP 404, HTTP 503, права доступа и CSRF.

Из каталога symfony-app/, после проверки тестовой базы:
php bin/phpunit tests/Validator/MediaUploadDataTest.php --testdox
php bin/phpunit tests/Service/MediaStorageTest.php --testdox
php bin/phpunit tests/Controller/MediaControllerTest.php --testdox
php bin/phpunit --testdox --display-phpunit-notices
php bin/console lint:container
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console doctrine:schema:validate
composer audit
Итог полного запуска:
OK (97 tests, 974 assertions)
Подробный отчёт, архитектура и AI Log: [lab-09.md](docs/ai/lab-09.md).

Работа ведётся в ветке lab-09. Планируемый итоговый тег — lab-09-final после фиксации документации и окончательной проверки.
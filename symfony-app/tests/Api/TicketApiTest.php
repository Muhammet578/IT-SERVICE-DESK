<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\AuthenticatedWebTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class TicketApiTest extends AuthenticatedWebTestCase
{
    // Проверяем получение списка заявок
    public function testTicketsList(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/tickets');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);

        self::assertArrayHasKey('data', $data);
        self::assertArrayHasKey('meta', $data);
        self::assertNotEmpty($data['data']);

        self::assertSame(1, $data['meta']['page']);
        self::assertSame(20, $data['meta']['limit']);
    }

    // Проверяем получение заявки по ID
    public function testTicketById(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/tickets');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);
        $id = $data['data'][0]['id'];

        $client->request('GET', '/api/tickets/' . $id);

        self::assertResponseStatusCodeSame(200);

        $ticket = $this->decodeResponse($client);

        self::assertSame($id, $ticket['id']);
        self::assertArrayHasKey('title', $ticket);
        self::assertArrayHasKey('description', $ticket);
        self::assertArrayHasKey('category', $ticket);
        self::assertArrayHasKey('priority', $ticket);
        self::assertArrayHasKey('status', $ticket);
        self::assertArrayHasKey('createdBy', $ticket);

        // Автор заявки не должен раскрывать личные данные
        self::assertArrayNotHasKey(
            'password',
            $ticket['createdBy']
        );

        self::assertArrayNotHasKey(
            'passwordHash',
            $ticket['createdBy']
        );

        self::assertArrayNotHasKey(
            'email',
            $ticket['createdBy']
        );
    }

    // Проверяем фильтрацию по статусу
    public function testStatusFilter(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/tickets');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);
        $statusId = $data['data'][0]['status']['id'];

        $client->request(
            'GET',
            '/api/tickets?status=' . $statusId
        );

        self::assertResponseStatusCodeSame(200);

        $result = $this->decodeResponse($client);

        self::assertNotEmpty($result['data']);

        foreach ($result['data'] as $ticket) {
            self::assertSame(
                $statusId,
                $ticket['status']['id']
            );
        }
    }

    // Проверяем доступ к несуществующей заявке
    public function testTicketNotFound(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/tickets/999999');

        $this->assertApiError($client, 404);
    }

    // Проверяем запрос без авторизации
    public function testUnauthorizedAccess(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/tickets');

        $this->assertApiError($client, 401);
    }

    // Обычный пользователь не может открыть чужую заявку
    public function testForeignTicketAccessDenied(): void
    {
        $email = 'employee11@example.test';

        $client = $this->createAuthenticatedClient($email);

        $ticketId = $this->connection()->fetchOne(
            'SELECT id FROM tickets
             WHERE created_by <> (
                 SELECT id FROM users WHERE email = ?
             )
             LIMIT 1',
            [$email]
        );

        self::assertNotFalse($ticketId);

        $client->request(
            'GET',
            '/api/tickets/' . $ticketId
        );

        $this->assertApiError($client, 403);
    }

    // Проверяем полный жизненный цикл заявки
    public function testTicketLifecycle(): void
    {
        $client = $this->createAdminClient();
        $token = $this->getCsrfToken($client);

        $payload = $this->createTicketPayload();

        // Получаем реальные ID статусов из базы
        $statuses = $this->connection()->fetchAllKeyValue(
            'SELECT name, id FROM statuses'
        );

        try {
            // Создаём новую заявку
            $client->jsonRequest(
                'POST',
                '/api/tickets',
                $payload,
                ['HTTP_X_CSRF_TOKEN' => $token]
            );

            self::assertResponseStatusCodeSame(201);

            $created = $this->decodeResponse($client);

            self::assertArrayHasKey('id', $created);

            $id = $created['id'];

            // Проверяем начальный статус
            $client->request('GET', '/api/tickets/' . $id);

            self::assertResponseStatusCodeSame(200);

            $ticket = $this->decodeResponse($client);

            self::assertSame(
                'Новая',
                $ticket['status']['name']
            );

            // Запрещаем переход Новая -> Закрыта
            $this->changeStatus(
                $client,
                $id,
                (int) $statuses['Закрыта'],
                $token
            );

            $this->assertApiError($client, 409);

            // Проверяем допустимый переход Новая -> В работе
            $this->changeStatus(
                $client,
                $id,
                (int) $statuses['В работе'],
                $token
            );

            self::assertResponseStatusCodeSame(204);

            // Проверяем несуществующий статус
            $this->changeStatus(
                $client,
                $id,
                999999,
                $token
            );

            $this->assertApiError($client, 422);

            // В работе -> Решена
            $this->changeStatus(
                $client,
                $id,
                (int) $statuses['Решена'],
                $token
            );

            self::assertResponseStatusCodeSame(204);

            // Решена -> Закрыта
            $this->changeStatus(
                $client,
                $id,
                (int) $statuses['Закрыта'],
                $token
            );

            self::assertResponseStatusCodeSame(204);

            // Закрытую заявку нельзя вернуть в начальный статус
            $this->changeStatus(
                $client,
                $id,
                (int) $statuses['Новая'],
                $token
            );

            $this->assertApiError($client, 409);

            // Проверяем итоговое состояние заявки
            $client->request('GET', '/api/tickets/' . $id);

            self::assertResponseStatusCodeSame(200);

            $ticket = $this->decodeResponse($client);

            self::assertSame(
                'Закрыта',
                $ticket['status']['name']
            );
        } finally {
            // Удаляем созданную тестовую заявку
            $this->connection()->delete('tickets', [
                'title' => $payload['title'],
            ]);
        }
    }

    // Пользователь создаёт заявку, но не может менять её статус
    public function testRegularUserPermissions(): void
    {
        $client = $this->createAuthenticatedClient(
            'employee11@example.test'
        );

        $token = $this->getCsrfToken($client);
        $payload = $this->createTicketPayload();

        $userId = (int) $this->connection()->fetchOne(
            'SELECT id FROM users WHERE email = ?',
            ['employee11@example.test']
        );

        $statusId = (int) $this->connection()->fetchOne(
            'SELECT id FROM statuses WHERE name = ?',
            ['В работе']
        );

        try {
            $client->jsonRequest(
                'POST',
                '/api/tickets',
                $payload,
                ['HTTP_X_CSRF_TOKEN' => $token]
            );

            self::assertResponseStatusCodeSame(201);

            $created = $this->decodeResponse($client);
            $id = $created['id'];

            // Пользователь может просматривать свою заявку
            $client->request('GET', '/api/tickets/' . $id);

            self::assertResponseStatusCodeSame(200);

            $ticket = $this->decodeResponse($client);

            self::assertSame(
                $userId,
                $ticket['createdBy']['id']
            );

            // В списке не должно быть чужих заявок
            $client->request(
                'GET',
                '/api/tickets?limit=100&sort=-id'
            );

            self::assertResponseStatusCodeSame(200);

            $result = $this->decodeResponse($client);

            self::assertNotEmpty($result['data']);

            foreach ($result['data'] as $item) {
                self::assertSame(
                    $userId,
                    $item['createdBy']['id']
                );
            }

            // Изменять статус обычному пользователю запрещено
            $this->changeStatus(
                $client,
                $id,
                $statusId,
                $token
            );

            $this->assertApiError($client, 403);
        } finally {
            $this->connection()->delete('tickets', [
                'title' => $payload['title'],
            ]);
        }
    }

    // Проверяем обязательность CSRF-защиты
    public function testMissingCsrfToken(): void
    {
        $client = $this->createAdminClient();
        $payload = $this->createTicketPayload();

        try {
            $client->jsonRequest(
                'POST',
                '/api/tickets',
                $payload
            );

            $this->assertApiError($client, 403);
        } finally {
            $this->connection()->delete('tickets', [
                'title' => $payload['title'],
            ]);
        }
    }

    // Проверяем некорректные параметры списка
    #[DataProvider('invalidQueryProvider')]
    public function testInvalidQuery(string $query): void
    {
        $client = $this->createAdminClient();

        $client->request(
            'GET',
            '/api/tickets?' . $query
        );

        $this->assertApiError($client, 422);
    }

    public static function invalidQueryProvider(): array
    {
        return [
            'Неизвестный статус' => ['status=999999'],
            'Слишком большой лимит' => ['limit=100000'],
            'Отрицательная страница' => ['page=-1'],
        ];
    }

    // Проверяем валидацию при создании заявки
    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayload(array $changes): void
    {
        $client = $this->createAdminClient();
        $token = $this->getCsrfToken($client);

        $payload = $this->createTicketPayload();

        $payload = array_replace($payload, $changes);

        $client->jsonRequest(
            'POST',
            '/api/tickets',
            $payload,
            ['HTTP_X_CSRF_TOKEN' => $token]
        );

        $this->assertApiError($client, 422);
    }

    public static function invalidPayloadProvider(): array
    {
        return [
            'Пустое название' => [
                ['title' => ''],
            ],
            'Пустое описание' => [
                ['description' => ''],
            ],
            'Неизвестная категория' => [
                ['categoryId' => 999999],
            ],
            'Неизвестный приоритет' => [
                ['priorityId' => 999999],
            ],
            'Отрицательный ID категории' => [
                ['categoryId' => -1],
            ],
        ];
    }

    // Формируем корректные данные для создания заявки
    private function createTicketPayload(): array
    {
        $categoryId = $this->connection()->fetchOne(
            'SELECT id FROM categories ORDER BY id LIMIT 1'
        );

        $priorityId = $this->connection()->fetchOne(
            'SELECT id FROM priorities ORDER BY id LIMIT 1'
        );

        self::assertNotFalse($categoryId);
        self::assertNotFalse($priorityId);

        return [
            'title' => 'API Test Ticket '
                . bin2hex(random_bytes(6)),
            'description' => 'Автоматическая проверка REST API',
            'categoryId' => (int) $categoryId,
            'priorityId' => (int) $priorityId,
        ];
    }

    // Отправляем запрос изменения статуса
    private function changeStatus(
        KernelBrowser $client,
        int $ticketId,
        int $statusId,
        string $token
    ): void {
        $client->jsonRequest(
            'PATCH',
            '/api/tickets/' . $ticketId . '/status',
            ['statusId' => $statusId],
            ['HTTP_X_CSRF_TOKEN' => $token]
        );
    }

    // Получаем CSRF-токен текущей сессии
    private function getCsrfToken(
        KernelBrowser $client
    ): string {
        $client->request('GET', '/api/csrf-token');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);

        self::assertArrayHasKey('token', $data);

        return $data['token'];
    }

    // Проверяем единый формат ошибок
    private function assertApiError(
        KernelBrowser $client,
        int $status
    ): void {
        self::assertResponseStatusCodeSame($status);

        $error = $this->decodeResponse($client);

        self::assertSame($status, $error['status']);

        self::assertArrayHasKey('type', $error);
        self::assertArrayHasKey('title', $error);
        self::assertArrayHasKey('detail', $error);
        self::assertArrayHasKey('errors', $error);

        // Проверяем отсутствие технических данных
        self::assertArrayNotHasKey('trace', $error);
        self::assertArrayNotHasKey('class', $error);
    }

    // Получаем подключение к тестовой базе данных
    private function connection(): Connection
    {
        return static::getContainer()
            ->get('doctrine')
            ->getManager()
            ->getConnection();
    }

    // Преобразуем JSON-ответ в PHP-массив
    private function decodeResponse(
        KernelBrowser $client
    ): array {
        return json_decode(
            $client->getResponse()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }
}

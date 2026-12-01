<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\AuthenticatedWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class UserApiTest extends AuthenticatedWebTestCase
{
    // Проверяем список пользователей
    public function testUsersList(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/users');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);

        self::assertNotEmpty($data['data']);
        self::assertArrayHasKey('meta', $data);

        // Пароли не должны попадать в JSON
        foreach ($data['data'] as $user) {
            self::assertArrayNotHasKey('password', $user);
            self::assertArrayNotHasKey('passwordHash', $user);
        }
    }

    // Проверяем получение пользователя по ID
    public function testUserById(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/users');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);
        $id = $data['data'][0]['id'];

        $client->request('GET', '/api/users/' . $id);

        self::assertResponseStatusCodeSame(200);

        $user = $this->decodeResponse($client);

        self::assertSame($id, $user['id']);
        self::assertArrayHasKey('name', $user);
        self::assertArrayHasKey('email', $user);
        self::assertArrayHasKey('role', $user);
        self::assertArrayNotHasKey('password', $user);
        self::assertArrayNotHasKey('passwordHash', $user);
    }

    // Проверяем несуществующего пользователя
    public function testUserNotFound(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/users/999999');

        $this->assertApiError($client, 404);
    }

    // Проверяем доступ без авторизации
    public function testUnauthorizedAccess(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/users');

        $this->assertApiError($client, 401);
    }

    // Обычный пользователь не может просматривать список
    public function testAccessDenied(): void
    {
        $client = $this->createAuthenticatedClient(
            'employee11@example.test'
        );

        $client->request('GET', '/api/users');

        $this->assertApiError($client, 403);
    }

    // Проверяем создание и частичное обновление
    public function testCreateAndUpdateUser(): void
    {
        $client = $this->createAdminClient();
        $token = $this->getCsrfToken($client);

        // Уникальный email для каждого запуска теста
        $email = 'api-' . bin2hex(random_bytes(6))
            . '@example.test';

        try {
            $client->jsonRequest(
                'POST',
                '/api/users',
                [
                    'name' => 'API Test User',
                    'email' => $email,
                    'password' => 'TestPassword123',
                ],
                ['HTTP_X_CSRF_TOKEN' => $token]
            );

            self::assertResponseStatusCodeSame(201);

            $data = $this->decodeResponse($client);

            self::assertArrayHasKey('id', $data);

            $id = $data['id'];

            // Проверяем созданного пользователя
            $client->request('GET', '/api/users/' . $id);

            self::assertResponseStatusCodeSame(200);

            $user = $this->decodeResponse($client);

            self::assertSame($email, $user['email']);
            self::assertSame('user', $user['role']['name']);
            self::assertArrayNotHasKey('password', $user);
            self::assertArrayNotHasKey('passwordHash', $user);

            // Изменяем только имя пользователя
            $client->jsonRequest(
                'PATCH',
                '/api/users/' . $id,
                ['name' => 'Updated API User'],
                ['HTTP_X_CSRF_TOKEN' => $token]
            );

            self::assertResponseStatusCodeSame(204);

            // Проверяем сохранение изменений
            $client->request('GET', '/api/users/' . $id);

            self::assertResponseStatusCodeSame(200);

            $updated = $this->decodeResponse($client);

            self::assertSame(
                'Updated API User',
                $updated['name']
            );

            self::assertSame($email, $updated['email']);
        } finally {
            // Удаляем созданную тестовую запись
            static::getContainer()
                ->get('doctrine')
                ->getManager()
                ->getConnection()
                ->delete('users', ['email' => $email]);
        }
    }

    // Проверяем защиту от дублирования email
    public function testDuplicateEmail(): void
    {
        $client = $this->createAdminClient();
        $token = $this->getCsrfToken($client);

        $client->jsonRequest(
            'POST',
            '/api/users',
            [
                'name' => 'Duplicate User',
                'email' => 'employee01@example.test',
                'password' => 'TestPassword123',
            ],
            ['HTTP_X_CSRF_TOKEN' => $token]
        );

        $this->assertApiError($client, 409);
    }

    // Проверяем обязательность CSRF-токена
    public function testMissingCsrfToken(): void
    {
        $client = $this->createAdminClient();

        $client->jsonRequest(
            'POST',
            '/api/users',
            [
                'name' => 'CSRF Test User',
                'email' => 'csrf-test@example.test',
                'password' => 'TestPassword123',
            ]
        );

        $this->assertApiError($client, 403);
    }

    // Проверяем различные некорректные JSON-запросы
    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayload(
        string $payload,
        string $contentType,
        int $expectedStatus
    ): void {
        $client = $this->createAdminClient();
        $token = $this->getCsrfToken($client);

        $client->request(
            'POST',
            '/api/users',
            [],
            [],
            [
                'CONTENT_TYPE' => $contentType,
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_CSRF_TOKEN' => $token,
            ],
            $payload
        );

        $this->assertApiError(
            $client,
            $expectedStatus
        );
    }

    public static function invalidPayloadProvider(): array
    {
        return [
            'Пустое имя' => [
                '{"name":"","email":"test@example.test","password":"Password123"}',
                'application/json',
                422,
            ],

            'Некорректный email' => [
                '{"name":"Test User","email":"incorrect","password":"Password123"}',
                'application/json',
                422,
            ],

            'Короткий пароль' => [
                '{"name":"Test User","email":"test@example.test","password":"123"}',
                'application/json',
                422,
            ],

            'Пустой JSON' => [
                '{}',
                'application/json',
                422,
            ],

            'Повреждённый JSON' => [
                '{"name":',
                'application/json',
                400,
            ],

            'Лишнее поле role' => [
                '{"name":"Test User","email":"test@example.test","password":"Password123","role":"admin"}',
                'application/json',
                400,
            ],

            'Неправильный Content-Type' => [
                '{"name":"Test User"}',
                'text/plain',
                415,
            ],
        ];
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

    // Проверяем единый формат ошибок API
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

        // Технические подробности не раскрываются
        self::assertArrayNotHasKey('trace', $error);
        self::assertArrayNotHasKey('class', $error);
    }

    // Преобразуем JSON в PHP-массив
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

<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\AuthenticatedWebTestCase;
use Doctrine\DBAL\Connection;

final class FrontendSandboxControllerTest extends AuthenticatedWebTestCase
{
    // Проверяем страницу AJAX и наличие необходимых элементов.
    public function testAjaxPage(): void
    {
        $client = $this->createAuthenticatedClient(
            'employee11@example.test'
        );

        $crawler = $client->request('GET', '/sandbox/ajax');

        self::assertResponseIsSuccessful();

        self::assertSelectorExists('#search-form');
        self::assertSelectorExists('#create-form');
        self::assertSelectorExists('#ticket-list');
        self::assertSelectorExists('#ticket-count');

        self::assertSelectorExists(
            '#search-form button[disabled]'
        );

        self::assertSelectorExists(
            '#create-form button[disabled]'
        );

        self::assertGreaterThan(
            1,
            $crawler->filter('#ticket-category option')->count()
        );

        self::assertGreaterThan(
            1,
            $crawler->filter('#ticket-priority option')->count()
        );

        $token = $crawler
            ->filter('#create-form')
            ->attr('data-csrf-token');

        self::assertNotEmpty($token);

        // Страница с CSRF-токеном не должна кэшироваться.
        self::assertTrue(
            $client->getResponse()->headers
                ->hasCacheControlDirective('no-store')
        );
    }

    // Неавторизованный пользователь не может открыть страницу.
    public function testUnauthorizedAccess(): void
    {
        $client = static::createClient();

        $client->request('GET', '/sandbox/ajax');

        self::assertTrue(
            $client->getResponse()->isRedirect()
        );

        self::assertSame(
            '/login',
            parse_url(
                (string) $client->getResponse()->headers->get('Location'),
                PHP_URL_PATH
            )
        );
    }

    // Проверяем создание заявки с токеном из AJAX-страницы.
    public function testCreateTicketFromAjaxPage(): void
    {
        $client = $this->createAuthenticatedClient(
            'employee11@example.test'
        );

        $crawler = $client->request('GET', '/sandbox/ajax');

        self::assertResponseStatusCodeSame(200);

        $token = $crawler
            ->filter('#create-form')
            ->attr('data-csrf-token');

        self::assertNotEmpty($token);

        $payload = $this->createTicketPayload();

        try {
            $client->jsonRequest(
                'POST',
                '/api/tickets',
                $payload,
                ['HTTP_X_CSRF_TOKEN' => $token]
            );

            self::assertResponseStatusCodeSame(201);

            $created = json_decode(
                $client->getResponse()->getContent(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            self::assertArrayHasKey('id', $created);

            // Проверяем, что заявка действительно сохранена.
            $ticket = $this->connection()->fetchAssociative(
                'SELECT id, title FROM tickets WHERE id = ?',
                [$created['id']]
            );

            self::assertIsArray($ticket);
            self::assertSame($payload['title'], $ticket['title']);

            // Ищем созданную заявку через существующий API.
            $client->request(
                'GET',
                '/api/tickets?' . http_build_query([
                    'search' => $payload['title'],
                    'page' => 1,
                    'limit' => 10,
                ])
            );

            self::assertResponseStatusCodeSame(200);

            $result = json_decode(
                $client->getResponse()->getContent(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            self::assertCount(1, $result['data']);

            self::assertSame(
                $created['id'],
                $result['data'][0]['id']
            );
        } finally {
            // Очищаем тестовую базу после проверки.
            $this->connection()->delete('tickets', [
                'title' => $payload['title'],
            ]);
        }
    }

    // Проверяем отклонение запроса с неправильным CSRF-токеном.
    public function testInvalidCsrfToken(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/sandbox/ajax');

        self::assertResponseStatusCodeSame(200);

        $payload = $this->createTicketPayload();

        try {
            $client->jsonRequest(
                'POST',
                '/api/tickets',
                $payload,
                ['HTTP_X_CSRF_TOKEN' => 'invalid-token']
            );

            self::assertResponseStatusCodeSame(403);

            // Запись не должна появиться в базе данных.
            $count = $this->connection()->fetchOne(
                'SELECT COUNT(*) FROM tickets WHERE title = ?',
                [$payload['title']]
            );

            self::assertSame(0, (int) $count);
        } finally {
            $this->connection()->delete('tickets', [
                'title' => $payload['title'],
            ]);
        }
    }

    // Формируем уникальные тестовые данные.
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
            'title' => 'AJAX Test Ticket ' . bin2hex(random_bytes(6)),
            'description' => 'Проверка создания заявки через AJAX',
            'categoryId' => (int) $categoryId,
            'priorityId' => (int) $priorityId,
        ];
    }

    private function connection(): Connection
    {
        return static::getContainer()
            ->get('doctrine')
            ->getManager()
            ->getConnection();
    }
}

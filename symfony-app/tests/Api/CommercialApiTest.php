<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\Customer;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CommercialApiTest extends WebTestCase
{
    // Проверяем получение списка клиентов
    public function testCustomersList(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $client->request('GET', '/api/customers');

        self::assertResponseIsSuccessful();

        $data = $this->decodeResponse($client);

        self::assertArrayHasKey('data', $data);
        self::assertArrayHasKey('meta', $data);
        self::assertIsArray($data['data']);
        self::assertSame(1, $data['meta']['page']);
        self::assertSame(20, $data['meta']['limit']);
    }

    // Проверяем каталог услуг
    public function testServicesList(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $client->request('GET', '/api/services');

        self::assertResponseIsSuccessful();

        $data = $this->decodeResponse($client);

        self::assertArrayHasKey('data', $data);
        self::assertArrayHasKey('meta', $data);
        self::assertIsArray($data['data']);
    }

    public function testManagerAccess(): void
    {
        $client = $this->createAuthenticatedClient('manager');

        $client->request('GET', '/api/customers');

        self::assertResponseIsSuccessful();
    }

    public static function protectedEndpoints(): iterable
    {
        yield 'Клиенты' => ['/api/customers'];
        yield 'IT-услуги' => ['/api/services'];
        yield 'Финансы заявки' => ['/api/tickets/1/commercial'];
    }

    // Неавторизованный пользователь не получает данные
    #[DataProvider('protectedEndpoints')]
    public function testUnauthorizedAccess(string $url): void
    {
        $client = $this->createAuthenticatedClient();

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(401);
    }

    // Обычному пользователю запрещён доступ к коммерции
    #[DataProvider('protectedEndpoints')]
    public function testRegularUserAccessDenied(string $url): void
    {
        $client = $this->createAuthenticatedClient('user');

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(403);
    }

    public static function invalidQueries(): iterable
    {
        yield 'Отрицательная страница' => [
            '/api/customers?page=-1'
        ];

        yield 'Некорректный статус' => [
            '/api/services?status=unknown'
        ];

        yield 'Слишком большая страница' => [
            '/api/services?page=100001'
        ];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQuery(string $url): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(400);
    }

    public function testCustomerNotFound(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $client->request(
            'GET',
            '/api/customers/2147483647'
        );

        self::assertResponseStatusCodeSame(404);
    }

    public function testServiceNotFound(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $client->request(
            'GET',
            '/api/services/2147483647'
        );

        self::assertResponseStatusCodeSame(404);
    }

    // Создание клиента без CSRF-токена запрещено
    public function testMissingCsrfToken(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $client->jsonRequest(
            'POST',
            '/api/customers',
            [
                'name' => 'Тестовый клиент без токена',
            ]
        );

        self::assertResponseStatusCodeSame(403);
    }

    public function testInvalidCustomerPayload(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $token = $this->getCsrfToken($client);

        $client->jsonRequest(
            'POST',
            '/api/customers',
            [
                'name' => '',
                'email' => 'invalid-email',
            ],
            [
                'HTTP_X_CSRF_TOKEN' => $token,
            ]
        );

        self::assertResponseStatusCodeSame(400);
    }

    // Полный цикл создания и получения клиента
    public function testCreateAndShowCustomer(): void
    {
        $client = $this->createAuthenticatedClient('admin');

        $token = $this->getCsrfToken($client);

        $name = 'API Client ' . bin2hex(random_bytes(6));

        try {
            $client->jsonRequest(
                'POST',
                '/api/customers',
                [
                    'name' => $name,
                    'companyName' => 'Тестовая компания',
                    'email' => 'commercial-test@example.com',
                    'phone' => '+79991234567',
                ],
                [
                    'HTTP_X_CSRF_TOKEN' => $token,
                ]
            );

            self::assertResponseStatusCodeSame(201);

            $data = $this->decodeResponse($client);

            self::assertArrayHasKey('id', $data);
            self::assertSame($name, $data['name']);
            self::assertTrue($data['isActive']);

            $client->request(
                'GET',
                '/api/customers/' . $data['id']
            );

            self::assertResponseIsSuccessful();

            $saved = $this->decodeResponse($client);

            self::assertSame($data['id'], $saved['id']);
            self::assertSame($name, $saved['name']);
        } finally {
            // Удаляем созданные тестовые данные
            $em = self::getContainer()->get(
                EntityManagerInterface::class
            );

            $customer = $em
                ->getRepository(Customer::class)
                ->findOneBy(['name' => $name]);

            if ($customer !== null) {
                $em->remove($customer);
                $em->flush();
            }
        }
    }

    // Создаём HTTP-клиент с необходимой ролью
    private function createAuthenticatedClient(
        ?string $role = null
    ): KernelBrowser {
        $client = self::createClient();

        $em = self::getContainer()->get(
            EntityManagerInterface::class
        );

        $database = (string) $em->getConnection()
            ->fetchOne('SELECT DATABASE()');

        self::assertStringContainsString(
            'test',
            strtolower($database),
            'Требуется отдельная тестовая БД.'
        );

        if ($role === null) {
            return $client;
        }

        $users = $em->getRepository(User::class)->findAll();

        foreach ($users as $user) {
            if (
                $user->isActive()
                && $user->getRole()->getName() === $role
            ) {
                $client->loginUser($user);

                return $client;
            }
        }

        self::fail(
            sprintf(
                'Не найден активный тестовый пользователь с ролью %s.',
                $role
            )
        );
    }

    // Получаем CSRF через существующий API
    private function getCsrfToken(
        KernelBrowser $client
    ): string {
        $client->request('GET', '/api/csrf-token');

        self::assertResponseIsSuccessful();

        $data = $this->decodeResponse($client);

        $token = $data['token']
            ?? $data['csrfToken']
            ?? null;

        self::assertIsString($token);
        self::assertNotEmpty($token);

        return $token;
    }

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

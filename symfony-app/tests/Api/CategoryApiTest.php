<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\AuthenticatedWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class CategoryApiTest extends AuthenticatedWebTestCase
{
    // Проверяем получение списка категорий
    public function testCategoriesList(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/categories');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);

        self::assertArrayHasKey('data', $data);
        self::assertArrayHasKey('meta', $data);
        self::assertNotEmpty($data['data']);

        self::assertSame(1, $data['meta']['page']);
        self::assertSame(20, $data['meta']['limit']);
    }

    // Проверяем получение отдельной категории
    public function testCategoryById(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/categories');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);
        self::assertNotEmpty($data['data']);

        $id = $data['data'][0]['id'];

        $client->request('GET', '/api/categories/' . $id);

        self::assertResponseStatusCodeSame(200);

        $category = $this->decodeResponse($client);

        self::assertSame($id, $category['id']);
        self::assertArrayHasKey('name', $category);

        // Проверяем ограничение полей сериализации
        self::assertArrayNotHasKey('createdAt', $category);
    }

    // Проверяем пагинацию
    public function testPagination(): void
    {
        $client = $this->createAdminClient();

        $client->request(
            'GET',
            '/api/categories?page=1&limit=1'
        );

        self::assertResponseStatusCodeSame(200);

        $firstPage = $this->decodeResponse($client);

        $client->request(
            'GET',
            '/api/categories?page=2&limit=1'
        );

        self::assertResponseStatusCodeSame(200);

        $secondPage = $this->decodeResponse($client);

        self::assertCount(1, $firstPage['data']);
        self::assertCount(1, $secondPage['data']);

        self::assertSame(2, $secondPage['meta']['page']);
        self::assertSame(1, $secondPage['meta']['limit']);

        self::assertNotSame(
            $firstPage['data'][0]['id'],
            $secondPage['data'][0]['id']
        );
    }

    // Проверяем поиск по названию категории
    public function testSearch(): void
    {
        $client = $this->createAdminClient();

        $client->request('GET', '/api/categories');

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);
        self::assertNotEmpty($data['data']);

        $name = $data['data'][0]['name'];

        $client->request(
            'GET',
            '/api/categories?search=' . urlencode($name)
        );

        self::assertResponseStatusCodeSame(200);

        $result = $this->decodeResponse($client);

        self::assertNotEmpty($result['data']);

        foreach ($result['data'] as $category) {
            self::assertStringContainsString(
                $name,
                $category['name']
            );
        }
    }

    // Проверяем сортировку по убыванию ID
    public function testSorting(): void
    {
        $client = $this->createAdminClient();

        $client->request(
            'GET',
            '/api/categories?sort=-id'
        );

        self::assertResponseStatusCodeSame(200);

        $data = $this->decodeResponse($client);

        $ids = array_column($data['data'], 'id');

        self::assertGreaterThan(1, count($ids));

        $expected = $ids;
        rsort($expected);

        self::assertSame($expected, $ids);
    }

    // Проверяем некорректные параметры запроса
    #[DataProvider('invalidQueryProvider')]
    public function testInvalidQuery(string $query): void
    {
        $client = $this->createAdminClient();

        $client->request(
            'GET',
            '/api/categories?' . $query
        );

        self::assertResponseStatusCodeSame(422);

        $error = $this->decodeResponse($client);

        self::assertSame(422, $error['status']);
        self::assertArrayHasKey('detail', $error);
        self::assertArrayHasKey('errors', $error);

        // Проверяем отсутствие технической информации
        self::assertArrayNotHasKey('trace', $error);
        self::assertArrayNotHasKey('class', $error);
    }

    public static function invalidQueryProvider(): array
    {
        return [
            'Слишком большой лимит' => ['limit=100000'],
            'Отрицательная страница' => ['page=-1'],
            'Нулевой лимит' => ['limit=0'],
            'Недопустимая сортировка' => ['sort=unknown'],
        ];
    }

    // Проверяем запрос несуществующей категории
    public function testCategoryNotFound(): void
    {
        $client = $this->createAdminClient();

        $client->request(
            'GET',
            '/api/categories/999999'
        );

        self::assertResponseStatusCodeSame(404);

        $error = $this->decodeResponse($client);

        self::assertSame(404, $error['status']);
        self::assertArrayNotHasKey('trace', $error);
    }

    // Проверяем доступ без авторизации
    public function testUnauthorizedAccess(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/categories');

        self::assertResponseStatusCodeSame(401);

        $error = $this->decodeResponse($client);

        self::assertSame(401, $error['status']);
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

<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    public function testHealthCheckSuccess(): void
    {
        $client = static::createClient();

        // Имитируем доступную базу данных
        $connection = $this->createMock(Connection::class);

        $connection->expects(self::once())
            ->method('fetchOne')
            ->with('SELECT 1')
            ->willReturn(1);

        static::getContainer()->set(
            Connection::class,
            $connection
        );

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);

        $data = json_decode(
            $client->getResponse()->getContent(),
            true
        );

        self::assertSame('ok', $data['status']);
        self::assertSame('IT-SERVICE-DESK', $data['application']);
        self::assertSame('up', $data['database']);

        self::assertTrue(
            $client->getResponse()
                ->headers->hasCacheControlDirective('no-store')
        );
    }

    public function testHealthCheckDatabaseUnavailable(): void
    {
        $client = static::createClient();

        // Имитируем ошибку подключения к БД
        $exception = new class('Database unavailable')
        extends \RuntimeException implements Exception {};

        $connection = $this->createMock(Connection::class);

        $connection->expects(self::once())
            ->method('fetchOne')
            ->with('SELECT 1')
            ->willThrowException($exception);

        static::getContainer()->set(
            Connection::class,
            $connection
        );

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(503);

        $data = json_decode(
            $client->getResponse()->getContent(),
            true
        );

        self::assertSame('error', $data['status']);
        self::assertSame('IT-SERVICE-DESK', $data['application']);
        self::assertSame('down', $data['database']);

        // Внутренние ошибки не должны попадать в ответ
        self::assertStringNotContainsString(
            'Database unavailable',
            $client->getResponse()->getContent()
        );

        self::assertTrue(
            $client->getResponse()
                ->headers->hasCacheControlDirective('no-store')
        );
    }
}

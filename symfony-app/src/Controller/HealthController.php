<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;    

final class HealthController extends AbstractController
{
    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function index(
        Connection $connection,
        LoggerInterface $logger
    ): JsonResponse
    {
        try {
            // Проверяем доступность базы данных
            $connection->fetchOne('SELECT 1');

            return $this->json([
                'status' => 'ok',
                'application' => 'IT-SERVICE-DESK',
                'database' => 'up',
            ], Response::HTTP_OK, [
                'Cache-Control' => 'no-store',
            ]);
        } catch (Exception $exception) {
            $logger->error('Health check failed: database unavailable');
            // Не раскрываем внутренние ошибки приложения
            return $this->json([
                'status' => 'error',
                'application' => 'IT-SERVICE-DESK',
                'database' => 'down',
            ], Response::HTTP_SERVICE_UNAVAILABLE, [
                'Cache-Control' => 'no-store',
            ]);
        }
    }
}

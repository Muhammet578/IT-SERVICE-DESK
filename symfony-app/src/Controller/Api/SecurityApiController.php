<?php

declare(strict_types=1);

namespace App\Controller\Api;

use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'Security')]
final class SecurityApiController extends AbstractController
{
    #[Route(
        '/api/csrf-token',
        name: 'api_csrf_token',
        methods: ['GET']
    )]
    #[IsGranted('ROLE_USER')]

    #[OA\Get(
        summary: 'Получение CSRF-токена',
        description: 'Возвращает токен текущей сессии для выполнения POST и PATCH запросов.'
    )]

    #[OA\Response(
        response: 200,
        description: 'CSRF-токен успешно получен',
        content: new OA\JsonContent(
            required: ['token'],
            properties: [
                new OA\Property(
                    property: 'token',
                    type: 'string',
                    example: 'csrf-token-example'
                )
            ],
            type: 'object'
        )
    )]

    #[OA\Response(
        response: 401,
        description: 'Необходимо авторизоваться',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 403,
        description: 'Доступ запрещён',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    public function token(
        CsrfTokenManagerInterface $tokenManager
    ): JsonResponse {
        // Генерируем токен для изменяющих API-запросов
        return $this->json([
            'token' => $tokenManager
                ->getToken('api_write')
                ->getValue(),
        ], 200, [
            // Запрещаем кеширование токена
            'Cache-Control' => 'no-store',
        ]);
    }
}

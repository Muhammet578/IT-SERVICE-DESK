<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class SecurityApiController extends AbstractController
{
    #[Route('/api/csrf-token', name: 'api_csrf_token', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function token(
        CsrfTokenManagerInterface $tokenManager
    ): JsonResponse {
        return $this->json([
            'token' => $tokenManager->getToken('api_write')->getValue(),
        ], 200, [
            'Cache-Control' => 'no-store',
        ]);
    }
}

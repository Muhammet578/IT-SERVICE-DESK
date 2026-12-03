<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Priority;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class FrontendSandboxController extends AbstractController
{
    #[Route('/sandbox/ajax', name: 'sandbox_ajax', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(
        CategoryRepository $categoryRepository,
        EntityManagerInterface $entityManager
    ): Response {
        // Получаем категории и приоритеты из базы данных.
        $categories = $categoryRepository->findBy([], ['name' => 'ASC']);

        $priorities = $entityManager
            ->getRepository(Priority::class)
            ->findBy([], ['level' => 'ASC']);

        // Передаём справочники в Twig-шаблон.
        $response = $this->render('sandbox/ajax.html.twig', [
            'categories' => $categories,
            'priorities' => $priorities,
        ]);

        // Запрещаем кэширование страницы с CSRF-токеном.
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\DTO\CommentCreateData;
use App\Entity\Comment;
use App\Entity\User;
use App\Form\CommentCreateType;
use App\Repository\CommentRepository;
use App\Repository\TicketRepository;
use App\Security\Voter\TicketVoter;
use App\Service\CommentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CommentController extends AbstractController
{
    // Получение комментариев заявки
    #[Route(
        '/tickets/{id}/comments',
        name: 'app_ticket_comments',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['GET']
    )]
    public function index(
        int $id,
        TicketRepository $ticketRepository,
        CommentRepository $commentRepository
    ): JsonResponse {
        $ticket = $ticketRepository->find($id);

        if ($ticket === null) {
            return $this->json([
                'error' => 'Заявка не найдена.',
            ], 404);
        }

        // Проверяем право просмотра заявки
        $this->denyAccessUnlessGranted(
            TicketVoter::VIEW,
            $ticket
        );

        $comments = $commentRepository->findByTicket($ticket);

        $user = $this->getUser();

        // Преобразуем комментарии в массивы
        $result = [];

        foreach ($comments as $comment) {
            $result[] = $this->serializeComment(
                $comment,
                $user instanceof User ? $user : null
            );
        }

        return $this->json([
            'comments' => $result,
            'canComment' => $this->isGranted(
                TicketVoter::COMMENT,
                $ticket
            ),
        ], 200, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    // Создание нового комментария
    #[Route(
        '/tickets/{id}/comments',
        name: 'app_ticket_comments_create',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['POST']
    )]
    public function create(
        int $id,
        Request $request,
        TicketRepository $ticketRepository,
        CommentService $commentService
    ): JsonResponse {
        $ticket = $ticketRepository->find($id);

        if ($ticket === null) {
            return $this->json([
                'error' => 'Заявка не найдена.',
            ], 404);
        }

        // Проверяем право отправки сообщения
        $this->denyAccessUnlessGranted(
            TicketVoter::COMMENT,
            $ticket
        );

        $user = $this->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            return $this->json([
                'error' => 'Доступ запрещён.',
            ], 403);
        }

        // Создаём DTO и обрабатываем форму
        $data = new CommentCreateData();

        $form = $this->createForm(
            CommentCreateType::class,
            $data
        );

        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->json([
                'error' => 'Форма не отправлена.',
            ], 400);
        }

        // Проверяем валидацию и CSRF-токен
        if (!$form->isValid()) {
            $errors = [];

            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }

            return $this->json([
                'errors' => $errors,
            ], 422);
        }

        try {
            $comment = $commentService->create(
                $ticket,
                $user,
                $data
            );

            return $this->json([
                'message' => 'Сообщение успешно отправлено.',
                'comment' => $this->serializeComment(
                    $comment,
                    $user
                ),
            ], 201);
        } catch (\DomainException | \InvalidArgumentException $exception) {
            return $this->json([
                'error' => $exception->getMessage(),
            ], 422);
        }
    }

    // Подготовка комментария для передачи в JSON
    private function serializeComment(
        Comment $comment,
        ?User $viewer
    ): array {
        $author = $comment->getUser();

        return [
            'id' => $comment->getId(),
            'content' => $comment->getContent(),

            'author' => [
                'id' => $author->getId(),
                'name' => $author->getName(),
                'role' => $author->getRole()->getName(),
            ],

            'createdAt' => $comment->getCreatedAt()->format(DATE_ATOM),

            'isMine' => $viewer !== null
                && $viewer->getId() === $author->getId(),
        ];
    }
}

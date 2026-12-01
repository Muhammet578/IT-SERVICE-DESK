<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\DTO\Api\TicketListQuery;
use App\Entity\User;
use App\Repository\StatusRepository;
use App\Repository\TicketRepository;
use App\Security\Voter\TicketVoter;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\DTO\Api\CreateTicketRequest;
use App\DTO\TicketCreateData;
use App\Entity\Priority;
use App\Repository\CategoryRepository;
use App\Service\TicketService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use App\DTO\Api\UpdateTicketStatusRequest;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

#[Route('/api/tickets', name: 'api_tickets_')]
#[IsGranted('ROLE_USER')]
final class TicketApiController extends AbstractFOSRestController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        TicketRepository $repository,
        StatusRepository $statusRepository,

        #[MapQueryString(
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        TicketListQuery $query = new TicketListQuery()
    ): Response {
        // Получаем текущего пользователя
        $user = $this->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            throw $this->createAccessDeniedException(
                'Доступ запрещён'
            );
        }

        // Проверяем существование выбранного статуса
        $status = null;

        if ($query->status !== null) {
            $status = $statusRepository->find($query->status);

            if ($status === null) {
                throw new UnprocessableEntityHttpException(
                    'Указанный статус не существует'
                );
            }
        }

        // Получаем только доступные пользователю заявки
        try {
            $result = $repository->paginateForViewer(
                $user,
                $this->isGranted('ROLE_MANAGER'),
                $this->isGranted('ROLE_TECHNICIAN'),
                $query->page,
                $query->limit,
                $status,
                $query->search ?? '',
                $query->sort
            );
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException(
                $exception->getMessage(),
                $exception
            );
        }

        // Формируем JSON с метаданными пагинации
        $view = $this->view([
            'data' => $result['tickets'],
            'meta' => [
                'page' => $query->page,
                'limit' => $query->limit,
                'total' => $result['total'],
            ],
        ], Response::HTTP_OK);

        $view->getContext()->setGroups(['ticket:read']);

        return $this->handleView($view);
    }

    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    public function show(
        int $id,
        TicketRepository $repository
    ): Response {
        // Получаем заявку из базы
        $ticket = $repository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        // Проверяем право просмотра конкретной заявки
        $this->denyAccessUnlessGranted(
            TicketVoter::VIEW,
            $ticket
        );

        $view = $this->view($ticket, Response::HTTP_OK);

        $view->getContext()->setGroups(['ticket:read']);

        return $this->handleView($view);
    }
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(
        Request $request,
        CategoryRepository $categoryRepository,
        EntityManagerInterface $entityManager,
        TicketService $ticketService,

        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: [
                'allow_extra_attributes' => false,
            ],
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        CreateTicketRequest $data
    ): Response {
        // Проверяем CSRF-токен
        if (!$this->isCsrfTokenValid(
            'api_write',
            $request->headers->get('X-CSRF-TOKEN', '')
        )) {
            throw $this->createAccessDeniedException(
                'Некорректный CSRF-токен'
            );
        }

        // Автором заявки становится текущий пользователь
        $user = $this->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            throw $this->createAccessDeniedException(
                'Доступ запрещён'
            );
        }

        // Проверяем существование категории
        $category = $categoryRepository->find($data->categoryId);

        if ($category === null) {
            throw new UnprocessableEntityHttpException(
                'Указанная категория не существует'
            );
        }

        // Проверяем существование приоритета
        $priority = $entityManager
            ->getRepository(Priority::class)
            ->find($data->priorityId);

        if ($priority === null) {
            throw new UnprocessableEntityHttpException(
                'Указанный приоритет не существует'
            );
        }

        // Преобразуем API DTO во внутренний DTO приложения
        $ticketData = new TicketCreateData();

        $ticketData->title = trim($data->title);
        $ticketData->description = trim($data->description);
        $ticketData->category = $category;
        $ticketData->priority = $priority;

        // Создаём заявку через существующий сервис
        $ticket = $ticketService->create($ticketData, $user);

        // Формируем ответ с ID созданной заявки
        $view = $this->view([
            'id' => $ticket->getId(),
            'message' => 'Заявка успешно создана',
        ], Response::HTTP_CREATED);

        $view->setHeader(
            'Location',
            $this->generateUrl('api_tickets_show', [
                'id' => $ticket->getId(),
            ])
        );

        return $this->handleView($view);
    }
    #[Route(
        '/{id}/status',
        name: 'update_status',
        requirements: ['id' => '\d+'],
        methods: ['PATCH']
    )]
    public function updateStatus(
        int $id,
        Request $request,
        TicketRepository $repository,
        StatusRepository $statusRepository,
        TicketService $ticketService,

        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: [
                'allow_extra_attributes' => false,
            ],
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        UpdateTicketStatusRequest $data
    ): Response {
        // Проверяем CSRF-токен
        if (!$this->isCsrfTokenValid(
            'api_write',
            $request->headers->get('X-CSRF-TOKEN', '')
        )) {
            throw $this->createAccessDeniedException(
                'Некорректный CSRF-токен'
            );
        }

        // Проверяем существование заявки
        $ticket = $repository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        // Проверяем права изменения статуса
        $this->denyAccessUnlessGranted(
            TicketVoter::CHANGE_STATUS,
            $ticket
        );

        // Проверяем существование нового статуса
        $status = $statusRepository->find($data->statusId);

        if ($status === null) {
            throw new UnprocessableEntityHttpException(
                'Указанный статус не существует'
            );
        }

        // Выполняем бизнес-логику изменения статуса
        try {
            $ticketService->changeStatus($ticket, $status);
        } catch (\DomainException $exception) {
            throw new ConflictHttpException(
                $exception->getMessage(),
                $exception
            );
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}

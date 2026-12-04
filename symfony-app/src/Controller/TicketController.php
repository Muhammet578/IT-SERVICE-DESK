<?php

namespace App\Controller;

use App\Entity\Status;
use App\Entity\User;
use App\Form\TicketStatusType;
use App\Form\TicketEditType;
use App\Form\TicketCreateType;
use App\Service\TicketCatalog;
use App\Service\TicketService;
use App\Security\Voter\TicketVoter;
use App\Repository\TicketRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\DTO\TicketCreateData;
use App\DTO\TicketAssignmentData;
use Symfony\Component\Form\FormError;
use App\DTO\CommentCreateData;
use App\Form\CommentCreateType;
use App\DTO\MediaUploadData;
use App\Form\MediaUploadType;
use App\Repository\MediaRepository;
use App\Security\Voter\MediaVoter;


final class TicketController extends AbstractController
{
    #[Route('/tickets', name: 'app_tickets', methods: ['GET'])]
    public function index(
        Request $request,
        TicketRepository $ticketRepository,
        EntityManagerInterface $entityManager
    ): Response {
        // Получаем стандартный репозиторий статусов Doctrine.
        $statusRepository = $entityManager->getRepository(Status::class);

        $page = max(1, $request->query->getInt('page', 1));
        $limit = 15;

        $user = $this->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            throw $this->createAccessDeniedException(
                'Доступ запрещён'
            );
        }

        // Получаем Symfony Session
        $session = $request->getSession();

        // Восстанавливаем последний выбранный статус
        $savedStatusId = $session->get('tickets_status_filter');

        $selectedStatus = is_int($savedStatusId)
            ? $statusRepository->find($savedStatusId)
            : null;

        // Пользователь выбрал новый фильтр
        if ($request->query->has('status')) {
            $requestedStatus = $request->query->get('status');

            $selectedStatus = null;

            // Разрешаем только положительный числовой ID
            if (
                is_string($requestedStatus)
                && ctype_digit($requestedStatus)
                && (int) $requestedStatus > 0
            ) {
                $selectedStatus = $statusRepository->find(
                    (int) $requestedStatus
                );
            }

            if ($selectedStatus === null) {
                // "Все статусы" или некорректный ID
                $session->remove('tickets_status_filter');
            } else {
                // Запоминаем выбранный статус
                $session->set(
                    'tickets_status_filter',
                    $selectedStatus->getId()
                );
            }
        }

        // Получаем заявки с учётом прав и фильтра
        $result = $ticketRepository->paginateForViewer(
            $user,
            $this->isGranted('ROLE_MANAGER'),
            $this->isGranted('ROLE_TECHNICIAN'),
            $page,
            $limit,
            $selectedStatus
        );

        $totalPages = max(
            1,
            (int) ceil($result['total'] / $limit)
        );

        if ($page > $totalPages) {
            return $this->redirectToRoute('app_tickets', [
                'page' => $totalPages,
                'status' => $selectedStatus?->getId() ?? 'all',
            ]);
        }

        return $this->render('ticket/index.html.twig', [
            'tickets' => $result['tickets'],
            'total' => $result['total'],
            'page' => $page,
            'totalPages' => $totalPages,
            'statuses' => $statusRepository->findBy(
                [],
                ['sortOrder' => 'ASC']
            ),
            'selectedStatusId' => $selectedStatus?->getId(),
        ]);
    }

    #[Route('/tickets/{id}', name: 'find_tickets', requirements: ['id' => '[1-9]\d*'], methods: ['GET'])]
    #[Route(
        '/tickets/{id}',
        name: 'find_tickets',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['GET']
    )]
    public function findById(
        int $id,
        TicketRepository $ticketRepository,
        TicketCatalog $catalog,
        MediaRepository $mediaRepository
    ): Response {
        $ticket = $ticketRepository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        $this->denyAccessUnlessGranted(
            TicketVoter::VIEW,
            $ticket
        );

        $ticketData = $catalog->findById($id);

        // Существующая форма комментариев
        $commentForm = $this->createForm(
            CommentCreateType::class,
            new CommentCreateData()
        );

        // Получаем все изображения текущей заявки
        $media = $mediaRepository->findBy(
            ['ticket' => $ticket],
            ['createdAt' => 'DESC']
        );

        // Создаём форму только при наличии права загрузки
        $mediaForm = null;

        if ($this->isGranted(MediaVoter::UPLOAD, $ticket)) {
            $mediaForm = $this->createForm(
                MediaUploadType::class,
                new MediaUploadData(),
                [
                    'action' => $this->generateUrl(
                        'app_media_upload',
                        ['id' => $id]
                    ),
                    'method' => 'POST',
                ]
            );
        }

        return $this->render('ticket/show.html.twig', [
            'ticket' => $ticketData,
            'ticketEntity' => $ticket,
            'commentForm' => $commentForm->createView(),
            'media' => $media,
            'mediaForm' => $mediaForm?->createView(),
        ]);
    }

    #[Route('/tickets/{id}/edit', name: 'app_tickets_edit', requirements: ['id' => '[1-9]\d*'], methods: ['GET', 'POST'])]
    public function edit(
    int $id,
    Request $request,
    TicketRepository $ticketRepository,
    EntityManagerInterface $entityManager,
    TicketService $ticketService
): Response {
    // 1. Получаем заявку
    $ticket = $ticketRepository->find($id);

    if ($ticket === null) {
        throw $this->createNotFoundException(
            'Заявка не найдена'
        );
    }

    // 2. Проверяем право редактирования
    $this->denyAccessUnlessGranted(
        TicketVoter::EDIT,
        $ticket
    );

    // 3. Проверяем право назначения исполнителя
    $canAssign = $this->isGranted(
        TicketVoter::ASSIGN,
        $ticket
    );

    // 4. Создаём форму
    $form = $this->createForm(
        TicketEditType::class,
        $ticket,
        [
            'can_assign' => $canAssign,
        ]
    );

    $form->handleRequest($request);

    // 5. Проверяем форму
    if ($form->isSubmitted() && $form->isValid()) {

        $assignee = null;

        if ($canAssign && $form->has('assignedTo')) {
            $assignee = $form->get('assignedTo')->getData();
        }

        try {
            if ($assignee !== null) {

                // Назначаем исполнителя через сервис
                $data = new TicketAssignmentData();
                $data->assignedTo = $assignee;

                $ticketService->assign($ticket, $data);

            } else {

                // Сохраняем обычное редактирование
                $ticket->setUpdatedAt(
                    new \DateTimeImmutable()
                );

                $entityManager->flush();
            }

            $this->addFlash(
                'success',
                'Заявка успешно обновлена!'
            );

            return $this->redirectToRoute(
                'find_tickets',
                ['id' => $ticket->getId()]
            );

        } catch (\DomainException $exception) {
            $form->addError(
                new FormError($exception->getMessage())
            );
        }
    }

    // 6. Отображаем форму
    return $this->render(
        'ticket/edit.html.twig',
        [
            'form' => $form->createView(),
            'ticket' => $ticket,
        ]
    );
}
    #[Route(
        '/tickets/{id}/status',
        name: 'app_tickets_status',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['GET', 'POST']
    )]
    #[Route(
        '/tickets/{id}/status',
        name: 'app_tickets_status',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['GET', 'POST']
    )]
    public function changeStatus(
        int $id,
        Request $request,
        TicketRepository $ticketRepository,
        TicketService $ticketService
    ): Response {
        // Получаем заявку
        $ticket = $ticketRepository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        // Проверяем права пользователя
        $this->denyAccessUnlessGranted(
            TicketVoter::CHANGE_STATUS,
            $ticket
        );

        $form = $this->createForm(
            TicketStatusType::class,
            $ticket
        );

        // Устанавливаем текущий статус в форме
        $form->get('status')->setData($ticket->getStatus());

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $newStatus = $form->get('status')->getData();

                if (!$newStatus instanceof Status) {
                    throw new \DomainException(
                        'Выберите статус заявки'
                    );
                }

                // Передаём изменение статуса в сервис
                $ticketService->changeStatus(
                    $ticket,
                    $newStatus,
                    $this->getUser()
                );

                $this->addFlash(
                    'success',
                    'Статус заявки успешно изменён!'
                );

                return $this->redirectToRoute(
                    'find_tickets',
                    ['id' => $ticket->getId()]
                );
            } catch (\DomainException $exception) {
                $form->get('status')->addError(
                    new FormError($exception->getMessage())
                );
            }
        }

        return $this->render('ticket/status.html.twig', [
            'form' => $form->createView(),
            'ticket' => $ticket,
        ]);
    }

    #[Route(
        '/tickets/{id}/delete',
        name: 'app_tickets_delete',
        requirements: ['id' => '[1-9]\d*'],
        methods: ['POST']
    )]
    public function delete(
        int $id,
        Request $request,
        TicketRepository $ticketRepository,
        EntityManagerInterface $entityManager
    ): Response {
        
        // Находим заявку
        $ticket = $ticketRepository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }
        $this->denyAccessUnlessGranted(
            TicketVoter::ASSIGN,
            $ticket
        );

        // Проверяем права через TicketVoter
        $this->denyAccessUnlessGranted(
            TicketVoter::DELETE,
            $ticket
        );

        // Проверяем CSRF-токен
        if (!$this->isCsrfTokenValid(
            'delete_ticket_' . $id,
            $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException(
                'Недействительный CSRF-токен'
            );
        }

        // Закрытые коммерческие заявки сохраняем для финансовой отчётности
        if (
            $ticket->isCommercial()
            && $ticket->getStatus()->getName() === 'Закрыта'
        ) {
            $this->addFlash(
                'danger',
                'Нельзя удалить закрытую коммерческую заявку.'
            );

            return $this->redirectToRoute('app_tickets');
        }

        // Удаляем заявку
        $entityManager->remove($ticket);
        $entityManager->flush();

        $this->addFlash(
            'success',
            'Заявка успешно удалена!'
        );

        return $this->redirectToRoute('app_tickets');
    }
    #[Route('/tickets/new', name: 'app_tickets_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        TicketService $ticketService
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            throw $this->createAccessDeniedException(
                'Доступ запрещён'
            );
        }

        $data = new TicketCreateData();

        $form = $this->createForm(
            TicketCreateType::class,
            $data
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ticket = $ticketService->create($data, $user);

            $this->addFlash(
                'success',
                'Заявка успешно создана!'
            );

            return $this->redirectToRoute(
                'find_tickets',
                ['id' => $ticket->getId()]
            );
        }

        return $this->render('ticket/new.html.twig', [
            'form' => $form->createView(),
        ]);

    }
}

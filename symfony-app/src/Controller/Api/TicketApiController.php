<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\DTO\Api\TicketListQuery;
use App\DTO\Api\CreateTicketRequest;
use App\DTO\Api\UpdateTicketStatusRequest;
use App\DTO\TicketCreateData;
use App\Entity\Ticket;
use App\Entity\User;
use App\Entity\Priority;
use App\Repository\CategoryRepository;
use App\Repository\StatusRepository;
use App\Repository\TicketRepository;
use App\Security\Voter\TicketVoter;
use App\Service\TicketService;
use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'Tickets')]
#[Route('/api/tickets', name: 'api_tickets_')]
#[IsGranted('ROLE_USER')]
final class TicketApiController extends AbstractFOSRestController
{
    // Получение списка доступных пользователю заявок
    #[Route('', name: 'index', methods: ['GET'])]

    #[OA\Get(
        summary: 'Получение списка заявок',
        description: 'Возвращает заявки с учётом прав пользователя, пагинации, поиска и фильтрации.'
    )]

    #[OA\Parameter(
        name: 'page',
        description: 'Номер страницы',
        in: 'query',
        schema: new OA\Schema(
            type: 'integer',
            default: 1,
            maximum: 1000000,
            minimum: 1
        )
    )]

    #[OA\Parameter(
        name: 'limit',
        description: 'Количество заявок на странице',
        in: 'query',
        schema: new OA\Schema(
            type: 'integer',
            default: 20,
            maximum: 100,
            minimum: 1
        )
    )]

    #[OA\Parameter(
        name: 'search',
        description: 'Поиск по названию и описанию заявки',
        in: 'query',
        schema: new OA\Schema(
            type: 'string',
            maxLength: 255
        )
    )]

    #[OA\Parameter(
        name: 'status',
        description: 'Фильтрация по ID статуса',
        in: 'query',
        schema: new OA\Schema(
            type: 'integer',
            minimum: 1
        ),
        example: 2
    )]

    #[OA\Parameter(
        name: 'sort',
        description: 'Поле и направление сортировки',
        in: 'query',
        schema: new OA\Schema(
            type: 'string',
            default: 'id',
            enum: [
                'id',
                '-id',
                'title',
                '-title',
                'createdAt',
                '-createdAt'
            ]
        )
    )]

    #[OA\Response(
        response: 200,
        description: 'Список заявок успешно получен',
        content: new OA\JsonContent(
            required: ['data', 'meta'],
            properties: [
                new OA\Property(
                    property: 'data',
                    type: 'array',
                    items: new OA\Items(
                        ref: new Model(
                            type: Ticket::class,
                            groups: ['ticket:read']
                        )
                    )
                ),
                new OA\Property(
                    property: 'meta',
                    ref: '#/components/schemas/PaginationMeta'
                ),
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

    #[OA\Response(
        response: 422,
        description: 'Некорректные параметры запроса',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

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

        // Получаем заявки с учётом прав доступа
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

        // Формируем ответ с метаданными пагинации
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

    // Получение отдельной заявки
    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]

    #[OA\Get(
        summary: 'Получение заявки по ID',
        description: 'Возвращает заявку, если пользователь имеет право её просматривать.'
    )]

    #[OA\Parameter(
        name: 'id',
        description: 'Идентификатор заявки',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer'),
        example: 52
    )]

    #[OA\Response(
        response: 200,
        description: 'Заявка успешно найдена',
        content: new OA\JsonContent(
            ref: new Model(
                type: Ticket::class,
                groups: ['ticket:read']
            )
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
        description: 'Нет права просмотра заявки',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 404,
        description: 'Заявка не найдена',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    public function show(
        int $id,
        TicketRepository $repository
    ): Response {
        $ticket = $repository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        // Защищаем заявку от несанкционированного просмотра
        $this->denyAccessUnlessGranted(
            TicketVoter::VIEW,
            $ticket
        );

        $view = $this->view($ticket, Response::HTTP_OK);

        $view->getContext()->setGroups(['ticket:read']);

        return $this->handleView($view);
    }

    // Создание новой заявки
    #[Route('', name: 'create', methods: ['POST'])]

    #[OA\Post(
        summary: 'Создание заявки',
        description: 'Создаёт заявку от имени текущего пользователя со статусом «Новая».
        Поддерживает создание через AJAX-страницу /sandbox/ajax без перезагрузки.
        Для выполнения запроса необходима активная пользовательская сессия
        и CSRF-токен api_write, передаваемый в заголовке X-CSRF-TOKEN.
        Токен можно получить через GET /api/csrf-token
        или из HTML-формы AJAX-страницы.',
        security: [
            ['sessionAuth' => [], 'csrfToken' => []]
        ]
    )]

    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            ref: new Model(
                type: CreateTicketRequest::class
            ),
            example: [
                'title' => 'Проблема с интернетом',
                'description' => 'Не работает подключение к сети',
                'categoryId' => 1,
                'priorityId' => 2
            ]
        )
    )]

    #[OA\Response(
        response: 201,
        description: 'Заявка успешно создана',
        headers: [
            new OA\Header(
                header: 'Location',
                description: 'Адрес созданной заявки',
                schema: new OA\Schema(type: 'string')
            )
        ],
        content: new OA\JsonContent(
            required: ['id', 'message'],
            properties: [
                new OA\Property(
                    property: 'id',
                    type: 'integer',
                    example: 53
                ),
                new OA\Property(
                    property: 'message',
                    type: 'string',
                    example: 'Заявка успешно создана'
                )
            ],
            type: 'object'
        )
    )]

    #[OA\Response(
        response: 400,
        description: 'Некорректный JSON или лишние поля',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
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
        description: 'Доступ запрещён или неверный CSRF-токен',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 415,
        description: 'Неподдерживаемый формат запроса',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 422,
        description: 'Ошибка валидации данных заявки',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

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
        // Проверяем CSRF-защиту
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
        $category = $categoryRepository->find(
            $data->categoryId
        );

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

        // Преобразуем API DTO во внутреннюю модель
        $ticketData = new TicketCreateData();

        $ticketData->title = trim($data->title);
        $ticketData->description = trim($data->description);
        $ticketData->category = $category;
        $ticketData->priority = $priority;

        // Создаём заявку через сервис
        $ticket = $ticketService->create(
            $ticketData,
            $user
        );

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

    // Изменение статуса заявки
    #[Route(
        '/{id}/status',
        name: 'update_status',
        requirements: ['id' => '\d+'],
        methods: ['PATCH']
    )]

    #[OA\Patch(
        summary: 'Изменение статуса заявки',
        description: 'Проверяет права пользователя и допустимость перехода между статусами. Разрешённая последовательность: Новая, В работе, Решена, Закрыта.',
        security: [
            ['sessionAuth' => [], 'csrfToken' => []]
        ]
    )]

    #[OA\Parameter(
        name: 'id',
        description: 'ID редактируемой заявки',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer'),
        example: 52
    )]

    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            ref: new Model(
                type: UpdateTicketStatusRequest::class
            ),
            example: [
                'statusId' => 2
            ]
        )
    )]

    #[OA\Response(
        response: 204,
        description: 'Статус заявки успешно обновлён'
    )]

    #[OA\Response(
        response: 400,
        description: 'Некорректный JSON или лишние поля',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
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
        description: 'Недостаточно прав или неверный CSRF-токен',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 404,
        description: 'Заявка не найдена',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 409,
        description: 'Недопустимый переход между статусами',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 415,
        description: 'Неподдерживаемый формат запроса',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 422,
        description: 'Некорректный или несуществующий статус',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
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

        $ticket = $repository->find($id);

        if ($ticket === null) {
            throw $this->createNotFoundException(
                'Заявка не найдена'
            );
        }

        // Проверяем право изменения статуса
        $this->denyAccessUnlessGranted(
            TicketVoter::CHANGE_STATUS,
            $ticket
        );

        // Проверяем существование нового статуса
        $status = $statusRepository->find(
            $data->statusId
        );

        if ($status === null) {
            throw new UnprocessableEntityHttpException(
                'Указанный статус не существует'
            );
        }

        // Проверяем бизнес-правила через сервис
        try {
            $ticketService->changeStatus(
                $ticket,
                $status
            );
        } catch (\DomainException $exception) {
            throw new ConflictHttpException(
                $exception->getMessage(),
                $exception
            );
        }

        return new Response(
            null,
            Response::HTTP_NO_CONTENT
        );
    }
}

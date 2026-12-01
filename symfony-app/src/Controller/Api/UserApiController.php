<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\DTO\Api\ListQuery;
use App\DTO\Api\CreateUserRequest;
use App\DTO\Api\UpdateUserRequest;
use App\Entity\User;
use App\Model\UserFormData;
use App\Model\UserEditData;
use App\Repository\UserRepository;
use App\Service\UserCatalog;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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

#[OA\Tag(name: 'Users')]
#[Route('/api/users', name: 'api_users_')]
final class UserApiController extends AbstractFOSRestController
{
    // Получение списка пользователей
    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]

    #[OA\Get(
        summary: 'Получение списка пользователей',
        description: 'Доступно только администратору.'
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
        description: 'Количество записей на странице',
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
        description: 'Поиск по имени или email',
        in: 'query',
        schema: new OA\Schema(
            type: 'string',
            maxLength: 255
        )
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
                'name',
                '-name',
                'email',
                '-email'
            ]
        )
    )]

    #[OA\Response(
        response: 200,
        description: 'Список пользователей',
        content: new OA\JsonContent(
            required: ['data', 'meta'],
            properties: [
                new OA\Property(
                    property: 'data',
                    type: 'array',
                    items: new OA\Items(
                        ref: new Model(
                            type: User::class,
                            groups: ['user:read']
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
        description: 'Недостаточно прав',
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
        UserRepository $repository,

        #[MapQueryString(
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        ListQuery $query = new ListQuery()
    ): Response {
        // Проверяем допустимые параметры сортировки
        $allowedSort = [
            'id',
            '-id',
            'name',
            '-name',
            'email',
            '-email'
        ];

        if (!in_array($query->sort, $allowedSort, true)) {
            throw new UnprocessableEntityHttpException(
                'Недопустимый параметр сортировки'
            );
        }

        $result = $repository->paginate(
            $query->page,
            $query->limit,
            $query->search ?? '',
            $query->sort
        );

        // Формируем список с метаданными пагинации
        $view = $this->view([
            'data' => $result['users'],
            'meta' => [
                'page' => $query->page,
                'limit' => $query->limit,
                'total' => $result['total'],
            ],
        ], Response::HTTP_OK);

        $view->getContext()->setGroups(['user:read']);

        return $this->handleView($view);
    }

    // Получение пользователя по ID
    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]

    #[OA\Get(
        summary: 'Получение пользователя по ID',
        description: 'Доступно только администратору.'
    )]

    #[OA\Parameter(
        name: 'id',
        description: 'ID пользователя',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer'),
        example: 24
    )]

    #[OA\Response(
        response: 200,
        description: 'Пользователь найден',
        content: new OA\JsonContent(
            ref: new Model(
                type: User::class,
                groups: ['user:read']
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
        description: 'Недостаточно прав',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 404,
        description: 'Пользователь не найден',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    public function show(
        int $id,
        UserRepository $repository
    ): Response {
        $user = $repository->find($id);

        if ($user === null) {
            throw $this->createNotFoundException(
                'Пользователь не найден'
            );
        }

        // Исключаем конфиденциальные данные
        $view = $this->view($user, Response::HTTP_OK);

        $view->getContext()->setGroups(['user:read']);

        return $this->handleView($view);
    }

    // Создание пользователя
    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]

    #[OA\Post(
        summary: 'Создание пользователя',
        description: 'Доступно менеджеру и администратору. Требуется CSRF-токен.',
        security: [
            ['sessionAuth' => [], 'csrfToken' => []]
        ]
    )]

    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            ref: new Model(
                type: CreateUserRequest::class
            )
        )
    )]

    #[OA\Response(
        response: 201,
        description: 'Пользователь успешно создан',
        headers: [
            new OA\Header(
                header: 'Location',
                description: 'Адрес созданного пользователя',
                schema: new OA\Schema(type: 'string')
            )
        ],
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: 'id',
                    type: 'integer',
                    example: 25
                ),
                new OA\Property(
                    property: 'message',
                    type: 'string',
                    example: 'Пользователь успешно создан'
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
        description: 'Недостаточно прав или неверный CSRF-токен',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 409,
        description: 'Пользователь с таким email уже существует',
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
        description: 'Ошибка валидации данных',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    public function create(
        Request $request,
        UserCatalog $userCatalog,

        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: [
                'allow_extra_attributes' => false,
            ],
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        CreateUserRequest $data
    ): Response {
        // Проверяем защиту от CSRF
        if (!$this->isCsrfTokenValid(
            'api_write',
            $request->headers->get('X-CSRF-TOKEN', '')
        )) {
            throw $this->createAccessDeniedException(
                'Некорректный CSRF-токен'
            );
        }

        // Преобразуем API DTO во внутреннюю модель
        $formData = new UserFormData();

        $formData->name = $data->name;
        $formData->email = $data->email;
        $formData->plainPassword = $data->password;

        // Создаём пользователя через существующий сервис
        try {
            $id = $userCatalog->create($formData);
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictHttpException(
                'Пользователь с таким email уже существует',
                $exception
            );
        }

        $view = $this->view([
            'id' => $id,
            'message' => 'Пользователь успешно создан',
        ], Response::HTTP_CREATED);

        $view->setHeader(
            'Location',
            $this->generateUrl('api_users_show', [
                'id' => $id,
            ])
        );

        return $this->handleView($view);
    }

    // Частичное редактирование пользователя
    #[Route(
        '/{id}',
        name: 'update',
        requirements: ['id' => '\d+'],
        methods: ['PATCH']
    )]
    #[IsGranted('ROLE_ADMIN')]

    #[OA\Patch(
        summary: 'Обновление пользователя',
        description: 'Позволяет изменить имя и email. Доступно администратору.',
        security: [
            ['sessionAuth' => [], 'csrfToken' => []]
        ]
    )]

    #[OA\Parameter(
        name: 'id',
        description: 'ID редактируемого пользователя',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer'),
        example: 24
    )]

    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            ref: new Model(
                type: UpdateUserRequest::class
            )
        )
    )]

    #[OA\Response(
        response: 204,
        description: 'Пользователь успешно обновлён'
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
        description: 'Пользователь не найден',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 409,
        description: 'Указанный email уже используется',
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
        description: 'Ошибка валидации данных',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    public function update(
        int $id,
        Request $request,
        UserRepository $repository,
        UserCatalog $userCatalog,

        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: [
                'allow_extra_attributes' => false,
            ],
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        UpdateUserRequest $data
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

        $user = $repository->find($id);

        if ($user === null) {
            throw $this->createNotFoundException(
                'Пользователь не найден'
            );
        }

        // Запрещаем пустые запросы и значения null
        $payload = $request->toArray();

        if ($payload === [] || in_array(null, $payload, true)) {
            throw new UnprocessableEntityHttpException(
                'Передайте корректные поля для обновления'
            );
        }

        // Сохраняем значения отсутствующих полей
        $editData = new UserEditData();

        $editData->name = $data->name !== null
            ? trim($data->name)
            : $user->getName();

        $editData->email = $data->email ?? $user->getEmail();

        try {
            $userCatalog->update($id, $editData);
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictHttpException(
                'Пользователь с таким email уже существует',
                $exception
            );
        }

        // Успешный ответ без тела
        return new Response(
            null,
            Response::HTTP_NO_CONTENT
        );
    }
}

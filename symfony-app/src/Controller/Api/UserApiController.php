<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\DTO\Api\ListQuery;
use App\Repository\UserRepository;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\DTO\Api\CreateUserRequest;
use App\Model\UserFormData;
use App\Service\UserCatalog;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use App\DTO\Api\UpdateUserRequest;
use App\Model\UserEditData;

#[Route('/api/users', name: 'api_users_')]
final class UserApiController extends AbstractFOSRestController
{
    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(
        UserRepository $repository,

        #[MapQueryString(
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        ListQuery $query = new ListQuery()
    ): Response {
        $allowedSort = [
            'id',
            '-id',
            'name',
            '-name',
            'email',
            '-email',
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

    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[IsGranted('ROLE_ADMIN')]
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

        $view = $this->view($user, Response::HTTP_OK);

        $view->getContext()->setGroups(['user:read']);

        return $this->handleView($view);
    }
    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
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
        if (!$this->isCsrfTokenValid(
            'api_write',
            $request->headers->get('X-CSRF-TOKEN', '')
        )) {
            throw $this->createAccessDeniedException(
                'Некорректный CSRF-токен'
            );
        }

        $formData = new UserFormData();

        $formData->name = $data->name;
        $formData->email = $data->email;
        $formData->plainPassword = $data->password;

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
            $this->generateUrl('api_users_show', ['id' => $id])
        );

        return $this->handleView($view);
    }
    #[Route(
        '/{id}',
        name: 'update',
        requirements: ['id' => '\d+'],
        methods: ['PATCH']
    )]
    #[IsGranted('ROLE_ADMIN')]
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
        // Проверяем CSRF-токен текущей сессии
        if (!$this->isCsrfTokenValid(
            'api_write',
            $request->headers->get('X-CSRF-TOKEN', '')
        )) {
            throw $this->createAccessDeniedException(
                'Некорректный CSRF-токен'
            );
        }

        // Проверяем существование пользователя
        $user = $repository->find($id);

        if ($user === null) {
            throw $this->createNotFoundException(
                'Пользователь не найден'
            );
        }

        // Запрещаем пустой запрос и явные null
        $payload = $request->toArray();

        if ($payload === [] || in_array(null, $payload, true)) {
            throw new UnprocessableEntityHttpException(
                'Передайте корректные поля для обновления'
            );
        }

        // Сохраняем прежние значения отсутствующих полей
        $editData = new UserEditData();

        $editData->name = $data->name !== null
            ? trim($data->name)
            : $user->getName();

        $editData->email = $data->email ?? $user->getEmail();

        // Обновляем пользователя через существующий сервис
        try {
            $userCatalog->update($id, $editData);
        } catch (UniqueConstraintViolationException $exception) {
            throw new ConflictHttpException(
                'Пользователь с таким email уже существует',
                $exception
            );
        }

        // Успешное обновление без тела ответа
        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}

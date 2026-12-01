<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\DTO\Api\ListQuery;
use App\Entity\Category;
use App\Repository\CategoryRepository;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[OA\Tag(name: 'Categories')]
#[Route('/api/categories', name: 'api_categories_')]
#[IsGranted('ROLE_USER')]
final class CategoryApiController extends AbstractFOSRestController
{
    // Получение списка категорий
    #[Route('', name: 'index', methods: ['GET'])]
    #[OA\Get(
        summary: 'Получение списка категорий',
        description: 'Возвращает категории с пагинацией, поиском и сортировкой.'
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
        description: 'Поиск по названию категории',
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
            enum: ['id', '-id', 'name', '-name']
        )
    )]

    // Описание успешного ответа
    #[OA\Response(
        response: 200,
        description: 'Список категорий успешно получен',
        content: new OA\JsonContent(
            required: ['data', 'meta'],
            properties: [
                new OA\Property(
                    property: 'data',
                    type: 'array',
                    items: new OA\Items(
                        ref: new Model(
                            type: Category::class,
                            groups: ['category:read']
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

    // Возможные ошибки запроса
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
        CategoryRepository $repository,

        #[MapQueryString(
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        ListQuery $query = new ListQuery()
    ): Response {
        // Получаем категории с учётом параметров запроса
        try {
            $result = $repository->paginate($query);
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException(
                $exception->getMessage(),
                $exception
            );
        }

        // Формируем ответ с метаданными пагинации
        $view = $this->view([
            'data' => $result['items'],
            'meta' => [
                'page' => $query->page,
                'limit' => $query->limit,
                'total' => $result['total'],
            ],
        ], Response::HTTP_OK);

        // Ограничиваем поля сериализации
        $view->getContext()->setGroups(['category:read']);

        return $this->handleView($view);
    }

    // Получение отдельной категории
    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]

    #[OA\Get(
        summary: 'Получение категории по ID',
        description: 'Возвращает информацию об отдельной категории.'
    )]

    #[OA\Parameter(
        name: 'id',
        description: 'Идентификатор категории',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'integer'),
        example: 1
    )]

    #[OA\Response(
        response: 200,
        description: 'Категория успешно найдена',
        content: new OA\JsonContent(
            ref: new Model(
                type: Category::class,
                groups: ['category:read']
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
        description: 'Доступ запрещён',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    #[OA\Response(
        response: 404,
        description: 'Категория не найдена',
        content: new OA\MediaType(
            mediaType: 'application/problem+json',
            schema: new OA\Schema(
                ref: '#/components/schemas/ApiError'
            )
        )
    )]

    public function show(
        int $id,
        CategoryRepository $repository
    ): Response {
        // Ищем категорию в базе данных
        $category = $repository->find($id);

        if ($category === null) {
            throw $this->createNotFoundException(
                'Категория не найдена'
            );
        }

        // Формируем JSON-ответ
        $view = $this->view(
            $category,
            Response::HTTP_OK
        );

        $view->getContext()->setGroups(['category:read']);

        return $this->handleView($view);
    }
}

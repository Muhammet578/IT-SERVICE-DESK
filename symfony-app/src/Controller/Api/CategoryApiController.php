<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Repository\CategoryRepository;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\DTO\Api\ListQuery;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[Route('/api/categories', name: 'api_categories_')]
#[IsGranted('ROLE_USER')]
final class CategoryApiController extends AbstractFOSRestController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        CategoryRepository $repository,

        #[MapQueryString(
            validationFailedStatusCode: Response::HTTP_UNPROCESSABLE_ENTITY
        )]
        ListQuery $query = new ListQuery()
    ): Response {
        try {
            $result = $repository->paginate($query);
        } catch (\InvalidArgumentException $exception) {
            throw new UnprocessableEntityHttpException(
                $exception->getMessage(),
                $exception
            );
        }

        $view = $this->view([
            'data' => $result['items'],
            'meta' => [
                'page' => $query->page,
                'limit' => $query->limit,
                'total' => $result['total'],
            ],
        ], Response::HTTP_OK);

        $view->getContext()->setGroups(['category:read']);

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
        CategoryRepository $repository
    ): Response {
        $category = $repository->find($id);

        if ($category === null) {
            throw $this->createNotFoundException(
                'Категория не найдена'
            );
        }

        $view = $this->view(
            $category,
            Response::HTTP_OK
        );

        $view->getContext()->setGroups(['category:read']);

        return $this->handleView($view);
    }
}

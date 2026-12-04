<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Service;
use App\Form\ServiceType;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/services', name: 'app_service_')]
#[IsGranted('ROLE_MANAGER')]
final class ServiceController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        ServiceRepository $repository
    ): Response {
        $search = mb_substr(
            trim($request->query->getString('search')),
            0,
            150
        );

        $status = $request->query->getString('status', 'all');

        if (!in_array($status, ['all', 'active', 'inactive'], true)) {
            $status = 'all';
        }

        $page = max(
            1,
            min(100000, $request->query->getInt('page', 1))
        );

        $items = $repository->findForCatalog(
            $search,
            $status,
            $page
        );

        $pages = max(1, (int) ceil(count($items) / 20));

        if ($page > $pages) {
            return $this->redirectToRoute('app_service_index', [
                'search' => $search,
                'status' => $status,
                'page' => $pages,
            ]);
        }

        return $this->render('catalog/index.html.twig', [
            'kind' => 'service',
            'heading' => 'Каталог IT-услуг',
            'items' => $items,
            'search' => $search,
            'status' => $status,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $em
    ): Response {
        $item = new Service();

        $form = $this->createForm(ServiceType::class, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($item);
            $em->flush();

            $this->addFlash('success', 'Услуга успешно создана.');

            return $this->redirectToRoute(
                'app_service_show',
                ['id' => $item->getId()],
                Response::HTTP_SEE_OTHER
            );
        }

        return $this->render('catalog/form.html.twig', [
            'kind' => 'service',
            'heading' => 'Создание услуги',
            'form' => $form,
        ]);
    }

    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    public function show(
        #[MapEntity(id: 'id')] Service $item
    ): Response {
        return $this->render('catalog/show.html.twig', [
            'kind' => 'service',
            'item' => $item,
        ]);
    }

    #[Route(
        '/{id}/edit',
        name: 'edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        Request $request,
        #[MapEntity(id: 'id')] Service $item,
        EntityManagerInterface $em
    ): Response {
        $form = $this->createForm(ServiceType::class, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            $this->addFlash('success', 'Изменения сохранены.');

            return $this->redirectToRoute(
                'app_service_show',
                ['id' => $item->getId()],
                Response::HTTP_SEE_OTHER
            );
        }

        return $this->render('catalog/form.html.twig', [
            'kind' => 'service',
            'heading' => 'Редактирование услуги',
            'form' => $form,
        ]);
    }
}

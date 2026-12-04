<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Customer;
use App\Form\CustomerType;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Repository\TicketRepository;

#[Route('/customers', name: 'app_customer_')]
#[IsGranted('ROLE_MANAGER')]
final class CustomerController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        CustomerRepository $repository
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
            return $this->redirectToRoute('app_customer_index', [
                'search' => $search,
                'status' => $status,
                'page' => $pages,
            ]);
        }

        return $this->render('catalog/index.html.twig', [
            'kind' => 'customer',
            'heading' => 'Клиенты',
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
        $item = new Customer();

        $form = $this->createForm(CustomerType::class, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($item);
            $em->flush();

            $this->addFlash('success', 'Клиент успешно создан.');

            return $this->redirectToRoute(
                'app_customer_show',
                ['id' => $item->getId()],
                Response::HTTP_SEE_OTHER
            );
        }

        return $this->render('catalog/form.html.twig', [
            'kind' => 'customer',
            'heading' => 'Создание клиента',
            'form' => $form,
        ]);
    }

    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    public function show(
        #[MapEntity(id: 'id')] Customer $item,
        TicketRepository $ticketRepository
    ): Response {
        $tickets = $ticketRepository->findBy(
            ['customer' => $item],
            ['createdAt' => 'DESC']
        );

        return $this->render('catalog/show.html.twig', [
            'kind' => 'customer',
            'item' => $item,
            'tickets' => $tickets,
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
        #[MapEntity(id: 'id')] Customer $item,
        EntityManagerInterface $em
    ): Response {
        $form = $this->createForm(CustomerType::class, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            $this->addFlash('success', 'Изменения сохранены.');

            return $this->redirectToRoute(
                'app_customer_show',
                ['id' => $item->getId()],
                Response::HTTP_SEE_OTHER
            );
        }

        return $this->render('catalog/form.html.twig', [
            'kind' => 'customer',
            'heading' => 'Редактирование клиента',
            'form' => $form,
        ]);
    }
}

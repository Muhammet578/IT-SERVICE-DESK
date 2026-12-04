<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Customer;
use App\Entity\Service;
use App\Entity\Ticket;
use App\Entity\TicketServiceItem;
use App\Repository\CustomerRepository;
use App\Repository\ServiceRepository;
use App\Service\ProfitabilityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[Route(
    '/tickets/{id}/commercial',
    name: 'app_ticket_commercial',
    requirements: ['id' => '\d+']
)]
#[IsGranted('ROLE_MANAGER')]
final class TicketCommercialController extends AbstractController
{
    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        #[MapEntity(id: 'id')] Ticket $ticket,
        EntityManagerInterface $em,
        FormFactoryInterface $formFactory,
        ProfitabilityService $profitability
    ): Response {
        $locked = $ticket->getStatus()->getName() === 'Закрыта';

        if ($locked && $request->isMethod('POST')) {
            throw $this->createAccessDeniedException(
                'Закрытая заявка недоступна для изменения.'
            );
        }

        $items = $em->getRepository(TicketServiceItem::class)
            ->findBy(['ticket' => $ticket], ['id' => 'ASC']);

        $settingsForm = null;
        $itemForm = null;

        if (!$locked) {
            $customer = $ticket->getCustomer();

            // Настройка клиента и скидки
            $settingsForm = $formFactory->createNamedBuilder(
                'commercial_settings',
                FormType::class,
                [
                    'customer' => $customer?->isActive()
                        ? $customer
                        : null,
                    'discountPercent' => $ticket->getDiscountPercent(),
                ]
            )
                ->add('customer', EntityType::class, [
                    'class' => Customer::class,
                    'choice_label' => 'name',
                    'label' => 'Клиент',
                    'placeholder' => 'Выберите клиента',
                    'query_builder' => static fn(
                        CustomerRepository $repository
                    ) => $repository->createQueryBuilder('c')
                        ->andWhere('c.isActive = true')
                        ->orderBy('c.name', 'ASC'),
                    'constraints' => [
                        new Assert\NotNull(),
                    ],
                ])
                ->add('discountPercent', IntegerType::class, [
                    'label' => 'Скидка, %',
                    'attr' => ['min' => 0, 'max' => 100],
                    'constraints' => [
                        new Assert\NotNull(),
                        new Assert\Range(min: 0, max: 100),
                    ],
                ])
                ->getForm();

            $settingsForm->handleRequest($request);

            if (
                $settingsForm->isSubmitted()
                && $settingsForm->isValid()
            ) {
                $data = $settingsForm->getData();

                $ticket->configureCommercial(
                    $data['customer'],
                    $data['discountPercent']
                );

                $em->flush();

                $this->addFlash(
                    'success',
                    'Коммерческие параметры сохранены.'
                );

                return $this->redirectToRoute(
                    'app_ticket_commercial',
                    ['id' => $ticket->getId()],
                    Response::HTTP_SEE_OTHER
                );
            }

            // Услуги можно добавлять только к коммерческим заявкам
            if ($ticket->isCommercial()) {
                $itemForm = $formFactory->createNamedBuilder(
                    'commercial_item',
                    FormType::class,
                    ['quantity' => 1]
                )
                    ->add('service', EntityType::class, [
                        'class' => Service::class,
                        'choice_label' => 'name',
                        'label' => 'IT-услуга',
                        'placeholder' => 'Выберите услугу',
                        'query_builder' => static fn(
                            ServiceRepository $repository
                        ) => $repository->createQueryBuilder('s')
                            ->andWhere('s.isActive = true')
                            ->orderBy('s.name', 'ASC'),
                        'constraints' => [
                            new Assert\NotNull(),
                        ],
                    ])
                    ->add('quantity', IntegerType::class, [
                        'label' => 'Количество',
                        'attr' => ['min' => 1, 'max' => 1000],
                        'constraints' => [
                            new Assert\NotNull(),
                            new Assert\Range(min: 1, max: 1000),
                        ],
                    ])
                    ->getForm();

                $itemForm->handleRequest($request);

                if (
                    $itemForm->isSubmitted()
                    && $itemForm->isValid()
                ) {
                    $data = $itemForm->getData();

                    try {
                        $item = new TicketServiceItem(
                            $ticket,
                            $data['service'],
                            $data['quantity']
                        );

                        // Проверяем сумму до сохранения позиции
                        $profitability->calculateTicket(
                            [...$items, $item],
                            $ticket->getDiscountPercent()
                        );

                        $em->persist($item);
                        $ticket->setUpdatedAt(
                            new \DateTimeImmutable()
                        );
                        $em->flush();

                        $this->addFlash(
                            'success',
                            'Услуга добавлена.'
                        );

                        return $this->redirectToRoute(
                            'app_ticket_commercial',
                            ['id' => $ticket->getId()],
                            Response::HTTP_SEE_OTHER
                        );
                    } catch (
                        \DomainException |
                        \InvalidArgumentException $exception
                    ) {
                        $itemForm->addError(
                            new FormError($exception->getMessage())
                        );
                    }
                }
            }
        }

        return $this->render('ticket/commercial.html.twig', [
            'ticket' => $ticket,
            'items' => $items,
            'locked' => $locked,
            'settingsForm' => $settingsForm?->createView(),
            'itemForm' => $itemForm?->createView(),
            'totals' => $profitability->calculateTicket(
                $items,
                $ticket->getDiscountPercent()
            ),
        ]);
    }

    #[Route(
        '/items/{itemId}/remove',
        name: '_remove',
        requirements: ['itemId' => '\d+'],
        methods: ['POST']
    )]
    public function remove(
        Request $request,
        #[MapEntity(id: 'id')] Ticket $ticket,
        int $itemId,
        EntityManagerInterface $em
    ): Response {
        if ($ticket->getStatus()->getName() === 'Закрыта') {
            throw $this->createAccessDeniedException();
        }

        // Позиция должна принадлежать именно этой заявке
        $item = $em->getRepository(TicketServiceItem::class)
            ->findOneBy([
                'id' => $itemId,
                'ticket' => $ticket,
            ]);

        if ($item === null) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid(
            'remove_service_' . $itemId,
            $request->request->getString('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Недействительный CSRF-токен.'
            );
        }

        $em->remove($item);
        $ticket->setUpdatedAt(new \DateTimeImmutable());
        $em->flush();

        $this->addFlash('success', 'Услуга удалена.');

        return $this->redirectToRoute(
            'app_ticket_commercial',
            ['id' => $ticket->getId()],
            Response::HTTP_SEE_OTHER
        );
    }
}

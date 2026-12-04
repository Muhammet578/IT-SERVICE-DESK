<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\DataTransformer\RubleAmountTransformer;
use App\Service\ManagementDashboardService;
use App\Service\ProfitabilityService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/management', name: 'app_management_')]
#[IsGranted('ROLE_MANAGER')]
final class ManagementController extends AbstractController
{
    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function dashboard(
        Request $request,
        ManagementDashboardService $dashboard
    ): Response {
        $period = $request->query->getString('period', '30');

        if (!in_array($period, ['7', '30', '90', 'custom'], true)) {
            $period = '30';
        }

        $today = new \DateTimeImmutable('today');

        $from = $today->modify('-29 days');
        $to = $today->modify('+1 day');

        if ($period === 'custom') {
            $customFrom = $this->parseDate(
                $request->query->getString('from')
            );

            $customTo = $this->parseDate(
                $request->query->getString('to')
            );

            if (
                $customFrom === null
                || $customTo === null
                || $customFrom > $customTo
            ) {
                $this->addFlash(
                    'danger',
                    'Укажите корректный период.'
                );

                return $this->redirectToRoute(
                    'app_management_dashboard'
                );
            }

            $from = $customFrom;
            $to = $customTo->modify('+1 day');
        } else {
            $from = $today->modify(
                '-' . ((int) $period - 1) . ' days'
            );
        }

        return $this->render('management/dashboard.html.twig', [
            'stats' => $dashboard->getStatistics($from, $to),
            'period' => $period,
            'from' => $from->format('Y-m-d'),
            'to' => $to->modify('-1 day')->format('Y-m-d'),
        ]);
    }

    #[Route(
        '/discount-simulator',
        name: 'discount_simulator',
        methods: ['GET', 'POST']
    )]
    public function discountSimulator(
        Request $request,
        ProfitabilityService $profitability
    ): Response {
        $defaults = [
            'quantity' => '100',
            'price' => 800000,
            'cost' => 300000,
            'discountPercent' => '10',
        ];

        $builder = $this->createFormBuilder($defaults)
            ->add('quantity', TextType::class, [
                'label' => 'Планируемое количество услуг',
                'attr' => ['inputmode' => 'numeric'],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Regex(
                        pattern: '/\A[0-9]{1,6}\z/',
                        message: 'Введите целое число.'
                    ),
                    new Assert\Range(min: 1, max: 100000),
                ],
            ]);

        foreach (
            [
                'price' => 'Цена услуги, ₽',
                'cost' => 'Себестоимость, ₽',
            ] as $field => $label
        ) {
            $builder->add($field, TextType::class, [
                'label' => $label,
                'attr' => ['inputmode' => 'decimal'],
                'invalid_message' => 'Введите корректную сумму.',
                'constraints' => [
                    new Assert\NotNull(),
                    new Assert\Range(min: 0, max: 2147483647),
                ],
            ]);

            $builder->get($field)->addModelTransformer(
                new RubleAmountTransformer()
            );
        }

        $builder->add('discountPercent', TextType::class, [
            'label' => 'Планируемая скидка, %',
            'attr' => ['inputmode' => 'numeric'],
            'constraints' => [
                new Assert\NotBlank(),
                new Assert\Regex(
                    pattern: '/\A[0-9]{1,3}\z/',
                    message: 'Введите целый процент.'
                ),
                new Assert\Range(min: 0, max: 100),
            ],
        ]);

        $form = $builder->getForm();
        $form->handleRequest($request);

        $result = null;

        if (!$form->isSubmitted() || $form->isValid()) {
            $data = $form->getData();

            $result = $profitability->simulateDiscount(
                (int) $data['quantity'],
                $data['price'],
                $data['cost'],
                (int) $data['discountPercent']
            );
        }

        return $this->render('management/discount.html.twig', [
            'form' => $form->createView(),
            'result' => $result,
        ]);
    }

    // Строгая проверка даты из GET-параметров
    private function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value
        );

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }
}

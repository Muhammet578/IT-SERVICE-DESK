<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Ticket;
use App\Entity\TicketStatusHistory;
use App\Entity\TicketWorkLog;
use App\Entity\User;
use App\Security\Voter\TicketVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

final class TicketActivityController extends AbstractController
{
    #[Route(
        '/tickets/{id}/activity',
        name: 'app_ticket_activity',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    public function index(
        Request $request,
        #[MapEntity(id: 'id')] Ticket $ticket,
        EntityManagerInterface $em
    ): Response {
        $this->denyAccessUnlessGranted(
            TicketVoter::VIEW,
            $ticket
        );

        $user = $this->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            throw $this->createAccessDeniedException();
        }

        // Менеджер или назначенный технический специалист
        $canManage = $this->isGranted('ROLE_MANAGER')
            || (
                $this->isGranted('ROLE_TECHNICIAN')
                && $ticket->getAssignedTo()?->getId() === $user->getId()
            );

        if (!$canManage) {
            throw $this->createAccessDeniedException();
        }

        $locked = $ticket->getStatus()->getName() === 'Закрыта';

        if ($locked && $request->isMethod('POST')) {
            throw $this->createAccessDeniedException(
                'Заявка закрыта.'
            );
        }

        $form = null;

        if (!$locked) {
            $form = $this->createFormBuilder([
                'durationMinutes' => 30,
            ])
                ->add('description', TextareaType::class, [
                    'label' => 'Описание выполненной работы',
                    'attr' => [
                        'rows' => 4,
                        'maxlength' => 2000,
                    ],
                    'constraints' => [
                        new Assert\NotBlank(),
                        new Assert\Length(max: 2000),
                    ],
                ])
                ->add('durationMinutes', IntegerType::class, [
                    'label' => 'Затраченное время, минут',
                    'attr' => [
                        'min' => 1,
                        'max' => 1440,
                    ],
                    'constraints' => [
                        new Assert\NotNull(),
                        new Assert\Range(min: 1, max: 1440),
                    ],
                ])
                ->getForm();

            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $data = $form->getData();

                try {
                    $workLog = new TicketWorkLog(
                        $ticket,
                        $user,
                        $data['description'],
                        $data['durationMinutes']
                    );

                    $em->persist($workLog);

                    $ticket->setUpdatedAt(
                        new \DateTimeImmutable()
                    );

                    $em->flush();

                    $this->addFlash(
                        'success',
                        'Выполненная работа добавлена.'
                    );

                    return $this->redirectToRoute(
                        'app_ticket_activity',
                        ['id' => $ticket->getId()],
                        Response::HTTP_SEE_OTHER
                    );
                } catch (\InvalidArgumentException $exception) {
                    $form->addError(
                        new FormError($exception->getMessage())
                    );
                }
            }
        }

        $history = $em->getRepository(TicketStatusHistory::class)
            ->findBy(
                ['ticket' => $ticket],
                ['createdAt' => 'DESC', 'id' => 'DESC']
            );

        $workLogs = $em->getRepository(TicketWorkLog::class)
            ->findBy(
                ['ticket' => $ticket],
                ['createdAt' => 'DESC', 'id' => 'DESC']
            );

        $totalMinutes = 0;

        foreach ($workLogs as $workLog) {
            $totalMinutes += $workLog->getDurationMinutes();
        }

        return $this->render('ticket/activity.html.twig', [
            'ticket' => $ticket,
            'history' => $history,
            'workLogs' => $workLogs,
            'totalMinutes' => $totalMinutes,
            'form' => $form?->createView(),
            'locked' => $locked,
        ]);
    }
}

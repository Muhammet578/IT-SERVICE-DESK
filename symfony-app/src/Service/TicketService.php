<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\TicketCreateData;
use App\DTO\TicketAssignmentData;
use App\Entity\Ticket;
use App\Entity\User;
use App\Entity\Status;
use App\Entity\TicketStatusHistory;
use App\Repository\StatusRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\TicketServiceItem;

final class TicketService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StatusRepository $statusRepository,
    ) {}

    // Создание новой заявки
    public function create(
        TicketCreateData $data,
        User $author
    ): Ticket {
        $status = $this->statusRepository->findInitialStatus();

        if ($status === null) {
            throw new \RuntimeException(
                'Начальный статус заявки не найден.'
            );
        }

        if (
            $data->title === null ||
            $data->description === null ||
            $data->category === null ||
            $data->priority === null
        ) {
            throw new \InvalidArgumentException(
                'Не заполнены обязательные данные заявки.'
            );
        }

        $ticket = new Ticket();

        $ticket->setTitle($data->title);
        $ticket->setDescription($data->description);
        $ticket->setCategory($data->category);
        $ticket->setPriority($data->priority);
        $ticket->setCreatedBy($author);
        $ticket->setStatus($status);

        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        return $ticket;
    }

    // Назначение исполнителя
    public function assign(
        Ticket $ticket,
        TicketAssignmentData $data
    ): void {
        $assignee = $data->assignedTo;

        if ($assignee === null) {
            throw new \InvalidArgumentException(
                'Не выбран исполнитель.'
            );
        }

        if (!$assignee->isActive()) {
            throw new \DomainException(
                'Нельзя назначить неактивного пользователя.'
            );
        }

        $allowedRoles = ['admin', 'manager', 'technician'];

        if (!in_array(
            $assignee->getRole()->getName(),
            $allowedRoles,
            true
        )) {
            throw new \DomainException(
                'Пользователь не может быть исполнителем.'
            );
        }

        if ($ticket->getStatus()->getName() === 'Закрыта') {
            throw new \DomainException(
                'Нельзя переназначить закрытую заявку.'
            );
        }

        $ticket->setAssignedTo($assignee);
        $ticket->setUpdatedAt(new \DateTimeImmutable());

        $this->entityManager->flush();
    }

    // Изменение статуса с сохранением истории
    public function changeStatus(
        Ticket $ticket,
        Status $newStatus,
        ?User $changedBy = null
    ): void {
        $currentStatus = $ticket->getStatus()->getName();
        $targetStatus = $newStatus->getName();

        // Не создаём историю, если статус не изменился
        if ($currentStatus === $targetStatus) {
            return;
        }

        // Разрешённые переходы между статусами
        $allowedTransitions = [
            'Новая' => ['В работе'],
            'В работе' => ['Решена'],
            'Решена' => ['Закрыта'],
            'Закрыта' => [],
        ];

        $allowed = $allowedTransitions[$currentStatus] ?? [];

        if (!in_array($targetStatus, $allowed, true)) {
            throw new \DomainException(
                sprintf(
                    'Нельзя изменить статус с "%s" на "%s".',
                    $currentStatus,
                    $targetStatus
                )
            );
        }

        // Коммерческая заявка должна содержать хотя бы одну услугу
        if (
            $targetStatus === 'Закрыта'
            && $ticket->isCommercial()
        ) {
            $itemsCount = $this->entityManager
                ->getRepository(TicketServiceItem::class)
                ->count(['ticket' => $ticket]);

            if ($itemsCount === 0) {
                throw new \DomainException(
                    'Нельзя закрыть коммерческую заявку без услуг.'
                );
            }
        }

        // Сохраняем информацию об изменении статуса
        $history = new TicketStatusHistory(
            $ticket,
            $currentStatus,
            $targetStatus,
            $changedBy
        );

        $this->entityManager->persist($history);

        // Обновляем заявку
        $ticket->setStatus($newStatus);
        $ticket->setUpdatedAt(new \DateTimeImmutable());

        // Сохраняем заявку и историю вместе
        $this->entityManager->flush();
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\TicketCreateData;
use App\Entity\Ticket;
use App\Entity\User;
use App\Http\Response;
use App\Repository\StatusRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\DTO\TicketAssignmentData;
use App\Entity\Status;

final class TicketService {
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StatusRepository $statusRepository,
    ) {
    }
    public function create(TicketCreateData $data, User $author): Ticket {
        $status = $this->statusRepository->findInitialStatus();
        if($status === null){
            throw new \RuntimeException('Начальный статус заявки не найден.');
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

        if (!in_array($assignee->getRole()->getName(), $allowedRoles, true)) {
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
    public function changeStatus(
        Ticket $ticket,
        Status $newStatus
    ): void {
        $currentStatus = $ticket->getStatus()->getName();
        $targetStatus = $newStatus->getName();

        // Если статус не изменился, обновление не требуется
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

        // Проверяем допустимость перехода
        if (!in_array($targetStatus, $allowed, true)) {
            throw new \DomainException(
                sprintf(
                    'Нельзя изменить статус с "%s" на "%s".',
                    $currentStatus,
                    $targetStatus
                )
            );
        }

        // Обновляем статус и дату изменения заявки
        $ticket->setStatus($newStatus);
        $ticket->setUpdatedAt(new \DateTimeImmutable());

        $this->entityManager->flush();
    }
}

<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\TicketCreateData;
use App\Entity\Ticket;
use App\Entity\User;
use App\Repository\StatusRepository;
use Doctrine\ORM\EntityManagerInterface;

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
}

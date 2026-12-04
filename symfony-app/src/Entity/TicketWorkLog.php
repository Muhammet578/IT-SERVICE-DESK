<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ticket_work_logs')]
class TicketWorkLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $technician;

    #[ORM\Column(type: 'text')]
    private string $description;

    #[ORM\Column]
    private int $durationMinutes;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Ticket $ticket,
        User $technician,
        string $description,
        int $durationMinutes
    ) {
        $description = trim($description);

        if ($description === '' || mb_strlen($description) > 2000) {
            throw new \InvalidArgumentException(
                'Некорректное описание работы.'
            );
        }

        if ($durationMinutes < 1 || $durationMinutes > 1440) {
            throw new \InvalidArgumentException(
                'Продолжительность должна быть от 1 до 1440 минут.'
            );
        }

        $this->ticket = $ticket;
        $this->technician = $technician;
        $this->description = $description;
        $this->durationMinutes = $durationMinutes;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getTechnician(): ?User
    {
        return $this->technician;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getDurationMinutes(): int
    {
        return $this->durationMinutes;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

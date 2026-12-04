<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'ticket_service_items')]
class TicketServiceItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(options: ['unsigned' => true])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\ManyToOne(targetEntity: Service::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Service $service;

    #[ORM\Column(length: 150)]
    private string $serviceName;

    #[ORM\Column]
    private int $quantity;

    // Историческая цена и себестоимость в копейках
    #[ORM\Column]
    private int $unitPrice;

    #[ORM\Column]
    private int $unitCost;

    public function __construct(
        Ticket $ticket,
        Service $service,
        int $quantity = 1
    ) {
        if (!$ticket->isCommercial()) {
            throw new \DomainException(
                'Заявка не является коммерческой.'
            );
        }

        if (!$service->isActive()) {
            throw new \DomainException('Услуга неактивна.');
        }

        if ($quantity < 1 || $quantity > 1000) {
            throw new \InvalidArgumentException(
                'Количество должно быть от 1 до 1000.'
            );
        }

        $price = $service->getPrice();
        $cost = $service->getCost();
        $name = $service->getName();

        if (
            $price === null || $cost === null || $name === null
            || $price < 0 || $cost < 0
        ) {
            throw new \DomainException(
                'Некорректные данные услуги.'
            );
        }

        $this->ticket = $ticket;
        $this->service = $service;
        $this->serviceName = $name;
        $this->quantity = $quantity;

        // Изменение каталога не повлияет на старые заявки
        $this->unitPrice = $price;
        $this->unitCost = $cost;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTicket(): Ticket
    {
        return $this->ticket;
    }

    public function getService(): Service
    {
        return $this->service;
    }

    public function getServiceName(): string
    {
        return $this->serviceName;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnitPrice(): int
    {
        return $this->unitPrice;
    }

    public function getUnitCost(): int
    {
        return $this->unitCost;
    }

    public function getSubtotal(): int
    {
        return $this->unitPrice * $this->quantity;
    }

    public function getTotalCost(): int
    {
        return $this->unitCost * $this->quantity;
    }
}

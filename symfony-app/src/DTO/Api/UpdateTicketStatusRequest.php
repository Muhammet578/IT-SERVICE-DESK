<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateTicketStatusRequest
{
    // ID нового статуса заявки
    #[Assert\NotNull(message: 'Укажите статус заявки')]
    #[Assert\Positive(message: 'Некорректный ID статуса')]
    public ?int $statusId = null;
}

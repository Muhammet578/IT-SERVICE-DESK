<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class TicketListQuery extends ListQuery
{
    // Необязательный фильтр по ID статуса заявки
    #[Assert\Positive(message: 'Некорректный ID статуса')]
    public ?int $status = null;
}

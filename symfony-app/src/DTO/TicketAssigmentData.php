<?php

declare(strict_types=1);

namespace App\DTO;

use App\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

final class TicketAssignmentData
{
    #[Assert\NotNull(message: 'Выберите исполнителя')]
    public ?User $assignedTo = null;
}

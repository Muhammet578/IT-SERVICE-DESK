<?php

declare(strict_types=1);

namespace App\DTO;

use App\Entity\Category;
use App\Entity\Priority;
use Symfony\Component\Validator\Constraints as Assert;

final class TicketCreateData
{
    #[Assert\NotBlank(message: 'Введите название заявки')]
    #[Assert\Length(min: 5, max: 255, 
    minMessage: 'Заголовок должен содержать минимум {{ limit }} символов',
    maxMessage: 'Заголовок должен содержать максимум {{ limit }} символов'
    )]
    public ?string $title = null;

    #[Assert\NotBlank(message: 'Опишите проблему')]
    #[Assert\Length(
        min: 10,
        max: 5000,
        minMessage: 'Описание должно содержать минимум {{ limit }} символов',
        maxMessage: 'Описание не должно превышать {{ limit }} символов'
    )]
    public ?string $description = null;
    
    #[Assert\NotNull(message: 'Выберите категорию')]
    public ?Category $category = null;

    #[Assert\NotNull(message: 'Выберите приоритет')]
    public ?Priority $priority = null;


}
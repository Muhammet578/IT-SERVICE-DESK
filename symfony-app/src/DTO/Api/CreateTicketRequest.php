<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateTicketRequest
{
    // Проверяем название заявки
    #[Assert\NotBlank(
        message: 'Введите название заявки',
        normalizer: 'trim'
    )]
    #[Assert\Length(min: 5, max: 255, normalizer: 'trim')]
    public ?string $title = null;

    // Описание проблемы
    #[Assert\NotBlank(
        message: 'Опишите проблему',
        normalizer: 'trim'
    )]
    public ?string $description = null;

    // ID существующей категории
    #[Assert\NotNull(message: 'Выберите категорию')]
    #[Assert\Positive]
    public ?int $categoryId = null;

    // ID существующего приоритета
    #[Assert\NotNull(message: 'Выберите приоритет')]
    #[Assert\Positive]
    public ?int $priorityId = null;
}

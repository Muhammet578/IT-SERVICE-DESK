<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class UpdateUserRequest
{
    // Имя необязательно, но при передаче должно быть корректным
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(min: 2, max: 150, normalizer: 'trim')]
    public ?string $name = null;

    // Email проверяется только при его передаче
    #[Assert\NotBlank(allowNull: true)]
    #[Assert\Email(message: 'Некорректный email')]
    #[Assert\Length(max: 255)]
    public ?string $email = null;
}

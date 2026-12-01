<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateUserRequest
{
    #[Assert\NotBlank(
        message: 'Введите имя пользователя',
        normalizer: 'trim'
    )]
    #[Assert\Length(min: 2, max: 150)]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'Введите email')]
    #[Assert\Email(message: 'Некорректный email')]
    #[Assert\Length(max: 255)]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Введите пароль')]
    #[Assert\Length(min: 8, max: 255)]
    public ?string $password = null;
}

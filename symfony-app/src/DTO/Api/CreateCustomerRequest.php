<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class CreateCustomerRequest
{
    #[Assert\NotBlank(
        message: 'Укажите имя клиента.',
        normalizer: 'trim'
    )]
    #[Assert\Length(min: 2, max: 150, normalizer: 'trim')]
    public ?string $name = null;

    #[Assert\Length(max: 255)]
    public ?string $companyName = null;

    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 30)]
    public ?string $phone = null;
}

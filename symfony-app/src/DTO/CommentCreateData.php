<?php

declare(strict_types=1);

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final class CommentCreateData
{
    #[Assert\NotBlank(
        message: 'Введите текс сообщения',
        normalizer: 'trim'
    )]
    #[Assert\Length(
        min: 1,
        max: 3000,
        maxMessage: 'Сообщение не должно превышать {{ limit }} символов.'
    )]
    public ?string $content = null;
}

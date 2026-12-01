<?php

declare(strict_types=1);

namespace App\DTO\Api;

use Symfony\Component\Validator\Constraints as Assert;

final class ListQuery
{
    #[Assert\Range(min: 1, max: 1000000)]
    public int $page = 1;

    #[Assert\Range(
        min: 1,
        max: 100,
        notInRangeMessage: 'Лимит должен быть от 1 до 100'
    )]
    public int $limit = 20;

    #[Assert\Length(max: 255)]
    public ?string $search = null;

    #[Assert\Length(max: 50)]
    public string $sort = 'id';

    public function getOffset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}

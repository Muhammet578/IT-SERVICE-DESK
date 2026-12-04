<?php

declare(strict_types=1);

namespace App\Form\DataTransformer;

use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/** @implements DataTransformerInterface<int|null, string> */
final class RubleAmountTransformer implements DataTransformerInterface
{
    // Копейки из базы преобразуем в рубли для формы
    public function transform(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return sprintf(
            '%d.%02d',
            intdiv($value, 100),
            $value % 100
        );
    }

    // Рубли из формы преобразуем в целое число копеек
    public function reverseTransform(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            throw new TransformationFailedException(
                'Invalid money amount.'
            );
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (!preg_match(
            '/\A([0-9]{1,8})(?:[.,]([0-9]{1,2}))?\z/',
            $value,
            $parts
        )) {
            throw new TransformationFailedException(
                'Invalid money amount.'
            );
        }

        $amount = (int) $parts[1] * 100
            + (int) str_pad($parts[2] ?? '', 2, '0');

        if ($amount > 2147483647) {
            throw new TransformationFailedException(
                'Money amount is too large.'
            );
        }

        return $amount;
    }
}

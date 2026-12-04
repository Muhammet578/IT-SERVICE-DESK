<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Form\DataTransformer\RubleAmountTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;

final class RubleAmountTransformerTest extends TestCase
{
    #[DataProvider('validAmounts')]
    public function testValidAmounts(
        ?string $input,
        ?int $expected
    ): void {
        $transformer = new RubleAmountTransformer();

        self::assertSame(
            $expected,
            $transformer->reverseTransform($input)
        );
    }

    public static function validAmounts(): iterable
    {
        yield 'Обычная сумма' => ['1500.25', 150025];
        yield 'Десятичная запятая' => ['12,5', 1250];
        yield 'Нулевая сумма' => ['0', 0];
        yield 'Максимальная сумма' => ['21474836.47', 2147483647];
        yield 'Пустая строка' => ['', null];
        yield 'Отсутствующее значение' => [null, null];
    }

    #[DataProvider('invalidAmounts')]
    public function testInvalidAmounts(string $input): void
    {
        $transformer = new RubleAmountTransformer();

        $this->expectException(
            TransformationFailedException::class
        );

        $transformer->reverseTransform($input);
    }

    public static function invalidAmounts(): iterable
    {
        yield 'Отрицательная сумма' => ['-1'];
        yield 'Лишняя точность' => ['1.001'];
        yield 'Переполнение' => ['21474836.48'];
        yield 'Экспоненциальная запись' => ['1e3'];
        yield 'Некорректный текст' => ['abc'];
    }

    public function testDisplay(): void
    {
        $transformer = new RubleAmountTransformer();

        self::assertSame(
            '1500.05',
            $transformer->transform(150005)
        );
    }

    public function testNullDisplay(): void
    {
        self::assertSame(
            '',
            (new RubleAmountTransformer())->transform(null)
        );
    }
}

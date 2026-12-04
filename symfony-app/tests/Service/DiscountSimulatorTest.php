<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ProfitabilityService;
use PHPUnit\Framework\TestCase;

final class DiscountSimulatorTest extends TestCase
{
    public function testDiscountCompensation(): void
    {
        $result = (new ProfitabilityService())
            ->simulateDiscount(100, 100000, 40000, 10);

        self::assertSame(
            6000000,
            $result['withoutDiscount']['grossProfit']
        );

        self::assertSame(
            5000000,
            $result['withDiscount']['grossProfit']
        );

        self::assertSame(120, $result['requiredQuantity']);
        self::assertSame(20.0, $result['growthPercent']);
    }

    public function testWithoutDiscount(): void
    {
        $result = (new ProfitabilityService())
            ->simulateDiscount(100, 100000, 40000, 0);

        self::assertSame(100, $result['requiredQuantity']);
        self::assertSame(0.0, $result['growthPercent']);
        self::assertSame(0, $result['profitDifference']);
    }

    public function testUnprofitableDiscount(): void
    {
        $result = (new ProfitabilityService())
            ->simulateDiscount(100, 100000, 80000, 50);

        self::assertNull($result['requiredQuantity']);
        self::assertNull($result['growthPercent']);

        self::assertLessThan(
            0,
            $result['withDiscount']['grossProfit']
        );
    }

    public function testZeroRevenue(): void
    {
        $result = (new ProfitabilityService())
            ->simulateDiscount(100, 100000, 40000, 100);

        self::assertSame(
            0,
            $result['withDiscount']['revenue']
        );

        self::assertNull(
            $result['withDiscount']['grossMargin']
        );
    }

    public function testMinimumQuantityWithRounding(): void
    {
        $service = new ProfitabilityService();

        $result = $service->simulateDiscount(
            1,
            105,
            50,
            10
        );

        self::assertSame(2, $result['requiredQuantity']);

        $target = $result['withoutDiscount']['grossProfit'];

        $required = $service->calculate(210, 100, 10);
        $previous = $service->calculate(105, 50, 10);

        self::assertGreaterThanOrEqual(
            $target,
            $required['grossProfit']
        );

        self::assertLessThan(
            $target,
            $previous['grossProfit']
        );
    }

    public function testInvalidQuantity(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        (new ProfitabilityService())
            ->simulateDiscount(0, 100000, 40000, 10);
    }

    public function testInvalidDiscount(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        (new ProfitabilityService())
            ->simulateDiscount(100, 100000, 40000, 101);
    }
}

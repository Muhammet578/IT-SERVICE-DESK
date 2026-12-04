<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Customer;
use App\Entity\Service;
use App\Entity\Ticket;
use App\Entity\TicketServiceItem;
use App\Service\ProfitabilityService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfitabilityServiceTest extends TestCase
{
    #[DataProvider('calculationCases')]
    public function testCalculation(
        int $subtotal,
        int $cost,
        int $discountPercent,
        int $expectedDiscount,
        int $expectedRevenue,
        int $expectedProfit,
        ?float $expectedMargin
    ): void {
        $result = (new ProfitabilityService())->calculate(
            $subtotal,
            $cost,
            $discountPercent
        );

        self::assertSame($subtotal, $result['subtotal']);
        self::assertSame($cost, $result['cost']);
        self::assertSame($expectedDiscount, $result['discount']);
        self::assertSame($expectedRevenue, $result['revenue']);
        self::assertSame($expectedProfit, $result['grossProfit']);
        self::assertSame($expectedMargin, $result['grossMargin']);
    }

    public static function calculationCases(): iterable
    {
        yield 'Без скидки' => [
            100000,
            40000,
            0,
            0,
            100000,
            60000,
            60.0,
        ];

        yield 'Скидка 10 процентов' => [
            100000,
            40000,
            10,
            10000,
            90000,
            50000,
            55.56,
        ];

        yield 'Скидка 100 процентов' => [
            100000,
            40000,
            100,
            100000,
            0,
            -40000,
            null,
        ];

        yield 'Нулевая выручка' => [
            0,
            0,
            0,
            0,
            0,
            0,
            null,
        ];

        yield 'Убыточная услуга' => [
            100000,
            150000,
            0,
            0,
            100000,
            -50000,
            -50.0,
        ];

        yield 'Без прибыли' => [
            100000,
            100000,
            0,
            0,
            100000,
            0,
            0.0,
        ];

        yield 'Округление копеек' => [
            105,
            50,
            10,
            11,
            94,
            44,
            46.81,
        ];
    }

    #[DataProvider('invalidCases')]
    public function testInvalidValues(
        int $subtotal,
        int $cost,
        int $discount
    ): void {
        $this->expectException(
            \InvalidArgumentException::class
        );

        (new ProfitabilityService())->calculate(
            $subtotal,
            $cost,
            $discount
        );
    }

    public static function invalidCases(): iterable
    {
        yield 'Отрицательная цена' => [-100, 0, 0];
        yield 'Отрицательная себестоимость' => [100, -10, 0];
        yield 'Отрицательная скидка' => [100, 50, -1];
        yield 'Скидка больше 100' => [100, 50, 101];
    }

    public function testHistoricalPrice(): void
    {
        $customer = (new Customer())
            ->setName('Тестовый клиент');

        $ticket = new Ticket();
        $ticket->configureCommercial($customer, 10);

        $service = (new Service())
            ->setName('Настройка сервера')
            ->setPrice(800000)
            ->setCost(300000);

        $item = new TicketServiceItem(
            $ticket,
            $service,
            2
        );

        // Изменяем цену в каталоге
        $service->setPrice(1000000);
        $service->setCost(500000);

        // Историческая цена должна сохраниться
        self::assertSame(800000, $item->getUnitPrice());
        self::assertSame(300000, $item->getUnitCost());

        $result = (new ProfitabilityService())
            ->calculateTicket([$item], 10);

        self::assertSame(1600000, $result['subtotal']);
        self::assertSame(1440000, $result['revenue']);
        self::assertSame(600000, $result['cost']);
        self::assertSame(840000, $result['grossProfit']);
    }

    public function testInternalTicketCannotHaveItems(): void
    {
        $ticket = new Ticket();

        $service = (new Service())
            ->setName('Диагностика')
            ->setPrice(100000)
            ->setCost(30000);

        $this->expectException(\DomainException::class);

        new TicketServiceItem($ticket, $service, 1);
    }

    public function testEmptyTicket(): void
    {
        $result = (new ProfitabilityService())
            ->calculateTicket([], 0);

        self::assertSame(0, $result['revenue']);
        self::assertSame(0, $result['grossProfit']);
        self::assertNull($result['grossMargin']);
    }
}

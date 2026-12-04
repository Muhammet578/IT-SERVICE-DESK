<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TicketServiceItem;

final class ProfitabilityService
{
    private const MAX_TOTAL = 1_000_000_000_000_000;

    /**
     * Все денежные значения передаются в копейках.
     */
    public function calculate(
        int $subtotal,
        int $cost,
        int $discountPercent = 0
    ): array {
        if (
            $subtotal < 0 || $cost < 0
            || $subtotal > self::MAX_TOTAL
            || $cost > self::MAX_TOTAL
        ) {
            throw new \InvalidArgumentException(
                'Некорректная денежная сумма.'
            );
        }

        if ($discountPercent < 0 || $discountPercent > 100) {
            throw new \InvalidArgumentException(
                'Скидка должна быть от 0 до 100%.'
            );
        }

        // Округление скидки до ближайшей копейки
        $discount = intdiv(
            $subtotal * $discountPercent + 50,
            100
        );

        $revenue = $subtotal - $discount;
        $grossProfit = $revenue - $cost;

        // При нулевой выручке маржа не определена
        $grossMargin = $revenue === 0
            ? null
            : round($grossProfit / $revenue * 100, 2);

        return [
            'subtotal' => $subtotal,
            'discountPercent' => $discountPercent,
            'discount' => $discount,
            'revenue' => $revenue,
            'cost' => $cost,
            'grossProfit' => $grossProfit,
            'grossMargin' => $grossMargin,
        ];
    }

    /**
     * @param iterable<TicketServiceItem> $items
     */
    public function calculateTicket(
        iterable $items,
        int $discountPercent = 0
    ): array {
        $subtotal = 0;
        $cost = 0;

        foreach ($items as $item) {
            $subtotal += $item->getSubtotal();
            $cost += $item->getTotalCost();

            if (
                $subtotal > self::MAX_TOTAL
                || $cost > self::MAX_TOTAL
            ) {
                throw new \InvalidArgumentException(
                    'Превышена допустимая сумма заявки.'
                );
            }
        }

        return $this->calculate(
            $subtotal,
            $cost,
            $discountPercent
        );
    }

    // Сравнение сценариев продажи услуг со скидкой и без неё
    public function simulateDiscount(
        int $quantity,
        int $price,
        int $cost,
        int $discountPercent
    ): array {
        if (
            $quantity < 1 || $quantity > 100000
            || $price < 0 || $price > 2147483647
            || $cost < 0 || $cost > 2147483647
        ) {
            throw new \InvalidArgumentException(
                'Некорректные параметры расчёта.'
            );
        }

        $subtotal = $quantity * $price;
        $totalCost = $quantity * $cost;

        $withoutDiscount = $this->calculate(
            $subtotal,
            $totalCost,
            0
        );

        $withDiscount = $this->calculate(
            $subtotal,
            $totalCost,
            $discountPercent
        );

        $targetProfit = $withoutDiscount['grossProfit'];

        // Прибыль с единицы после скидки,
        // умноженная на 100 для целочисленного расчёта
        $unitProfitScaled =
            $price * (100 - $discountPercent) - $cost * 100;

        $requiredQuantity = null;
        $growthPercent = null;

        if ($withDiscount['grossProfit'] >= $targetProfit) {
            $requiredQuantity = $quantity;
            $growthPercent = 0.0;
        } elseif ($unitProfitScaled > 0) {

            // Учитываем округление общей скидки до копейки
            $numerator = $targetProfit * 100 - 49;

            $requiredQuantity = max(
                $quantity,
                intdiv(
                    $numerator + $unitProfitScaled - 1,
                    $unitProfitScaled
                )
            );

            $growthPercent = round(
                ($requiredQuantity - $quantity) / $quantity * 100,
                2
            );
        }

        return [
            'withoutDiscount' => $withoutDiscount,
            'withDiscount' => $withDiscount,
            'profitDifference' =>
            $withDiscount['grossProfit'] - $targetProfit,
            'requiredQuantity' => $requiredQuantity,
            'growthPercent' => $growthPercent,
        ];
    }
}

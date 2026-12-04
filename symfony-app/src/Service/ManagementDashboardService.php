<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

final class ManagementDashboardService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ProfitabilityService $profitability
    ) {}

    public function getStatistics(
        \DateTimeImmutable $from,
        \DateTimeImmutable $to
    ): array {
        $params = [
            'from' => $from->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
        ];

        // Количество внутренних и коммерческих заявок
        $types = $this->connection->fetchAllAssociative(
            'SELECT type, COUNT(*) AS total
             FROM tickets
             WHERE created_at >= :from AND created_at < :to
             GROUP BY type',
            $params
        );

        $internal = 0;
        $commercial = 0;

        foreach ($types as $row) {
            if ($row['type'] === 'COMMERCIAL') {
                $commercial = (int) $row['total'];
            } else {
                $internal += (int) $row['total'];
            }
        }

        // Распределение заявок по статусам
        $statuses = $this->connection->fetchAllAssociative(
            'SELECT s.name, COUNT(t.id) AS total
             FROM statuses s
             LEFT JOIN tickets t
                ON t.status_id = s.id
                AND t.created_at >= :from
                AND t.created_at < :to
             GROUP BY s.id, s.name
             ORDER BY s.id',
            $params
        );

        // Финансовые показатели каждой закрытой заявки
        $rows = $this->connection->fetchAllAssociative(
            "SELECT
                t.id,
                t.discount_percent,
                c.id AS customer_id,
                c.name AS customer_name,
                COALESCE(SUM(i.unit_price * i.quantity), 0) AS subtotal,
                COALESCE(SUM(i.unit_cost * i.quantity), 0) AS cost
             FROM tickets t
             JOIN statuses s ON s.id = t.status_id
             LEFT JOIN customers c ON c.id = t.customer_id
             LEFT JOIN ticket_service_items i ON i.ticket_id = t.id
             WHERE t.type = 'COMMERCIAL'
                AND s.name = 'Закрыта'
                AND t.created_at >= :from
                AND t.created_at < :to
             GROUP BY
                t.id,
                t.discount_percent,
                c.id,
                c.name",
            $params
        );

        $subtotal = 0;
        $discount = 0;
        $revenue = 0;
        $cost = 0;
        $customers = [];

        foreach ($rows as $row) {
            $result = $this->profitability->calculate(
                (int) $row['subtotal'],
                (int) $row['cost'],
                (int) $row['discount_percent']
            );

            $subtotal += $result['subtotal'];
            $discount += $result['discount'];
            $revenue += $result['revenue'];
            $cost += $result['cost'];

            if ($row['customer_id'] !== null) {
                $id = (int) $row['customer_id'];

                if (!isset($customers[$id])) {
                    $customers[$id] = [
                        'name' => $row['customer_name'],
                        'revenue' => 0,
                        'tickets' => 0,
                    ];
                }

                $customers[$id]['revenue'] += $result['revenue'];
                $customers[$id]['tickets']++;
            }
        }

        $grossProfit = $revenue - $cost;

        $grossMargin = $revenue > 0
            ? round($grossProfit / $revenue * 100, 2)
            : null;

        // Топ клиентов по выручке после скидок
        uasort(
            $customers,
            static fn(array $a, array $b): int =>
            $b['revenue'] <=> $a['revenue']
        );

        $topCustomers = array_slice($customers, 0, 5);

        // Топ услуг по количеству оказанных услуг
        $topServices = $this->connection->fetchAllAssociative(
            "SELECT
                s.name,
                SUM(i.quantity) AS total,
                SUM(i.unit_price * i.quantity) AS amount
             FROM ticket_service_items i
             JOIN services s ON s.id = i.service_id
             JOIN tickets t ON t.id = i.ticket_id
             JOIN statuses st ON st.id = t.status_id
             WHERE t.type = 'COMMERCIAL'
                AND st.name = 'Закрыта'
                AND t.created_at >= :from
                AND t.created_at < :to
             GROUP BY s.id, s.name
             ORDER BY total DESC, s.id ASC
             LIMIT 5",
            $params
        );

        $topCategories = $this->connection->fetchAllAssociative(
            'SELECT c.name, COUNT(t.id) AS total
             FROM tickets t
             JOIN categories c ON c.id = t.category_id
             WHERE t.created_at >= :from AND t.created_at < :to
             GROUP BY c.id, c.name
             ORDER BY total DESC, c.id ASC
             LIMIT 5',
            $params
        );

        $customerCount = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM customers'
        );

        $newCustomers = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM customers
             WHERE created_at >= :from AND created_at < :to',
            $params
        );

        $workMinutes = (int) $this->connection->fetchOne(
            'SELECT COALESCE(SUM(duration_minutes), 0)
             FROM ticket_work_logs
             WHERE created_at >= :from AND created_at < :to',
            $params
        );

        $completedCommercial = count($rows);

        return [
            'totalTickets' => $internal + $commercial,
            'internalTickets' => $internal,
            'commercialTickets' => $commercial,
            'completedCommercial' => $completedCommercial,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'revenue' => $revenue,
            'cost' => $cost,
            'grossProfit' => $grossProfit,
            'grossMargin' => $grossMargin,
            'averageTicket' => $completedCommercial > 0
                ? intdiv($revenue, $completedCommercial)
                : 0,
            'customerCount' => $customerCount,
            'newCustomers' => $newCustomers,
            'workMinutes' => $workMinutes,
            'statuses' => $statuses,
            'topCustomers' => $topCustomers,
            'topServices' => $topServices,
            'topCategories' => $topCategories,
        ];
    }
}

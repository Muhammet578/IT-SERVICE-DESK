<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Ticket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\DTO\Api\ListQuery;

/**
 * @extends ServiceEntityRepository<Category>
 */
final class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Пять категорий с наибольшим количеством заявок.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findTopByTicketCount(int $limit = 5): array
    {
        return $this->createQueryBuilder('c')
            ->select(
                'c.id AS id',
                'c.name AS name',
                'COUNT(t.id) AS ticketsCount'
            )
            ->leftJoin(
                Ticket::class,
                't',
                'WITH',
                't.category = c'
            )
            ->groupBy('c.id')
            ->addGroupBy('c.name')
            ->orderBy('ticketsCount', 'DESC')
            ->addOrderBy('c.id', 'ASC')
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getArrayResult();
    }
    public function paginate(ListQuery $query): array
    {
        $qb = $this->createQueryBuilder('c');

        if ($query->search !== null && trim($query->search) !== '') {
            $qb->andWhere('c.name LIKE :search')
                ->setParameter(
                    'search',
                    '%' . trim($query->search) . '%'
                );
        }

        $total = (int) (clone $qb)
            ->select('COUNT(c.id)')
            ->getQuery()
            ->getSingleScalarResult();

        [$field, $direction] = match ($query->sort) {
            'id' => ['c.id', 'ASC'],
            '-id' => ['c.id', 'DESC'],
            'name' => ['c.name', 'ASC'],
            '-name' => ['c.name', 'DESC'],
            default => throw new \InvalidArgumentException(
                'Недопустимый параметр сортировки'
            ),
        };

        $items = $qb
            ->orderBy($field, $direction)
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult($query->getOffset())
            ->setMaxResults($query->limit)
            ->getQuery()
            ->getResult();

        return [
            'items' => $items,
            'total' => $total,
        ];
    }
}

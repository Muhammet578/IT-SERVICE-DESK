<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Customer> */
final class CustomerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    // Поиск, фильтрация и пагинация клиентов
    public function findForCatalog(
        string $search,
        string $status,
        int $page,
        int $limit = 20
    ): Paginator {
        $qb = $this->createQueryBuilder('c');

        if ($search !== '') {
            $qb->andWhere(
                '(c.name LIKE :search
                OR c.companyName LIKE :search
                OR c.email LIKE :search
                OR c.phone LIKE :search)'
            )
                ->setParameter('search', '%' . $search . '%');
        }

        if (in_array($status, ['active', 'inactive'], true)) {
            $qb->andWhere('c.isActive = :active')
                ->setParameter('active', $status === 'active');
        }

        $qb->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setFirstResult((max(1, $page) - 1) * $limit)
            ->setMaxResults($limit);

        return new Paginator($qb, false);
    }

    public function findActive(): array
    {
        return $this->findBy(
            ['isActive' => true],
            ['name' => 'ASC']
        );
    }
}

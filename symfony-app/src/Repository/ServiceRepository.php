<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Service;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Service> */
final class ServiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Service::class);
    }

    // Поиск и фильтрация каталога услуг
    public function findForCatalog(
        string $search,
        string $status,
        int $page,
        int $limit = 20
    ): Paginator {
        $qb = $this->createQueryBuilder('s');

        if ($search !== '') {
            $qb->andWhere(
                '(s.name LIKE :search OR s.description LIKE :search)'
            )
                ->setParameter('search', '%' . $search . '%');
        }

        if (in_array($status, ['active', 'inactive'], true)) {
            $qb->andWhere('s.isActive = :active')
                ->setParameter('active', $status === 'active');
        }

        $qb->orderBy('s.name', 'ASC')
            ->addOrderBy('s.id', 'ASC')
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

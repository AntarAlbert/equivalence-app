<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Considerant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Considerant>
 */
class ConsiderantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Considerant::class);
    }

    /**
     * @return Considerant[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('c')
            ->orderBy('c.ordre', 'ASC')
            ->addOrderBy('c.date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Considerant[]
     */
    public function findByArreteOrdered(int $arreteId): array
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.arreteConsiderants', 'ac')
            ->where('ac.arrete = :arreteId')
            ->setParameter('arreteId', $arreteId)
            ->orderBy('ac.ordre', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Considerant[]
     */
    public function findByType(string $type): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.type = :type')
            ->setParameter('type', $type)
            ->orderBy('c.date', 'DESC')
            ->getQuery()
            ->getResult();
    }
}

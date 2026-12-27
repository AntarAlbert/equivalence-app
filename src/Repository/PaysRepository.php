<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Pays;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Pays>
 */
class PaysRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Pays::class);
    }

    public function findOneByAlpha2(string $alpha2): ?Pays
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.alpha2 = :alpha2')
            ->setParameter('alpha2', mb_strtoupper($alpha2, 'UTF-8'))
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByAlpha3(string $alpha3): ?Pays
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.alpha3 = :alpha3')
            ->setParameter('alpha3', mb_strtoupper($alpha3, 'UTF-8'))
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByCode(int $code): ?Pays
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.code = :code')
            ->setParameter('code', $code)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Pays[]
     */
    public function findAllOrdered(): array
    {
        return $this->findAllOrderedByNomFr();
    }

    /**
     * @return Pays[]
     */
    public function findAllOrderedByNomFr(): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.nomFrFr', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Pays[]
     */
    public function findAllOrderedByAlpha2(): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.alpha2', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Pays[]
     */
    public function searchByNomFr(string $searchTerm): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.nomFrFr LIKE :term')
            ->setParameter('term', '%' . $searchTerm . '%')
            ->orderBy('p.nomFrFr', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function createSearchQueryBuilder(string $search = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('p')
            ->orderBy('p.nomFrFr', 'ASC');

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $qb->andWhere('
                LOWER(p.nomFrFr) LIKE :search
                OR LOWER(p.nomEnGb) LIKE :search
                OR LOWER(p.alpha2) LIKE :search
                OR LOWER(p.alpha3) LIKE :search
            ')->setParameter('search', '%' . mb_strtolower($trimmed, 'UTF-8') . '%');
        }

        return $qb;
    }
}

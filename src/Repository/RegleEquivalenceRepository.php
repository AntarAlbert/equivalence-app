<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Diplome;
use App\Entity\RegleEquivalence;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RegleEquivalence>
 */
class RegleEquivalenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RegleEquivalence::class);
    }

    public function createVisibleSearchQueryBuilder(string $search = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('r')
            ->leftJoin('r.diplome', 'd')
            ->leftJoin('d.etablissement', 'e')
            ->addSelect('d', 'e')
            ->where('r.deletedAt IS NULL')
            ->orderBy('r.dateDebut', 'DESC')
            ->addOrderBy('r.id', 'DESC');

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $qb->andWhere('
                LOWER(d.titre) LIKE :search
                OR LOWER(e.nom) LIKE :search
                OR LOWER(r.categorie) LIKE :search
                OR LOWER(r.texteReference) LIKE :search
            ')->setParameter('search', '%' . mb_strtolower($trimmed, 'UTF-8') . '%');
        }

        return $qb;
    }

    /**
     * @return RegleEquivalence[]
     */
    public function findVisible(): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.diplome', 'd')
            ->addSelect('d')
            ->andWhere('r.deletedAt IS NULL')
            ->orderBy('r.dateDebut', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function hasOverlap(
        ?Diplome $diplome,
        ?\DateTimeInterface $dateDebut,
        ?\DateTimeInterface $dateFin,
        ?int $excludeId = null
    ): bool {
        if ($diplome === null || $dateDebut === null) {
            return false;
        }

        $normalizedStart = \DateTimeImmutable::createFromInterface($dateDebut)->setTime(0, 0, 0);

        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.diplome = :diplome')
            ->andWhere('r.actif = true')
            ->andWhere('r.deletedAt IS NULL')
            ->setParameter('diplome', $diplome);

        if ($excludeId !== null) {
            $qb->andWhere('r.id != :excludeId')
                ->setParameter('excludeId', $excludeId);
        }

        $qb->andWhere('(r.dateFin IS NULL OR r.dateFin >= :dateDebut)')
            ->setParameter('dateDebut', $normalizedStart);

        if ($dateFin !== null) {
            $normalizedEnd = \DateTimeImmutable::createFromInterface($dateFin)->setTime(0, 0, 0);
            $qb->andWhere('(r.dateDebut <= :dateFin)')
                ->setParameter('dateFin', $normalizedEnd);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    public function findActiveRule(
        ?Diplome $diplome,
        ?\DateTimeInterface $date
    ): ?RegleEquivalence {
        if ($diplome === null || $date === null) {
            return null;
        }

        $normalizedDate = \DateTimeImmutable::createFromInterface($date)->setTime(0, 0, 0);

        return $this->createQueryBuilder('r')
            ->andWhere('r.diplome = :diplome')
            ->andWhere('r.actif = true')
            ->andWhere('r.deletedAt IS NULL')
            ->andWhere('r.dateDebut <= :date')
            ->andWhere('(r.dateFin IS NULL OR r.dateFin >= :date)')
            ->setParameter('diplome', $diplome)
            ->setParameter('date', $normalizedDate)
            ->orderBy('r.dateDebut', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return RegleEquivalence[]
     */
    public function findActiveRulesForDiplome(Diplome $diplome): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.diplome = :diplome')
            ->andWhere('r.actif = true')
            ->andWhere('r.deletedAt IS NULL')
            ->setParameter('diplome', $diplome)
            ->orderBy('r.dateDebut', 'DESC')
            ->getQuery()
            ->getResult();
    }
}

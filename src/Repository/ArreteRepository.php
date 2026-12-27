<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Arrete;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Arrete>
 */
class ArreteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Arrete::class);
    }

    public function createSearchQueryBuilder(string $search = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('a')
            ->leftJoin('a.equivalence', 'e')
            ->addSelect('e')
            ->orderBy('a.dateArrete', 'DESC')
            ->addOrderBy('a.id', 'DESC');

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $qb->andWhere('
                LOWER(a.numeroArrete) LIKE :search
                OR LOWER(a.titre) LIKE :search
                OR LOWER(e.numeroDossier) LIKE :search
                OR LOWER(e.nom) LIKE :search
                OR LOWER(e.prenom) LIKE :search
            ')->setParameter('search', '%' . mb_strtolower($trimmed, 'UTF-8') . '%');
        }

        return $qb;
    }

    /**
     * @return Arrete[]
     */
    public function findAllOrderedByDate(): array
    {
        return $this->createQueryBuilder('a')
            ->orderBy('a.dateArrete', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByNumero(string $numero): ?Arrete
    {
        return $this->createQueryBuilder('a')
            ->where('a.numeroArrete = :numero')
            ->setParameter('numero', $numero)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return Arrete[]
     */
    public function findByEquivalence(int $equivalenceId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.equivalence = :equivalenceId')
            ->setParameter('equivalenceId', $equivalenceId)
            ->orderBy('a.dateArrete', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countForYear(int $year): int
    {
        $start = new \DateTimeImmutable("$year-01-01");
        $end = new \DateTimeImmutable(($year + 1) . '-01-01');

        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.dateArrete >= :start')
            ->andWhere('a.dateArrete < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Génère le prochain numéro d'arrêté séquentiel pour l'année courante sans collision après suppression.
     * Format : NNN/YYYY (ex: 001/2026)
     */
    public function getNextNumero(?int $year = null): string
    {
        $year ??= (int) date('Y');
        $rows = $this->createQueryBuilder('a')
            ->select('a.numeroArrete')
            ->where('a.numeroArrete LIKE :pattern')
            ->setParameter('pattern', '%/' . $year)
            ->getQuery()
            ->getScalarResult();

        $maxNumber = 0;
        foreach ($rows as $row) {
            $numero = is_array($row) ? (string) ($row['numeroArrete'] ?? '') : (string) $row;
            $parts = explode('/', $numero, 2);
            if (count($parts) === 2 && (int) $parts[1] === $year && ctype_digit($parts[0])) {
                $maxNumber = max($maxNumber, (int) $parts[0]);
            }
        }

        $nextNumber = str_pad((string) ($maxNumber + 1), 3, '0', STR_PAD_LEFT);
        return sprintf('%s/%d', $nextNumber, $year);
    }
}

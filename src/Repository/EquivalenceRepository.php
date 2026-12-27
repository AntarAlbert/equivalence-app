<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Diplome;
use App\Entity\Equivalence;
use App\Entity\User;
use App\Enum\EquivalenceStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Knp\Component\Pager\Pagination\PaginationInterface;
use Knp\Component\Pager\PaginatorInterface;

/**
 * @extends ServiceEntityRepository<Equivalence>
 */
class EquivalenceRepository extends ServiceEntityRepository
{
    public const ALLOWED_STATUSES = [
        EquivalenceStatus::Draft->value,
        EquivalenceStatus::Submitted->value,
        EquivalenceStatus::InReview->value,
        EquivalenceStatus::InCommittee->value,
        EquivalenceStatus::Approved->value,
        EquivalenceStatus::Rejected->value,
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Equivalence::class);
    }

    public function createFilteredListQueryBuilder(
        string $search = '',
        ?EquivalenceStatus $status = null,
        ?User $restrictedOwner = null
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.diplomeReference', 'd')
            ->leftJoin('d.etablissement', 'et')
            ->leftJoin('et.pays', 'p')
            ->addSelect('d', 'et', 'p')
            ->orderBy('e.createdAt', 'DESC');

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $qb->andWhere('
                LOWER(e.numeroDossier) LIKE :search OR
                LOWER(e.nom) LIKE :search OR
                LOWER(e.prenom) LIKE :search OR
                LOWER(e.email) LIKE :search OR
                LOWER(d.titre) LIKE :search OR
                LOWER(et.nom) LIKE :search OR
                LOWER(p.nomFrFr) LIKE :search
            ')->setParameter('search', '%' . mb_strtolower($trimmedSearch, 'UTF-8') . '%');
        }

        if ($status !== null) {
            $qb->andWhere('e.status = :status')
                ->setParameter('status', $status->value);
        }

        if ($restrictedOwner !== null) {
            $qb->andWhere('e.user = :user')
                ->setParameter('user', $restrictedOwner);
        }

        return $qb;
    }

    public function createByStatusQueryBuilder(EquivalenceStatus $status): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.diplomeReference', 'd')
            ->leftJoin('d.etablissement', 'et')
            ->leftJoin('et.pays', 'p')
            ->addSelect('d', 'et', 'p')
            ->where('e.status = :status')
            ->setParameter('status', $status->value)
            ->orderBy('e.createdAt', 'DESC');
    }

    public function createDecidedQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.diplomeReference', 'd')
            ->addSelect('d')
            ->where('e.status IN (:statuses)')
            ->setParameter('statuses', EquivalenceStatus::decidedValues())
            ->orderBy('e.updatedAt', 'DESC');
    }

    public function createEligibleForArreteQueryBuilder(?Equivalence $currentEquivalence = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.arrete', 'a')
            ->orderBy('e.createdAt', 'DESC');

        if ($currentEquivalence instanceof Equivalence && $currentEquivalence->getId() !== null) {
            $qb->where('(e.status = :approved AND a.id IS NULL) OR e.id = :currentId')
                ->setParameter('approved', EquivalenceStatus::Approved->value)
                ->setParameter('currentId', $currentEquivalence->getId());
        } else {
            $qb->where('e.status = :approved AND a.id IS NULL')
                ->setParameter('approved', EquivalenceStatus::Approved->value);
        }

        return $qb;
    }

    /**
     * @return Equivalence[]
     */
    public function findLastDecided(int $limit = 10): array
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.status IN (:statuses)')
            ->setParameter('statuses', EquivalenceStatus::decidedValues())
            ->orderBy('e.updatedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Equivalence[]
     */
    public function findAllWithDiplome(): array
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.diplomeReference', 'd')
            ->addSelect('d')
            ->orderBy('e.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findWithRelations(int $id): ?Equivalence
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.diplomeReference', 'd')
            ->addSelect('d')
            ->leftJoin('d.etablissement', 'et')
            ->addSelect('et')
            ->leftJoin('et.pays', 'p')
            ->addSelect('p')
            ->leftJoin('e.nationalite', 'n')
            ->addSelect('n')
            ->leftJoin('e.documents', 'doc')
            ->addSelect('doc')
            ->where('e.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Statistiques globales de tous les dossiers groupés par statut (1 seule requête SQL).
     *
     * @return array<string, int>
     */
    public function countAllByStatus(): array
    {
        $results = $this->createQueryBuilder('e')
            ->select('e.status AS status')
            ->addSelect('COUNT(e.id) AS total')
            ->groupBy('e.status')
            ->getQuery()
            ->getArrayResult();

        $stats = array_fill_keys(self::ALLOWED_STATUSES, 0);
        foreach ($results as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $stats)) {
                $stats[$status] = (int) $row['total'];
            }
        }

        return $stats;
    }

    /**
     * @return array<string, int>
     */
    public function countByDiplomeAndStatus(Diplome $diplome): array
    {
        $results = $this->createQueryBuilder('e')
            ->select('e.status AS status')
            ->addSelect('COUNT(e.id) AS total')
            ->where('e.diplomeReference = :diplome')
            ->setParameter('diplome', $diplome)
            ->groupBy('e.status')
            ->getQuery()
            ->getArrayResult();

        $stats = array_fill_keys(self::ALLOWED_STATUSES, 0);
        foreach ($results as $row) {
            $status = (string) $row['status'];
            if (array_key_exists($status, $stats)) {
                $stats[$status] = (int) $row['total'];
            }
        }
        return $stats;
    }

    public function createFilteredByDiplomeQueryBuilder(
        Diplome $diplome,
        ?string $status = null,
        ?string $search = null
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('e')
            ->where('e.diplomeReference = :diplome')
            ->setParameter('diplome', $diplome)
            ->orderBy('e.createdAt', 'DESC');

        if ($status !== null && in_array($status, self::ALLOWED_STATUSES, true)) {
            $qb->andWhere('e.status = :status')->setParameter('status', $status);
        }
        if ($search !== null && trim($search) !== '') {
            $search = mb_substr(trim($search), 0, 100);
            $qb->andWhere('LOWER(e.nom) LIKE LOWER(:search) OR LOWER(e.prenom) LIKE LOWER(:search) OR LOWER(e.numeroDossier) LIKE LOWER(:search)')
                ->setParameter('search', '%' . $search . '%');
        }
        return $qb;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function paginateForDiplome(
        int $diplomeId,
        PaginatorInterface $paginator,
        int $page,
        array $filters = []
    ): PaginationInterface {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.diplomeReference', 'd')
            ->addSelect('d')
            ->where('d.id = :diplomeId')
            ->setParameter('diplomeId', $diplomeId)
            ->orderBy('e.createdAt', 'DESC');

        $status = $filters['status'] ?? $filters['statut'] ?? null;
        if (!empty($status) && in_array((string) $status, self::ALLOWED_STATUSES, true)) {
            $qb->andWhere('e.status = :status')->setParameter('status', (string) $status);
        }
        if (!empty($filters['nom'])) {
            $qb->andWhere('LOWER(e.nom) LIKE LOWER(:nom) OR LOWER(e.prenom) LIKE LOWER(:nom)')
                ->setParameter('nom', '%' . trim((string) $filters['nom']) . '%');
        }
        if (!empty($filters['numero'])) {
            $qb->andWhere('LOWER(e.numeroDossier) LIKE LOWER(:numero)')
                ->setParameter('numero', '%' . trim((string) $filters['numero']) . '%');
        }

        return $paginator->paginate($qb, max(1, $page), 20);
    }

    /**
     * Retourne le prochain numéro de dossier séquentiel pour l'année en cours.
     * Format : <numéro séquentiel>/<année> (ex: 1/2026)
     */
    public function getNextNumeroDossierForCurrentYear(?int $year = null): string
    {
        $year ??= (int) date('Y');
        $pattern = '%/' . $year;

        $rows = $this->createQueryBuilder('e')
            ->select('e.numeroDossier')
            ->where('e.numeroDossier LIKE :pattern')
            ->setParameter('pattern', $pattern)
            ->getQuery()
            ->getScalarResult();

        $maxNumber = 0;
        foreach ($rows as $row) {
            $numero = is_array($row) ? (string) ($row['numeroDossier'] ?? '') : (string) $row;
            $parts = explode('/', $numero, 2);
            if (count($parts) === 2 && (int) $parts[1] === $year && ctype_digit($parts[0])) {
                $maxNumber = max($maxNumber, (int) $parts[0]);
            }
        }

        return sprintf('%d/%d', $maxNumber + 1, $year);
    }
}

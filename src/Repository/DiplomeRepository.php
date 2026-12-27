<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Diplome;
use App\Entity\Etablissement;
use App\Enum\DiplomeValidationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Diplome>
 */
class DiplomeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Diplome::class);
    }

    /**
     * Recherche les diplômes par pays (code alpha-2 ou nom français).
     *
     * @return Diplome[]
     */
    public function findByPays(string $pays): array
    {
        $normalized = mb_strtoupper(trim($pays), 'UTF-8');

        return $this->createQueryBuilder('d')
            ->innerJoin('d.etablissement', 'e')
            ->innerJoin('e.pays', 'p')
            ->addSelect('e', 'p')
            ->andWhere('UPPER(p.alpha2) = :pays OR UPPER(p.nomFrFr) = :pays')
            ->setParameter('pays', $normalized)
            ->orderBy('d.titre', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche les diplômes ayant une règle active pour un cadre et une échelle donnés.
     *
     * @return Diplome[]
     */
    public function findByCadreEtEchelle(string $cadre, string $echelle): array
    {
        return $this->createQueryBuilder('d')
            ->innerJoin('d.reglesEquivalence', 'r')
            ->andWhere('r.cadre = :cadre')
            ->andWhere('r.echelle = :echelle')
            ->andWhere('r.actif = true')
            ->andWhere('r.deletedAt IS NULL')
            ->setParameter('cadre', $cadre)
            ->setParameter('echelle', $echelle)
            ->orderBy('d.titre', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Diplome[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('e', 'p')
            ->orderBy('e.nom', 'ASC')
            ->addOrderBy('d.titre', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findWithRelations(int $id): ?Diplome
    {
        return $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->addSelect('e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('p')
            ->where('d.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function createCommissionFilterQueryBuilder(
        ?DiplomeValidationStatus $status = null,
        string $search = ''
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->leftJoin('d.etablissementSource', 'es')
            ->leftJoin('d.proposedBy', 'u')
            ->addSelect('e', 'es', 'u')
            ->orderBy('d.createdAt', 'DESC');

        if ($status !== null) {
            $qb->andWhere('d.validationStatus = :status')
                ->setParameter('status', $status->value);
        }

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $qb->andWhere('LOWER(d.titre) LIKE :search OR LOWER(e.nom) LIKE :search OR LOWER(es.nom) LIKE :search')
                ->setParameter('search', '%' . mb_strtolower($trimmedSearch, 'UTF-8') . '%');
        }

        return $qb;
    }

    public function createForEtablissementQueryBuilder(
        ?Etablissement $etablissement,
        bool $isAdmin,
        string $search = ''
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->leftJoin('d.etablissementSource', 'es')
            ->addSelect('e', 'es')
            ->orderBy('d.createdAt', 'DESC');

        if (!$isAdmin) {
            $qb->where('d.etablissementSource = :etablissement OR d.etablissement = :etablissement')
                ->setParameter('etablissement', $etablissement);
        } else {
            $qb->where('d.etablissementSource IS NOT NULL OR d.proposedBy IS NOT NULL');
        }

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $qb->andWhere('LOWER(d.titre) LIKE :search OR LOWER(e.nom) LIKE :search OR LOWER(es.nom) LIKE :search')
                ->setParameter('search', '%' . mb_strtolower($trimmedSearch, 'UTF-8') . '%');
        }

        return $qb;
    }

    public function createAdminSearchQueryBuilder(string $search = '', string $paysId = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('e', 'p')
            ->orderBy('d.titre', 'ASC');

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $qb->andWhere('
                LOWER(d.titre) LIKE :search
                OR LOWER(d.organisme) LIKE :search
                OR LOWER(e.nom) LIKE :search
                OR LOWER(e.ville) LIKE :search
            ')->setParameter('search', '%' . mb_strtolower($trimmedSearch, 'UTF-8') . '%');
        }

        $trimmedPays = trim($paysId);
        if ($trimmedPays !== '') {
            $qb->andWhere('p.id = :pays')
                ->setParameter('pays', $trimmedPays);
        }

        return $qb;
    }

    /**
     * @return array{totalDiplomes: int, totalEtablissements: int, totalPays: int}
     */
    public function getReferentielStats(): array
    {
        return [
            'totalDiplomes' => (int) $this->createQueryBuilder('d')
                ->select('COUNT(d.id)')
                ->getQuery()
                ->getSingleScalarResult(),
            'totalEtablissements' => (int) $this->createQueryBuilder('d')
                ->leftJoin('d.etablissement', 'e')
                ->select('COUNT(DISTINCT e.id)')
                ->getQuery()
                ->getSingleScalarResult(),
            'totalPays' => (int) $this->createQueryBuilder('d')
                ->leftJoin('d.etablissement', 'e')
                ->leftJoin('e.pays', 'p')
                ->select('COUNT(DISTINCT p.id)')
                ->getQuery()
                ->getSingleScalarResult(),
        ];
    }

    public function createSelectableForObtenuQueryBuilder(?Etablissement $etablissement = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->addSelect('e')
            ->orderBy('d.titre', 'ASC');

        if ($etablissement !== null) {
            $qb->where('d.etablissement = :etab OR d.etablissementSource = :etab')
                ->setParameter('etab', $etablissement);
        }

        return $qb;
    }

    /**
     * @return Diplome[]
     */
    public function findSelectableForObtenu(?Etablissement $etablissement = null): array
    {
        return $this->createSelectableForObtenuQueryBuilder($etablissement)
            ->getQuery()
            ->getResult();
    }

    public function createApprovedForCandidateFormQueryBuilder(?Diplome $currentDiplome = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('d')
            ->leftJoin('d.etablissement', 'e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('e', 'p')
            ->orderBy('d.titre', 'ASC');

        if ($currentDiplome !== null && $currentDiplome->getId() !== null) {
            $qb->where('d.validationStatus = :approved OR d.id = :currentId')
                ->setParameter('approved', DiplomeValidationStatus::Approved->value)
                ->setParameter('currentId', $currentDiplome->getId());
        } else {
            $qb->where('d.validationStatus = :approved')
                ->setParameter('approved', DiplomeValidationStatus::Approved->value);
        }

        return $qb;
    }
}

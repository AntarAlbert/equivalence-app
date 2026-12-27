<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Etablissement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Etablissement>
 */
class EtablissementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Etablissement::class);
    }

    /**
     * Récupère tous les établissements triés par nom, avec leur pays.
     *
     * @return Etablissement[]
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('p')
            ->orderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche les établissements par nom (partiel, insensible à la casse).
     *
     * @param string $searchTerm
     * @return Etablissement[]
     */
    public function searchByName(string $searchTerm): array
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('p')
            ->where('LOWER(e.nom) LIKE LOWER(:term)')
            ->setParameter('term', '%' . $searchTerm . '%')
            ->orderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Récupère les établissements d’un pays donné.
     *
     * @param int $paysId
     * @return Etablissement[]
     */
    public function findByPays(int $paysId): array
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('p')
            ->where('p.id = :paysId')
            ->setParameter('paysId', $paysId)
            ->orderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Récupère les établissements qui ont au moins un diplôme associé.
     *
     * @return Etablissement[]
     */
    public function findWithDiplomes(): array
    {
        return $this->createQueryBuilder('e')
            ->innerJoin('e.diplomes', 'd')
            ->addSelect('d')
            ->orderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function createOrderedByNameQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->orderBy('e.nom', 'ASC');
    }

    public function createOrderedWithPaysQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.pays', 'p')
            ->addSelect('p')
            ->orderBy('e.nom', 'ASC');
    }

    public function createAdminSearchQueryBuilder(string $search = '', ?string $paysId = null): QueryBuilder
    {
        $qb = $this->createOrderedWithPaysQueryBuilder();

        $trimmedSearch = trim($search);
        if ($trimmedSearch !== '') {
            $qb->andWhere('
                LOWER(e.nom) LIKE :search
                OR LOWER(e.ville) LIKE :search
                OR LOWER(e.type) LIKE :search
                OR LOWER(p.nomFrFr) LIKE :search
            ')->setParameter('search', '%' . mb_strtolower($trimmedSearch, 'UTF-8') . '%');
        }

        if ($paysId !== null && trim($paysId) !== '') {
            $qb->andWhere('p.id = :pays')
                ->setParameter('pays', trim($paysId));
        }

        return $qb;
    }

    public function countDistinctPays(): int
    {
        return (int) $this->createQueryBuilder('et')
            ->leftJoin('et.pays', 'pa')
            ->select('COUNT(DISTINCT pa.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Nettoie les clés étrangères invalides (remplace les ID 0 par NULL).
     * Cette méthode est utile à exécuter après une migration ou en script.
     */
    public function fixInvalidForeignKeys(): void
    {
        $conn = $this->getEntityManager()->getConnection();
        $conn->executeStatement('UPDATE etablissement SET pays_id = NULL WHERE pays_id = 0');
        $conn->executeStatement('UPDATE etablissement SET pays_id = NULL WHERE pays_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM pays WHERE id = etablissement.pays_id)');
    }
}

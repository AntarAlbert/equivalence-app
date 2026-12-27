<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Diplome;
use App\Entity\DiplomeObtenu;
use App\Entity\Equivalence;
use App\Entity\Etablissement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DiplomeObtenu>
 */
class DiplomeObtenuRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DiplomeObtenu::class);
    }

    public function createForEtablissementQueryBuilder(?Etablissement $etablissement, string $search = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('o')
            ->innerJoin('o.diplome', 'd')
            ->leftJoin('d.etablissement', 'e')
            ->addSelect('d', 'e')
            ->orderBy('o.createdAt', 'DESC');

        if ($etablissement !== null) {
            $qb->andWhere('d.etablissement = :etab OR d.etablissementSource = :etab')
                ->setParameter('etab', $etablissement);
        }

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $upper = mb_strtoupper($trimmed, 'UTF-8');
            $qb->andWhere('
                o.nomNormalise LIKE :upper
                OR o.prenomNormalise LIKE :upper
                OR o.numeroCni LIKE :raw
                OR LOWER(o.numeroDiplome) LIKE LOWER(:raw)
                OR LOWER(d.titre) LIKE LOWER(:raw)
            ')
                ->setParameter('upper', '%' . $upper . '%')
                ->setParameter('raw', '%' . $trimmed . '%');
        }

        return $qb;
    }

    /**
     * Recherche dans le registre officiel des diplômés certifiés par les établissements
     * toute correspondance par numéro CNI ou par identité normalisée (Nom + Prénom).
     *
     * @return DiplomeObtenu[]
     */
    public function findMatchesForEquivalence(Equivalence $equivalence): array
    {
        $cni = $equivalence->getCni();
        $nom = mb_strtoupper(trim($equivalence->getNom()), 'UTF-8');
        $prenom = mb_strtoupper(trim($equivalence->getPrenom()), 'UTF-8');

        $conditions = [];
        $qb = $this->createQueryBuilder('o')
            ->innerJoin('o.diplome', 'd')
            ->leftJoin('d.etablissement', 'e')
            ->addSelect('d', 'e');

        if ($cni !== null && $cni !== '') {
            $conditions[] = 'o.numeroCni = :cni';
            $qb->setParameter('cni', $cni);
        }

        if ($nom !== '' && $prenom !== '') {
            $conditions[] = '(o.nomNormalise = :nom AND o.prenomNormalise = :prenom)';
            $qb->setParameter('nom', $nom)
                ->setParameter('prenom', $prenom);
        }

        if ($conditions === []) {
            return [];
        }

        return $qb
            ->andWhere(implode(' OR ', $conditions))
            ->orderBy('o.anneeObtention', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();
    }

    public function existsDuplicate(
        Diplome $diplome,
        string $nomNormalise,
        string $prenomNormalise,
        ?string $numeroCni,
        ?string $numeroDiplome,
        ?string $anneeObtention
    ): bool {
        $qb = $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.diplome = :diplome')
            ->setParameter('diplome', $diplome);

        if ($numeroCni !== null && $numeroCni !== '') {
            $qb->andWhere('o.numeroCni = :cni')
                ->setParameter('cni', $numeroCni);

            return (int) $qb->getQuery()->getSingleScalarResult() > 0;
        }

        if ($numeroDiplome !== null && $numeroDiplome !== '') {
            $qb->andWhere('LOWER(o.numeroDiplome) = :numDip')
                ->setParameter('numDip', mb_strtolower($numeroDiplome, 'UTF-8'));

            return (int) $qb->getQuery()->getSingleScalarResult() > 0;
        }

        $qb->andWhere('o.nomNormalise = :nom AND o.prenomNormalise = :prenom')
            ->setParameter('nom', $nomNormalise)
            ->setParameter('prenom', $prenomNormalise);

        if ($anneeObtention !== null && $anneeObtention !== '') {
            $qb->andWhere('o.anneeObtention = :annee')
                ->setParameter('annee', $anneeObtention);
        } else {
            $qb->andWhere('o.anneeObtention IS NULL');
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}

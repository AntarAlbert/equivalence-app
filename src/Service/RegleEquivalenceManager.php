<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\RegleEquivalence;
use App\Repository\RegleEquivalenceRepository;
use Doctrine\ORM\EntityManagerInterface;

final class RegleEquivalenceManager
{
    private const string OPEN_ENDED_SENTINEL_DATE = '9999-12-31';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RegleEquivalenceRepository $repository,
    ) {
    }

    public function save(RegleEquivalence $regle): void
    {
        $diplome = $regle->getDiplome();
        if ($diplome === null) {
            throw new \LogicException('Le diplôme associé à la règle est obligatoire.');
        }

        $newStart = $regle->getDateDebut()?->setTime(0, 0, 0);
        $newEnd = $regle->getDateFin()?->setTime(0, 0, 0);

        if ($newStart === null) {
            throw new \LogicException('La date de début est obligatoire.');
        }

        if ($newEnd !== null && $newEnd < $newStart) {
            throw new \LogicException('La date de fin doit être postérieure ou égale à la date de début.');
        }

        if ($regle->isActif()) {
            $activeRules = $this->repository->findActiveRulesForDiplome($diplome);

            foreach ($activeRules as $existing) {
                if ($regle->getId() !== null && $existing->getId() === $regle->getId()) {
                    continue;
                }

                $existingStart = $existing->getDateDebut()?->setTime(0, 0, 0);
                $existingEnd = $existing->getDateFin()?->setTime(0, 0, 0);

                if ($existingStart === null) {
                    continue;
                }

                // Clôture automatique d'une règle précédente sans date de fin antérieure à la nouvelle règle
                if ($existingEnd === null && $existingStart < $newStart) {
                    $existing->setDateFin($newStart->modify('-1 day'));
                    continue;
                }

                if ($this->overlaps($newStart, $newEnd, $existingStart, $existingEnd)) {
                    throw new \LogicException('Cette période chevauche une autre règle active pour ce diplôme.');
                }
            }
        }

        $this->entityManager->persist($regle);
        $this->entityManager->flush();
    }

    public function overlaps(
        \DateTimeImmutable $start1,
        ?\DateTimeImmutable $end1,
        \DateTimeImmutable $start2,
        ?\DateTimeImmutable $end2
    ): bool {
        $effectiveEnd1 = ($end1 ?? new \DateTimeImmutable(self::OPEN_ENDED_SENTINEL_DATE))->setTime(0, 0, 0);
        $effectiveEnd2 = ($end2 ?? new \DateTimeImmutable(self::OPEN_ENDED_SENTINEL_DATE))->setTime(0, 0, 0);

        return $start1->setTime(0, 0, 0) <= $effectiveEnd2
            && $start2->setTime(0, 0, 0) <= $effectiveEnd1;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Diplome;
use App\Entity\RegleEquivalence;
use App\Enum\Cadre;
use App\Enum\Echelle;
use App\Repository\RegleEquivalenceRepository;
use App\Service\RegleEquivalenceManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class RegleEquivalenceManagerTest extends TestCase
{
    public function testSaveAutomaticallyClosesPreviousOpenEndedRule(): void
    {
        $diplome = (new Diplome())->setTitre('Licence Gestion');

        $previousOpenRule = (new RegleEquivalence())
            ->setDiplome($diplome)
            ->setCadre(Cadre::B)
            ->setEchelle(Echelle::ECHELLE_1)
            ->setCategorie('VI')
            ->setDateDebut(new \DateTimeImmutable('2024-01-01'))
            ->setDateFin(null)
            ->setActif(true);

        $newRule = (new RegleEquivalence())
            ->setDiplome($diplome)
            ->setCadre(Cadre::A)
            ->setEchelle(Echelle::ECHELLE_2)
            ->setCategorie('VII')
            ->setDateDebut(new \DateTimeImmutable('2026-01-01'))
            ->setDateFin(null)
            ->setActif(true);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->with($newRule);
        $em->expects(self::once())->method('flush');

        $repo = $this->createStub(RegleEquivalenceRepository::class);
        $repo->method('findActiveRulesForDiplome')
            ->willReturn([$previousOpenRule]);

        $manager = new RegleEquivalenceManager($em, $repo);
        $manager->save($newRule);

        self::assertEquals(new \DateTimeImmutable('2025-12-31'), $previousOpenRule->getDateFin());
    }

    public function testSaveThrowsOnConflictingActivePeriod(): void
    {
        $diplome = (new Diplome())->setTitre('Master Finance');

        $existingBoundedRule = (new RegleEquivalence())
            ->setDiplome($diplome)
            ->setCadre(Cadre::A)
            ->setEchelle(Echelle::ECHELLE_1)
            ->setCategorie('VIII')
            ->setDateDebut(new \DateTimeImmutable('2026-01-01'))
            ->setDateFin(new \DateTimeImmutable('2026-12-31'))
            ->setActif(true);

        $conflictingRule = (new RegleEquivalence())
            ->setDiplome($diplome)
            ->setCadre(Cadre::A)
            ->setEchelle(Echelle::ECHELLE_1)
            ->setCategorie('IX')
            ->setDateDebut(new \DateTimeImmutable('2026-06-01'))
            ->setDateFin(null)
            ->setActif(true);

        $em = $this->createStub(EntityManagerInterface::class);
        $repo = $this->createStub(RegleEquivalenceRepository::class);
        $repo->method('findActiveRulesForDiplome')
            ->willReturn([$existingBoundedRule]);

        $manager = new RegleEquivalenceManager($em, $repo);

        $this->expectException(\LogicException::class);
        $manager->save($conflictingRule);
    }
}

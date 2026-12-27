<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Diplome;
use App\Entity\Equivalence;
use App\Entity\Etablissement;
use App\Entity\Pays;
use App\Entity\RegleEquivalence;
use App\Enum\Cadre;
use App\Enum\Echelle;
use PHPUnit\Framework\TestCase;

final class EquivalenceAndRuleTest extends TestCase
{
    public function testEquivalenceHelpersAndNormalization(): void
    {
        $equivalence = new Equivalence();

        // Fallback safe when no diploma or legacy diploma string is set
        self::assertSame('NON RENSEIGNÉ', $equivalence->getDiplomeTitre());
        self::assertNull($equivalence->getPaysEtablissement());

        // UTF-8 uppercase normalization & nullable preservation
        $equivalence->setNom('  rakoto émile ');
        $equivalence->setPrenom(' jean-françois ');
        $equivalence->setLieuNaissance('   ');
        $equivalence->setMatricule(null);
        $equivalence->setCni('123 456 789 012');

        self::assertSame('RAKOTO ÉMILE', $equivalence->getNom());
        self::assertSame('JEAN-FRANÇOIS', $equivalence->getPrenom());
        self::assertNull($equivalence->getLieuNaissance());
        self::assertNull($equivalence->getMatricule());
        self::assertSame('123456789012', $equivalence->getCni());

        // Country & establishment resolution
        $pays = (new Pays())->setNomFrFr('France')->setAlpha2('fr')->setAlpha3('fra')->setCode(250);
        $etab = (new Etablissement())->setNom('Université de Paris')->setPays($pays);
        $diplome = (new Diplome())->setTitre('Master Informatique')->setEtablissement($etab);

        $equivalence->setDiplomeReference($diplome);

        self::assertSame('Master Informatique', $equivalence->getDiplomeTitre());
        self::assertSame('UNIVERSITÉ DE PARIS', $equivalence->getEtablissementNom());
        self::assertSame('France', $equivalence->getPaysEtablissement());
        self::assertCount(1, $pays->getDiplomes());
    }

    public function testDiplomeGetRegleActiveSkipsSoftDeletedAndIncludesEndDay(): void
    {
        $diplome = (new Diplome())->setTitre('Master Droit');
        $today = new \DateTimeImmutable('today');

        // Rule expiring today must remain active throughout today
        $validTodayRule = (new RegleEquivalence())
            ->setCadre(Cadre::A)
            ->setEchelle(Echelle::ECHELLE_1)
            ->setCategorie('viii')
            ->setBonification(2)
            ->setDateDebut($today->modify('-10 days'))
            ->setDateFin($today)
            ->setActif(true);

        // Newer rule that was soft-deleted must be ignored
        $deletedRule = (new RegleEquivalence())
            ->setCadre(Cadre::A)
            ->setEchelle(Echelle::ECHELLE_1)
            ->setCategorie('ix')
            ->setBonification(3)
            ->setDateDebut($today->modify('-5 days'))
            ->setDateFin(null)
            ->setActif(true)
            ->softDelete();

        $diplome->addRegleEquivalence($validTodayRule);
        $diplome->addRegleEquivalence($deletedRule);

        self::assertFalse($deletedRule->isActif());
        self::assertTrue($deletedRule->isDeleted());
        self::assertSame($validTodayRule, $diplome->getRegleActive());
        self::assertTrue($validTodayRule->isValideA(new \DateTimeImmutable('now')));
        self::assertFalse($deletedRule->isValideA(new \DateTimeImmutable('now')));
    }

    public function testChangingDiplomaRecapturesTheAppliedRule(): void
    {
        $make = static function (?string $categorie): Diplome {
            $diplome = new Diplome();
            if ($categorie !== null) {
                $diplome->addRegleEquivalence((new RegleEquivalence())
                    ->setCategorie($categorie)
                    ->setActif(true)
                    ->setDateDebut(new \DateTimeImmutable('2020-01-01')));
            }

            return $diplome;
        };
        $first = $make('CAT-A');

        $equivalence = (new Equivalence())->setDiplomeReference($first);
        self::assertSame('CAT-A', $equivalence->getCategorie());

        $equivalence->setDiplomeReference($make('CAT-B'));
        self::assertSame('CAT-B', $equivalence->getCategorie());

        $equivalence->setDiplomeReference($make(null));
        self::assertNull($equivalence->getRegleAppliquee());
    }
}

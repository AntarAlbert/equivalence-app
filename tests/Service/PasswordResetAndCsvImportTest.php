<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Diplome;
use App\Entity\DiplomeObtenu;
use App\Entity\User;
use App\Repository\DiplomeObtenuRepository;
use App\Service\DiplomeObtenuCsvImporter;
use App\Service\PasswordResetTokenGenerator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class PasswordResetAndCsvImportTest extends TestCase
{
    public function testPasswordResetFingerprintIsSingleUseAndExpires(): void
    {
        $generator = new PasswordResetTokenGenerator('unit-test-secret-key');

        $user = (new User())
            ->setEmail('candidat@example.mg')
            ->setPassword('$2y$13$initialHashedPasswordValue1234567890');
        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setValue($user, 42);

        $now = 1_750_000_000;
        $expiresAt = $now + 3600;
        $fp = $generator->computeFingerprint($user, $expiresAt);

        // Valid before expiry with unchanged password
        self::assertTrue($generator->isValid($user, $expiresAt, $fp, $now + 120));

        // Invalid once expired
        self::assertFalse($generator->isValid($user, $expiresAt, $fp, $expiresAt + 1));

        // Single-use guarantee: once password hash changes, previous fingerprint is automatically invalidated
        $user->setPassword('$2y$13$newHashedPasswordAfterReset9876543210');
        self::assertFalse($generator->isValid($user, $expiresAt, $fp, $now + 120));
    }

    public function testCsvImporterImportsValidRowsSkipsDuplicatesAndReportsLineErrors(): void
    {
        $persisted = [];

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $repo = $this->createStub(DiplomeObtenuRepository::class);
        $repo->method('existsDuplicate')->willReturn(false);

        $importer = new DiplomeObtenuCsvImporter($em, $repo, 500);

        $diplome = (new Diplome())->setTitre('Master en Informatique');
        $submitter = (new User())->setEmail('scolarite@univ-antananarivo.mg');

        $csv = DiplomeObtenuCsvImporter::UTF8_BOM . implode("\r\n", [
            'nom;prenom;numero_cni;annee_obtention;numero_diplome;mention;moyenne;diplome',
            'RAKOTO;Jean Émile;101 234 567 890;2025;DIP-2025-01;tres bien;16,50;Master en Informatique',
            'RAKOTO;Jean Émile;101234567890;2025;DIP-2025-01;Très Bien;16.50;Master en Informatique', // doublon batch
            'RASOA;Marie;INVALID_CNI;2025;DIP-2025-02;Bien;14.00;Master en Informatique', // erreur CNI ligne 4
            'RABE;Paul;102987654321;2024;DIP-2024-09;Assez Bien;12.75;', // utilise defaultDiplome
        ]);

        $result = $importer->importCsvContent($csv, $submitter, $diplome, [$diplome]);

        self::assertSame(2, $result['imported']);
        self::assertSame(1, $result['skippedDuplicates']);
        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('Ligne 4', $result['errors'][0]);

        self::assertCount(2, $persisted);
        self::assertInstanceOf(DiplomeObtenu::class, $persisted[0]);
        self::assertSame('101234567890', $persisted[0]->getNumeroCni());
        self::assertSame('Très Bien', $persisted[0]->getMention());
        self::assertSame(16.5, $persisted[0]->getMoyenne());
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les métadonnées d’archivage légal PDF/A-3b, scellement PAdES (SHA-256) et jeton QR Code sur la table arrete';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE arrete ADD verification_token VARCHAR(64) DEFAULT NULL, ADD pdf_sha256 VARCHAR(64) DEFAULT NULL, ADD signed_pdf_filename VARCHAR(255) DEFAULT NULL, ADD sealed_at DATETIME DEFAULT NULL, ADD signer_subject VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D9860AC1CC006B ON arrete (verification_token)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_8D9860AC1CC006B ON arrete');
        $this->addSql('ALTER TABLE arrete DROP verification_token, DROP pdf_sha256, DROP signed_pdf_filename, DROP sealed_at, DROP signer_subject');
    }
}

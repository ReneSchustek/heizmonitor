<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Die Kennung eines Passkeys fasst, was der Standard erlaubt.
 *
 * 1023 Byte ergeben base64-kodiert 1364 Zeichen. Eine längere Spalte ändert an vorhandenen
 * Kennungen nichts.
 */
final class Version20261103130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Die Kennung eines Passkeys fasst die Länge des Standards.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_passkey ALTER credential_id TYPE VARCHAR(1364)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_passkey ALTER credential_id TYPE VARCHAR(512)');
    }
}

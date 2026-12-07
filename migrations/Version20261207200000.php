<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Merkt sich, welche Anlässe eine Sammelnachricht bereits enthält.
 */
final class Version20261207200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Eingesammelte Anlässe je Benachrichtigung.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_notification ADD absorbed TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_notification DROP absorbed');
    }
}

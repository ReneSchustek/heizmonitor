<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Entfernt zwei Angaben der Heizprofile, die nichts bewirkt haben.
 */
final class Version20261207220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wirkungslose Angaben der Heizprofile entfernen.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_heating_profile DROP window_behaviour, DROP absence_behaviour');
    }

    public function down(Schema $schema): void
    {
        foreach (['window_behaviour', 'absence_behaviour'] as $column) {
            $this->addSql(\sprintf("ALTER TABLE app_heating_profile ADD %s VARCHAR(20) DEFAULT 'ignore' NOT NULL", $column));
            $this->addSql(\sprintf('ALTER TABLE app_heating_profile ALTER %s DROP DEFAULT', $column));
        }
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Der Verweis einer Rücknahme auf die Aktion, die sie zurücknimmt.
 *
 * Eine Rücknahme überschreibt nichts. Sie ist eine eigene Aktion mit eigenen Befehlen;
 * die ursprüngliche bleibt unverändert stehen. Anders ließe sich später nicht mehr sagen,
 * was damals wirklich geschah.
 *
 * Der Verweis steht auf SET NULL: Verschwindet die ursprüngliche Aktion einmal mit einer
 * Aufbewahrungsfrist, bleibt die Rücknahme als das stehen, was sie war — ein Eingriff mit
 * eigenem Ergebnis.
 */
final class Version20260902131232 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ergänzt den Verweis einer Rücknahme auf die zurückgenommene Aktion.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_control_group ADD restores_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE app_control_group ADD CONSTRAINT FK_4C44D034917F8E3B FOREIGN KEY (restores_id) REFERENCES app_control_group (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_4C44D034917F8E3B ON app_control_group (restores_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_control_group DROP CONSTRAINT FK_4C44D034917F8E3B');
        $this->addSql('DROP INDEX IDX_4C44D034917F8E3B');
        $this->addSql('ALTER TABLE app_control_group DROP restores_id');
    }
}

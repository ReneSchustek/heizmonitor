<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Das Änderungsprotokoll wird nach seinem Urheber gefiltert.
 *
 * Es wächst unbegrenzt. Die Filtermaske liest die Urheber und schränkt auf einen ein; ohne
 * Index durchläuft beides bei jedem Aufruf die ganze Tabelle.
 */
final class Version20260914090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Das Änderungsprotokoll erhält einen Index auf den Urheber.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_app_audit_log_actor ON app_audit_log (actor_label)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_app_audit_log_actor');
    }
}

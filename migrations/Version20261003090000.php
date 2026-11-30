<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Eine Auszeit führt ihren Urlaubszeitraum in der Anlage und ihre letzte Gegenprobe.
 *
 * Ein Zeitraum ohne Jahr kehrt jedes Jahr wieder. Die Aktion, die ihn eingetragen hat,
 * und die, die ihn austrägt, stehen deshalb an der Auszeit — sonst wüsste nach einem
 * Neustart niemand mehr, was auszutragen ist.
 */
final class Version20261003090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Auszeiten erhalten den Urlaubszeitraum der Anlage und die letzte Gegenprobe.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_temporary_override ADD vacation_reviewed BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE app_temporary_override ADD checked_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_temporary_override ADD vacation_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE app_temporary_override ADD vacation_withdrawn_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE app_temporary_override ADD CONSTRAINT FK_211829B792D88F66 FOREIGN KEY (vacation_by_id) REFERENCES app_control_group (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_temporary_override ADD CONSTRAINT FK_211829B7A0D07EBA FOREIGN KEY (vacation_withdrawn_by_id) REFERENCES app_control_group (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_211829B792D88F66 ON app_temporary_override (vacation_by_id)');
        $this->addSql('CREATE INDEX IDX_211829B7A0D07EBA ON app_temporary_override (vacation_withdrawn_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_temporary_override DROP CONSTRAINT FK_211829B792D88F66');
        $this->addSql('ALTER TABLE app_temporary_override DROP CONSTRAINT FK_211829B7A0D07EBA');
        $this->addSql('DROP INDEX IDX_211829B792D88F66');
        $this->addSql('DROP INDEX IDX_211829B7A0D07EBA');
        $this->addSql('ALTER TABLE app_temporary_override DROP vacation_reviewed');
        $this->addSql('ALTER TABLE app_temporary_override DROP checked_at');
        $this->addSql('ALTER TABLE app_temporary_override DROP vacation_by_id');
        $this->addSql('ALTER TABLE app_temporary_override DROP vacation_withdrawn_by_id');
    }
}

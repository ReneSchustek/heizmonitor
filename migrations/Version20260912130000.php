<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ein Beleg aus mehreren Dateien, und die Herkunft seiner Werte.
 *
 * Wer seine Abrechnung abfotografiert, reicht eine Datei je Seite ein. Bisher war ein
 * Beleg genau eine Datei; sein Name stand an ihm selbst. Die Dateien ziehen deshalb in eine
 * eigene Tabelle, in der jede ihre Stelle im Beleg trägt — an ihr hängt später die
 * Fundstelle „Seite 7".
 *
 * Bestehende Belege behalten alles. Jeder wird zu einem Beleg mit genau einer Datei;
 * seine Prüfsumme, sein Name und seine Größe bleiben unverändert an ihm stehen.
 *
 * Erkannt ist nicht gelesen. Jeder bisherige Wert stammt aus einem PDF und ist damit
 * gelesen — die Spalte entsteht mit genau diesem Wert.
 */
final class Version20260912130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ein Beleg besteht aus mehreren Dateien, und jeder Wert nennt seine Herkunft.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_billing_document_page (
            id SERIAL NOT NULL,
            document_id INT NOT NULL,
            position INT NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(100) NOT NULL,
            byte_size INT NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_billing_document_page_document ON app_billing_document_page (document_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_billing_document_page_position ON app_billing_document_page (document_id, position)');
        $this->addSql('ALTER TABLE app_billing_document_page ADD CONSTRAINT fk_billing_document_page_document
            FOREIGN KEY (document_id) REFERENCES app_billing_document (id) ON DELETE CASCADE');

        // Jeder bestehende Beleg wird ein Beleg mit einer Datei — seiner eigenen.
        $this->addSql('INSERT INTO app_billing_document_page (document_id, position, original_name, stored_name, byte_size)
            SELECT id, 1, original_name, stored_name, byte_size FROM app_billing_document');

        $this->addSql('ALTER TABLE app_billing_document DROP stored_name');

        $this->addSql("ALTER TABLE app_billing_document_value ADD origin VARCHAR(20) DEFAULT 'read' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_billing_document ADD stored_name VARCHAR(64) DEFAULT NULL');
        $this->addSql('UPDATE app_billing_document d SET stored_name = (
            SELECT p.stored_name FROM app_billing_document_page p
            WHERE p.document_id = d.id ORDER BY p.position LIMIT 1
        )');
        $this->addSql('ALTER TABLE app_billing_document ALTER stored_name SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_548B022B1185AF6A ON app_billing_document (stored_name)');
        $this->addSql('DROP TABLE app_billing_document_page');
        $this->addSql('ALTER TABLE app_billing_document_value DROP origin');
    }
}

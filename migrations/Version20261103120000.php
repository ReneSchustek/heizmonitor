<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Eine Automation merkt sich, ob sie zu ihrem laufenden Auslöser schon ausgeführt hat.
 *
 * Bestehende Automationen beginnen mit „nein": Trifft ihr Auslöser beim ersten Lauf zu, führen
 * sie einmal aus und halten danach an. Das ist harmlos, und raten ließe sich der Zustand nicht.
 */
final class Version20261103120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Automationen führen je Eintreten des Auslösers einmal aus.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_automation ADD trigger_held BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_automation DROP trigger_held');
    }
}

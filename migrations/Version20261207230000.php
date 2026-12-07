<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Hält zu abgeschlossenen Abrechnungsperioden die Abschläge fest.
 *
 * Bereits abgeschlossene Perioden bekommen den Stand von heute, nach derselben Regel wie die
 * Anwendung: je Monatsersten der Periode der Satz, der an diesem Tag galt.
 */
final class Version20261207230000 extends AbstractMigration
{
    public const string BACKFILL = <<<'SQL'
        UPDATE app_billing_period p SET payment_snapshot = (
            SELECT json_build_object(
                'total', COALESCE(SUM(rate.amount), 0)::numeric(14, 2)::text,
                'water', COALESCE(SUM(rate.water_amount), 0)::numeric(14, 2)::text,
                'heating', COALESCE(SUM(rate.heating_amount), 0)::numeric(14, 2)::text,
                'months', COUNT(rate.id),
                'missing', COALESCE(json_agg(to_char(due.day, 'YYYY-MM-DD') ORDER BY due.day) FILTER (WHERE rate.id IS NULL), '[]')
            )
            FROM generate_series(date_trunc('month', p.starts_on::timestamp), p.ends_on::timestamp, interval '1 month') AS due (day)
            LEFT JOIN LATERAL (
                SELECT a.id, a.amount, a.water_amount, a.heating_amount FROM app_payment a
                WHERE a.unit_id = p.unit_id AND a.valid_from <= due.day AND (a.valid_until IS NULL OR a.valid_until >= due.day)
                ORDER BY a.valid_from DESC LIMIT 1
            ) AS rate ON true
            WHERE due.day >= p.starts_on
        )
        WHERE p.state = 'closed'
        SQL;

    public function getDescription(): string
    {
        return 'Abschläge abgeschlossener Perioden festhalten.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_billing_period ADD payment_snapshot JSON DEFAULT NULL');
        $this->addSql(self::BACKFILL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_billing_period DROP payment_snapshot');
    }
}

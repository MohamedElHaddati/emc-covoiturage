<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202162000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Trajets, arrêts ordonnés, réservations et avis';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (explode(';', file_get_contents(__DIR__.'/schema.sql')) as $statement) {
            if (trim($statement) !== '') {
                $this->addSql($statement);
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['review', 'booking', 'trip_stop', 'trip', 'city', 'vehicle', 'app_user'] as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Configurable tolerance of the on-time completed-tasks metric';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE on_time_tolerance (id INT AUTO_INCREMENT NOT NULL, tolerance_days SMALLINT NOT NULL, updated_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE on_time_tolerance');
    }
}

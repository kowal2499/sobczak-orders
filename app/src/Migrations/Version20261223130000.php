<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The archived flag is replaced by status 20. The only lines carrying it (66 orders from 2019) are
 * all in status 20, so nothing is lost.
 */
final class Version20261223130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drops the archived flag from agreement_line and its read model';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_agreement_line_rm_is_archived ON agreement_line_rm');
        $this->addSql('ALTER TABLE agreement_line_rm DROP is_archived');
        $this->addSql('ALTER TABLE agreement_line DROP archived');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE agreement_line ADD archived TINYINT(1) NOT NULL DEFAULT \'0\'');
        $this->addSql('ALTER TABLE agreement_line_rm ADD is_archived TINYINT(1) NOT NULL DEFAULT 0');
        $this->addSql('CREATE INDEX idx_agreement_line_rm_is_archived ON agreement_line_rm (is_archived)');
    }
}

<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add optional first and last names to member profiles.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member_profile ADD first_name VARCHAR(100) DEFAULT NULL, ADD last_name VARCHAR(100) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE member_profile DROP first_name, DROP last_name');
    }
}

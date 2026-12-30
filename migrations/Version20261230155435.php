<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261230155435 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE `group` (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE group_clown (group_id INT NOT NULL, clown_id INT NOT NULL, INDEX IDX_B093B62FFE54D947 (group_id), INDEX IDX_B093B62F87F943E2 (clown_id), PRIMARY KEY (group_id, clown_id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE group_clown ADD CONSTRAINT FK_B093B62FFE54D947 FOREIGN KEY (group_id) REFERENCES `group` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE group_clown ADD CONSTRAINT FK_B093B62F87F943E2 FOREIGN KEY (clown_id) REFERENCES clown (id) ON DELETE CASCADE');

        // add two "magic" groups
        $this->addSql("INSERT into `group` VALUES (1, 'Alle', 'Diese Gruppe beinhaltet alle Personen und kann nicht gelöscht werden. Die Gruppe kann aber umbenannt werden.')");
        $this->addSql("INSERT into `group` VALUES (2, 'Aktive', 'Diese Gruppe beinhaltet alle aktiven Personen, die Dienste übernehmen. Diese Gruppe kann nicht gelöscht werden.')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE group_clown DROP FOREIGN KEY FK_B093B62FFE54D947');
        $this->addSql('ALTER TABLE group_clown DROP FOREIGN KEY FK_B093B62F87F943E2');
        $this->addSql('DROP TABLE `group`');
        $this->addSql('DROP TABLE group_clown');
    }
}

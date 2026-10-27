<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Les noms de personnages créés via le formulaire étaient stockés encodés (htmlspecialchars)
 * puis affichés avec |raw. Le |raw ayant été retiré (faille XSS), l'échappement se fait désormais
 * uniquement à l'affichage : on décode donc les entités HTML déjà présentes en base.
 * Migration de données uniquement (aucun changement de schéma).
 */
final class Version20261027160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Décode les entités HTML des noms de personnages (échappement déplacé à l\'affichage)';
    }

    public function up(Schema $schema): void
    {
        // Migration de données uniquement, réalisée dans postUp().
        $this->addSql('SELECT 1');
    }

    public function postUp(Schema $schema): void
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT id, name FROM `character` WHERE name LIKE '%&%;%'"
        );

        foreach ($rows as $row) {
            $decoded = html_entity_decode((string) $row['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded !== $row['name']) {
                $this->connection->executeStatement(
                    'UPDATE `character` SET name = :name WHERE id = :id',
                    ['name' => $decoded, 'id' => $row['id']]
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        // Irréversible : on ne ré-encode pas les noms.
        $this->addSql('SELECT 1');
    }
}

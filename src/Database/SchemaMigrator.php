<?php
declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class SchemaMigrator
{
    public function __construct(private PDO $db) {}

    public function migrate(): void
    {
        $lock = 'shop-migration-' . substr(hash('sha256', (string) $this->db->query('SELECT DATABASE()')->fetchColumn()), 0, 32);
        $query = $this->db->prepare('SELECT GET_LOCK(?, 30)');
        $query->execute([$lock]);
        if ((int) $query->fetchColumn() !== 1) {
            throw new RuntimeException('Не удалось получить блокировку миграции');
        }
        $query->closeCursor();

        try {
            $this->run('schema.sql');
            $this->run('add_categories.sql');
            if (!$this->hasColumn('products', 'category_id')) {
                $this->run('add_product_category.sql');
            }
            $this->run('add_users.sql');
            if (!$this->hasColumn('users', 'role')) {
                $this->run('add_user_roles.sql');
            }
            $this->run('add_login_attempts.sql');
            $this->run('add_order_messaging.sql');
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
    }

    public function seedDemoData(): void
    {
        (new PdoTransactionManager($this->db))->transactional(function (): void {
            $this->run('seed.sql');
            $this->run('seed_categories.sql');
        });
    }

    private function hasColumn(string $table, string $column): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $query->execute([$table, $column]);
        return $query->fetchColumn() !== false;
    }

    private function run(string $file): void
    {
        $sql = file_get_contents(__DIR__ . '/../../sql/' . $file);
        if ($sql === false) {
            throw new RuntimeException("Не удалось прочитать $file");
        }
        foreach (explode(';', $sql) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->db->exec($statement);
            }
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Database;

use Phalcon\Db\Adapter\Pdo\Mysql;
use RuntimeException;
use Throwable;

final class OrmTransactionManager implements TransactionManager
{
    public function __construct(
        private Mysql $db
    ) {}

    public function transactional(callable $work): mixed
    {
        if (!$this->db->begin()) {
            throw new RuntimeException('Не удалось начать транзакцию');
        }

        try {
            $result = $work();

            if (!$this->db->commit()) {
                throw new RuntimeException('Не удалось завершить транзакцию');
            }

            return $result;

        } catch (Throwable $exception) {
            if ($this->db->isUnderTransaction()) {
                $this->db->rollback();
            }

            throw $exception;
        }
    }
}
<?php

namespace App\Database;

use Throwable;
use PDO;
class PdoTransactionManager implements TransactionManager
{
    public function __construct(private PDO $pdo) {}

    public function transactional(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
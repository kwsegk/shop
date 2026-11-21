<?php
declare(strict_types=1);

namespace App\Database;

use PDO;
use Throwable;

final class PdoTransactionManager implements TransactionManager
{
    public function __construct(private readonly PDO $pdo) {}

    public function transactional(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

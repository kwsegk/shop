<?php
declare(strict_types=1);

namespace Tests\Fake;

use App\Database\TransactionManager;

class ImmediateTransactionManager implements TransactionManager{
    public function transactional(callable $work): mixed
    {
        return $work();
    }

}
<?php
declare(strict_types=1);

namespace App\Repository;

use App\Cart\Cart;

interface OrderRepository
{
    public function add(Cart $cart): int;
}
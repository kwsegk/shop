<?php
declare(strict_types=1);

namespace Tests\Fake;

use App\Cart\Cart;
use App\Repository\OrderRepository;

final class InMemoryOrderRepository implements OrderRepository {

    public array $items = [];
    public function add(Cart $cart): int
    {
        $id = count($this->items) + 1;
        $this->items[$id] = $cart;
        return $id;
    }
}
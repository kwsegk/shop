<?php
declare(strict_types=1);

use App\Database\PdoTransactionManager;
use App\Http\JsonResponse;
use App\Query\PdoCatalogQuery;
use App\Repository\PdoOrderRepository;
use App\Repository\PdoProductRepository;
use App\Service\OrderService;
use Phalcon\Di\DiInterface;

return static function (DiInterface $di): void {

    $di->setShared('db', function () {
        return require __DIR__ . '/../db.php';
    });

    $di->setShared('response', function () {
        return new JsonResponse();
    });

    $di->setShared('products', function () {
        return new PdoProductRepository($this->get('db'));
    });

    $di->setShared('orderRepository', function () {
        return new PdoOrderRepository($this->get('db'));
    });

    $di->setShared('transactions', function () {
        return new PdoTransactionManager($this->get('db'));
    });

    $di->setShared('orderService', function () {
        return new OrderService(
            $this->get('products'),
            $this->get('orderRepository'),
            $this->get('transactions')
        );
    });

    $di->setShared('catalogQuery', function () {
        return new PdoCatalogQuery($this->get('db'));
    });
};

<?php
declare(strict_types=1);

use App\Database\OrmTransactionManager;
use App\Database\PdoTransactionManager;
use App\Http\AuthHandler;
use App\Http\AuthMiddleware;
use App\Http\JsonResponse;
use App\Query\OrmCatalogQuery;
use App\Query\PdoCatalogQuery;
use App\Repository\PdoRepository\PdoOrderRepository;
use App\Repository\PdoRepository\PdoProductRepository;
use App\Repository\PdoRepository\PdoUserRepository;
use App\Service\AuthService;
use App\Service\CurrentUser;
use App\Service\OrderService;
use Phalcon\Db\Adapter\Pdo\Mysql;
use Phalcon\Di\DiInterface;
use Phalcon\Session\Adapter\Stream;
use Phalcon\Session\Manager;

return static function (DiInterface $di): void {

    $di->setShared('db', function () {
        return require __DIR__ . '/../db.php';
    });

    $di->setShared('ormDb', function () {
        return new Mysql([
            'host' => 'mysql',
            'username' => 'shop',
            'password' => 'secret',
            'dbname' => 'shop_day5',
            'charset' => 'utf8mb4',
        ]);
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

    $di->setShared('pdoCatalogQuery', function () {
        return new PdoCatalogQuery($this->get('db'));
    });

    $di->setShared('ormCatalogQuery', function () {
        return new OrmCatalogQuery($this->get('modelsManager'));
    });

    $di->setShared('users', function () {
        return new PdoUserRepository(
            $this->get('db')
        );
    });

    $di->setShared('authService', function () {
        return new AuthService(
            $this->get('users'),
        );
    });

    $di->setShared('session', function () {
        $session = new Manager([
            'cookie_lifetime' => 0,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => false,
            'use_strict_mode' => true,
            'use_only_cookies' => true,
        ]);

        $session->setAdapter(
            new Stream([
                'savePath' => '/tmp',
            ])
        );

        if (!$session->start()) {
            throw new RuntimeException(
                'Не удалось запустить сессию'
            );
        }

        return $session;
    });

    $di->setShared('currentUser', function () {
        return new CurrentUser(
            $this->get('users'),
            $this->get('session')
        );
    });

    $di->setShared('authMiddleware', function () {
        return new AuthMiddleware(
            $this->get('currentUser')
        );
    });

    $di->setShared('catalogQuery', function () {
        return $this->di->get('ormCatalogQuery');
    });

    $di->set('authHandler', function () {
        return new AuthHandler(
            $this->get('authService'),
            $this->get('currentUser'),
            $this->get('session'),
            $this->get('request'),
            $this->get('response')
        );
    });

    $di->setShared('ormTransactions', function () {
        return new OrmTransactionManager(
            $this->get('ormDb')
        );
    });
};


<?php
declare(strict_types=1);

use App\Database\OrmTransactionManager;
use App\Database\PdoTransactionManager;
use App\Http\AuthHandler;
use App\Http\CatalogHandler;
use App\Http\CsrfProtection;
use App\Http\JsonResponse;
use App\Http\OrderHandler;
use App\Http\ProductHandler;
use App\Query\OrmCatalogQuery;
use App\Query\PdoCatalogQuery;
use App\Repository\PdoRepository\PdoOrderRepository;
use App\Repository\PdoRepository\PdoProductRepository;
use App\Repository\PdoRepository\PdoUserRepository;
use App\Repository\OrmRepository\OrmOrderRepository;
use App\Repository\OrmRepository\OrmProductRepository;
use App\Service\AuthService;
use App\Service\AuthorizationService;
use App\Service\CurrentUser;
use App\Service\LoginRateLimiter;
use App\Service\OrderService;
use Phalcon\Db\Adapter\Pdo\Mysql;
use Phalcon\Di\DiInterface;
use Phalcon\Session\Adapter\Stream;
use Phalcon\Session\Manager;

return static function (DiInterface $di): void {
    $storage = getenv('ORDER_STORAGE') ?: 'pdo';
    if (!in_array($storage, ['pdo', 'orm'], true)) {
        throw new InvalidArgumentException('ORDER_STORAGE должен быть pdo или orm');
    }

    $di->setShared('db', function () {
        return require __DIR__ . '/../db.php';
    });

    $di->setShared('ormDb', function () {
        return new Mysql(require __DIR__ . '/database.php');
    });

    $di->setShared('response', function () {
        return (new JsonResponse())->setHeader('X-Content-Type-Options', 'nosniff');
    });

    $di->setShared('products', function () use ($storage) {
        return $storage === 'orm'
            ? new OrmProductRepository($this->get('ormDb'))
            : new PdoProductRepository($this->get('db'));
    });

    $di->setShared('orderRepository', function () use ($storage) {
        return $storage === 'orm'
            ? new OrmOrderRepository($this->get('modelsManager'))
            : new PdoOrderRepository($this->get('db'));
    });

    $di->setShared('transactions', function () use ($storage) {
        return $storage === 'orm'
            ? new OrmTransactionManager($this->get('ormDb'))
            : new PdoTransactionManager($this->get('db'));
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
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->get('request')->isSecure() || getenv('SESSION_COOKIE_SECURE') === '1',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $session = new Manager();

        $session->setAdapter(
            new Stream([
                'savePath' => getenv('SESSION_SAVE_PATH') ?: sys_get_temp_dir(),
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

    $di->setShared('catalogQuery', function () {
        return $this->get('ormCatalogQuery');
    });

    $di->setShared('csrf', function () {
        return new CsrfProtection($this->get('session'), $this->get('request'));
    });

    $di->setShared('loginRateLimiter', function () {
        return new LoginRateLimiter($this->get('db'));
    });

    $di->set(CatalogHandler::class, function () {
        return new CatalogHandler($this->get('catalogQuery'), $this->get('request'), $this->get('response'));
    });

    $di->set(ProductHandler::class, function () {
        return new ProductHandler($this->get('products'), $this->get('request'), $this->get('response'));
    });

    $di->set(OrderHandler::class, function () {
        return new OrderHandler(
            $this->get('products'),
            $this->get('orderService'),
            $this->get('request'),
            $this->get('response')
        );
    });

    $di->set(AuthHandler::class, function () {
        return new AuthHandler(
            $this->get('authService'),
            $this->get('currentUser'),
            $this->get('session'),
            $this->get('request'),
            $this->get('response'),
            $this->get('csrf'),
            $this->get('loginRateLimiter')
        );
    });

    $di->setShared('authorization', function () {
        return new AuthorizationService();
    });
};


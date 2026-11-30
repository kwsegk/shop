<?php
declare(strict_types=1);

use App\Database\OrmTransactionManager;
use App\Database\PdoTransactionManager;
use App\Http\AuthHandler;
use App\Http\CatalogHandler;
use App\Http\ClientConnection;
use App\Http\CsrfProtection;
use App\Http\JsonResponse;
use App\Http\OrderHandler;
use App\Http\ProductHandler;
use App\Messaging\Outbox;
use App\Query\OrmCatalogQuery;
use App\Query\PdoCatalogQuery;
use App\Repository\CachedProductRepository;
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
use Phalcon\Session\Adapter\Redis as RedisSession;
use Phalcon\Session\Manager;
use Phalcon\Storage\AdapterFactory;
use Phalcon\Storage\SerializerFactory;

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

    $di->setShared('redis', function (): ?Redis {
        if (!class_exists(Redis::class)) {
            error_log('Redis: расширение phpredis недоступно');
            return null;
        }

        $config = require __DIR__ . '/redis.php';
        try {
            $redis = new Redis();
            $connected = @$redis->connect(
                $config['host'],
                $config['port'],
                $config['connectTimeout'],
                null,
                0,
                $config['readTimeout']
            );
            if (!$connected) {
                throw new RedisException($redis->getLastError() ?: 'Не удалось подключиться');
            }

            return $redis;
        } catch (RedisException $e) {
            error_log('Redis: подключение: ' . $e->getMessage());
            return null;
        }
    });

    $di->setShared('productRepository', function () use ($storage) {
        return $storage === 'orm'
            ? new OrmProductRepository($this->get('ormDb'))
            : new PdoProductRepository($this->get('db'));
    });

    $di->setShared('products', function () {
        return new CachedProductRepository(
            $this->get('redis'),
            $this->get('productRepository')
        );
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

    $di->setShared('orderService', function () use ($storage) {
        return new OrderService(
            $this->get('productRepository'),
            $this->get('orderRepository'),
            $this->get('transactions'),
            $this->get('products')->invalidate(...),
            new Outbox($storage === 'orm' ? $this->get('ormDb')->getInternalHandler() : $this->get('db'))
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

    $di->setShared('clientConnection', function () {
        return ClientConnection::fromServer($_SERVER, getenv('TRUSTED_PROXIES') ?: '');
    });

    $di->setShared('session', function () {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->get('clientConnection')->https || getenv('SESSION_COOKIE_SECURE') === '1',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $session = new Manager();

        $adapter = match (getenv('SESSION_DRIVER') ?: 'stream') {
            'stream' => new Stream([
                'savePath' => getenv('SESSION_SAVE_PATH') ?: sys_get_temp_dir(),
            ]),
            'redis' => new RedisSession(new AdapterFactory(new SerializerFactory()), [
                'host' => getenv('SESSION_REDIS_HOST') ?: 'redis',
                'port' => (int) (getenv('SESSION_REDIS_PORT') ?: 6379),
                'auth' => getenv('SESSION_REDIS_PASSWORD') ?: '',
                'prefix' => getenv('SESSION_REDIS_PREFIX') ?: 'shop-session-',
                'lifetime' => (int) ini_get('session.gc_maxlifetime'),
                'connectTimeout' => 2.0,
                'readTimeout' => 2.0,
                'lockingEnabled' => true,
                'lockExpiry' => 60,
            ]),
            default => throw new InvalidArgumentException('SESSION_DRIVER должен быть stream или redis'),
        };
        $session->setAdapter($adapter);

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
            $this->get('productRepository'),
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
            $this->get('loginRateLimiter'),
            $this->get('clientConnection')
        );
    });

    $di->setShared('authorization', function () {
        return new AuthorizationService();
    });
};

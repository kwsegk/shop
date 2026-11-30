<?php
declare(strict_types=1);

use App\Cart\Cart;
use App\Database\PdoTransactionManager;
use App\Database\SchemaMigrator;
use App\Domain\Currency;
use App\Domain\Exception\EmailAlreadyRegistered;
use App\Domain\Money;
use App\Messaging\Outbox;
use App\Repository\OrmRepository\OrmUserRepository;
use App\Repository\PdoRepository\PdoOrderRepository;
use App\Repository\PdoRepository\PdoProductRepository;
use App\Service\OrderService;
use Phalcon\Di\FactoryDefault;
use Phalcon\Events\Manager;

require dirname(__DIR__) . '/vendor/autoload.php';

$baseUrl = getenv('TEST_BASE_URL') ?: '';
$database = getenv('DB_NAME') ?: '';
if (!preg_match('/\Ashop_test_[a-z0-9_]+\z/', $database)
    || !preg_match('~\Ahttp://127\.0\.0\.1:[0-9]+\z~', $baseUrl)) {
    throw new RuntimeException('Нужны отдельная база shop_test_* и TEST_BASE_URL на 127.0.0.1');
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function send(
    CurlHandle $client,
    string $method,
    string $path,
    int $status,
    array|string|null $data = null,
    ?string $csrf = null,
    array $extraHeaders = [],
): array {
    global $baseUrl;
    $headers = [];
    $requestHeaders = $data === null ? [] : ['Content-Type: application/json'];
    if ($csrf !== null) {
        $requestHeaders[] = 'X-CSRF-Token: ' . $csrf;
    }
    curl_setopt_array($client, [
        CURLOPT_URL => $baseUrl . $path,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => is_array($data) ? json_encode($data, JSON_THROW_ON_ERROR) : $data,
        CURLOPT_HTTPHEADER => [...$requestHeaders, ...$extraHeaders],
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)][] = trim($value);
            }
            return strlen($line);
        },
    ]);
    $body = curl_exec($client);
    check(is_string($body), curl_error($client));
    $actual = curl_getinfo($client, CURLINFO_RESPONSE_CODE);
    check($actual === $status, "$method $path expected $status, got $actual: $body");
    check(str_starts_with($headers['content-type'][0] ?? '', 'application/json'), "$path returned non-JSON");
    check(($headers['x-content-type-options'][0] ?? '') === 'nosniff', "$path missing nosniff");
    return [json_decode($body, true, flags: JSON_THROW_ON_ERROR), $headers];
}

$db = require dirname(__DIR__) . '/db.php';
$schema = new SchemaMigrator($db);
$schema->migrate();
check((int) $db->query('SELECT COUNT(*) FROM products')->fetchColumn() === 0, 'Тестовая база должна быть пустой');
$schema->seedDemoData();
$db->exec("INSERT INTO users (email, password_hash) VALUES ('migration@example.test', 'fixture')");
$schema->migrate();
check($db->query("SELECT role FROM users WHERE email = 'migration@example.test'")->fetchColumn() === 'user', 'Migration lost a user');

$guest = curl_init();
$user = curl_init();
$admin = curl_init();
curl_setopt($user, CURLOPT_COOKIEFILE, '');
curl_setopt($admin, CURLOPT_COOKIEFILE, '');

[$list] = send($guest, 'GET', '/products', 200);
check(count($list['items']) === 2 && $list['items'][0]['currency'] === 'BYN', 'Unexpected product list');
[$page] = send($guest, 'GET', '/products/?page=2&limit=1', 200);
check(count($page['items']) === 1 && $page['items'][0]['sku'] === 'TEE-01', 'Pagination failed');
[$filtered] = send($guest, 'GET', '/products?category=dishes', 200);
check(count($filtered['items']) === 1 && $filtered['items'][0]['sku'] === 'MUG-01', 'Category filter failed');
send($guest, 'GET', '/products?page=0', 422);
send($guest, 'GET', '/categories', 200);
send($guest, 'GET', '/categories/', 200);
[$product] = send($guest, 'GET', '/products/MUG-01', 200);
check($product['price'] === $list['items'][0]['price'], 'Inconsistent prices');
send($guest, 'GET', '/products/CAP-01', 404);
send($guest, 'GET', '/products/MISSING-01', 404);
send($guest, 'GET', '/missing', 404);
[, $methodHeaders] = send($guest, 'POST', '/categories', 405);
check(($methodHeaders['allow'][0] ?? '') === 'GET', '405 has no Allow header');
[, $methodHeaders] = send($guest, 'POST', '/products/MUG-01/price', 405);
check(($methodHeaders['allow'][0] ?? '') === 'PUT', '405 for product price must allow PUT');

$userCredentials = ['email' => 'user@example.test', 'password' => 'local-test-password'];
$adminCredentials = ['email' => 'admin@example.test', 'password' => 'local-admin-password'];
send($guest, 'GET', '/auth/me', 401);
send($guest, 'PUT', '/products/MUG-01/price', 401, ['price' => '15.50']);
send($guest, 'PUT', '/products/MUG-01/stock', 401, ['stock' => 8]);
[, $registrationHeaders] = send($user, 'POST', '/auth/register', 201, $userCredentials + ['role' => 'admin']);
$cookie = $registrationHeaders['set-cookie'][0] ?? '';
check(str_contains($cookie, 'HttpOnly') && str_contains($cookie, 'SameSite=Lax'), 'Session flags missing');
send($user, 'POST', '/auth/register', 409, $userCredentials);
send($user, 'POST', '/auth/register', 422, ['email' => 'invalid-email', 'password' => $userCredentials['password']]);
send($guest, 'POST', '/auth/register', 422, [
    'email' => 'long@example.test', 'password' => str_repeat('A', 73),
]);
[, $csrfHeaders] = send($guest, 'GET', '/auth/csrf', 200);
check(str_contains($csrfHeaders['cache-control'][0] ?? '', 'no-store'), 'Guest token must not be cached');
send($user, 'POST', '/auth/login', 403, $userCredentials);
[$guestCsrf] = send($user, 'GET', '/auth/csrf', 200);
send($guest, 'POST', '/auth/login', 403, $userCredentials, $guestCsrf['csrfToken']);
send($user, 'POST', '/auth/login', 401, ['email' => $userCredentials['email'], 'password' => 'wrong password'], $guestCsrf['csrfToken']);
[$login, $loginHeaders] = send($user, 'POST', '/auth/login', 200, $userCredentials, $guestCsrf['csrfToken']);
check(($loginHeaders['set-cookie'][0] ?? '') !== '' && $loginHeaders['set-cookie'][0] !== $cookie, 'Session ID did not rotate');
check($login['csrfToken'] !== $guestCsrf['csrfToken'], 'Guest CSRF token must rotate after login');
send($user, 'POST', '/auth/login', 403, $userCredentials, $guestCsrf['csrfToken']);
[$me] = send($user, 'GET', '/auth/me', 200);
check($me['email'] === $userCredentials['email'] && $me['csrfToken'] === $login['csrfToken'], 'Session was not loaded');
send($user, 'PUT', '/products/MUG-01/price', 403, ['price' => '15.50'], $me['csrfToken']);
send($user, 'PUT', '/products/MUG-01/stock', 403, ['stock' => 8], $me['csrfToken']);

send($admin, 'POST', '/auth/register', 201, $adminCredentials);
$db->prepare("UPDATE users SET role='admin' WHERE email=?")->execute([$adminCredentials['email']]);
[$adminGuestCsrf] = send($admin, 'GET', '/auth/csrf', 200);
[$loggedAdmin] = send($admin, 'POST', '/auth/login', 200, $adminCredentials, $adminGuestCsrf['csrfToken']);
$token = $loggedAdmin['csrfToken'];
send($admin, 'PUT', '/products/MUG-01/price', 403, ['price' => '15.50'], 'invalid');
send($admin, 'PUT', '/products/MUG-01/stock', 403, ['stock' => 8]);
send($admin, 'PUT', '/products/MUG-01/price', 422, ['price' => '1000000000000000000'], $token);
send($admin, 'PUT', '/products/MUG-01/stock', 422, ['stock' => 4_294_967_296], $token);
[$updatedPrice] = send($admin, 'PUT', '/products/MUG-01/price', 200, ['price' => '15.50'], $token);
check($updatedPrice['price'] === '15.50', 'Price response returned stale data');
[$updatedStock] = send($admin, 'PUT', '/products/MUG-01/stock', 200, ['stock' => 8], $token);
check($updatedStock['stock'] === 8, 'Stock response returned stale data');
send($admin, 'POST', '/auth/logout', 403);

$order = ['currency' => 'BYN', 'items' => [['sku' => 'MUG-01', 'qty' => 2]]];
send($user, 'POST', '/orders/', 403, $order);
send($guest, 'POST', '/orders', 415);
send($guest, 'POST', '/orders', 400, '{');
send($guest, 'POST', '/orders', 422, ['currency' => 'BYN', 'items' => ['0' => ['sku' => 'MUG-01', 'qty' => 1], '2' => []]]);
send($guest, 'POST', '/orders', 409, [
    'currency' => 'BYN', 'items' => [['sku' => 'MUG-01', 'qty' => 1], ['sku' => 'TEE-01', 'qty' => 2]],
]);
check((int) $db->query("SELECT stock FROM products WHERE sku = 'MUG-01'")->fetchColumn() === 8, 'Stock did not roll back');
check((int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 0, 'Failed order was persisted');
check((int) $db->query('SELECT COUNT(*) FROM order_outbox')->fetchColumn() === 0, 'Failed order left an outbox task');
[$discounted] = send($user, 'POST', '/orders/', 201, $order + ['promoCode' => 'WELCOME5'], $me['csrfToken']);
check($discounted['total'] === '26.00 Br', 'Discount total incorrect');
check((int) $db->query('SELECT total_amount FROM orders')->fetchColumn() === 2600, 'Discount was not saved');
$pendingTask = $db->query('SELECT payload FROM order_outbox WHERE order_id = (SELECT MIN(id) FROM orders)')->fetchColumn();
check(is_string($pendingTask) && App\Messaging\ReceiptTask::decode($pendingTask)->orderId === (int) $db->query('SELECT MIN(id) FROM orders')->fetchColumn(),
    'Successful order is missing its matching outbox task');
[$afterOrder] = send($guest, 'GET', '/products/MUG-01', 200);
check($afterOrder['stock'] === 6, 'Product response returned stale stock after the order');
[$regular] = send($guest, 'POST', '/orders', 201, ['currency' => 'BYN', 'items' => [
    ['sku' => 'MUG-01', 'qty' => 1], ['sku' => 'TEE-01', 'qty' => 1],
]]);
check($regular['total'] === '45.50 Br', 'Multi-item total incorrect');
$itemCount = $db->prepare('SELECT COUNT(*) FROM order_items WHERE order_id = ?');
$itemCount->execute([$regular['id']]);
check((int) $itemCount->fetchColumn() === 2, 'Multi-item order incomplete');
send($admin, 'POST', '/auth/logout', 200, csrf: $token);
send($admin, 'GET', '/auth/me', 401);

// Interleave the stale administrative read with an order on a second connection.
$adminProducts = new PdoProductRepository($db);
$staleProduct = $adminProducts->findBySku('MUG-01');
$previousStock = $staleProduct->stock();
$orderDb = require dirname(__DIR__) . '/db.php';
$orderProducts = new PdoProductRepository($orderDb);
$cart = new Cart(Currency::BYN);
$cart->add($orderProducts->findBySku('MUG-01'));
$oldPrice = $cart->total()->amount;
$staleProduct->changePrice(Money::of('16.00', Currency::BYN));
$adminProducts->updatePrice($staleProduct);
$orderId = (new OrderService(
    $orderProducts, new PdoOrderRepository($orderDb), new PdoTransactionManager($orderDb), outbox: new Outbox($orderDb),
))->place($cart);
$orderPrice = $db->prepare('SELECT price_amount FROM order_items WHERE order_id = ?');
$orderPrice->execute([$orderId]);
check((int) $orderPrice->fetchColumn() === $oldPrice, 'Order did not keep its quoted price');
$staleProduct->changePrice(Money::of('17.00', Currency::BYN));
$adminProducts->updatePrice($staleProduct);
check($adminProducts->findBySku('MUG-01')->stock() === $previousStock - 1, 'Price update restored stale stock');

if (getenv('ORDER_STORAGE') === 'orm') {
    $di = new FactoryDefault();
    $configure = require dirname(__DIR__) . '/config/services.php';
    $configure($di);
    $ormDb = $di->get('ormDb');
    $events = new Manager();
    $statements = [];
    $events->attach('db:beforeQuery', static function ($event, $adapter) use (&$statements): void {
        $statements[] = $adapter->getSQLStatement();
    });
    $ormDb->setEventsManager($events);

    $products = $di->get('products');
    $db->exec("UPDATE products SET stock = 3 WHERE sku = 'TEE-01'");
    $cart = new Cart(Currency::BYN);
    $cart->add($products->findBySku('TEE-01'));
    $cart->add($products->findBySku('MUG-01'));
    $statements = [];
    $di->get('orderService')->place($cart);
    $lockedReads = array_filter($statements, static fn(string $sql): bool => str_contains(strtoupper($sql), 'FOR UPDATE'));
    $batchReads = array_filter($statements, static fn(string $sql): bool => str_contains(strtoupper($sql), ' IN ('));
    check(count($lockedReads) === 2, 'ORM order did not lock each product');
    check(count($batchReads) === 1, 'ORM order did not use one batch lookup for product IDs');

    $repository = new OrmUserRepository();
    $ormUser = $repository->create('orm@example.test', 'fixture');
    check($repository->findById($ormUser->id)?->email === 'orm@example.test', 'ORM user was not saved');
    try {
        $repository->create($ormUser->email, 'fixture');
        throw new RuntimeException('ORM accepted a duplicate email');
    } catch (EmailAlreadyRegistered) {
    }
}

$db->exec('DELETE FROM login_attempts');
$seconds = time() % 60;
if ($seconds >= 55) {
    sleep(60 - $seconds);
}
$anonymous = curl_init();
curl_setopt($anonymous, CURLOPT_COOKIEFILE, '');
[$anonymousCsrf] = send($anonymous, 'GET', '/auth/csrf', 200);
for ($attempt = 0; $attempt < 5; $attempt++) {
    send(
        $anonymous, 'POST', '/auth/login', 401, ['email' => 'absent@example.test', 'password' => 'invalid'],
        $anonymousCsrf['csrfToken'],
        ['X-Forwarded-For: 192.0.2.' . ($attempt + 10)],
    );
}
[, $limited] = send($anonymous, 'POST', '/auth/login', 429, $adminCredentials, $anonymousCsrf['csrfToken']);
check((int) ($limited['retry-after'][0] ?? 0) > 0, '429 missing Retry-After');
echo "HTTP/MySQL scenarios passed.\n";

# Shop API

Учебный JSON API магазина на PHP и Phalcon. Через API можно просматривать каталог, оформлять заказы, регистрироваться и входить в аккаунт. Администратор может менять цены и остатки.

MySQL хранит каталог и заказы. Redis кеширует карточки товаров. RabbitMQ используется в отдельном упражнении с двумя PHP-скриптами. Каталог читается через Phalcon ORM. При оформлении заказа можно выбрать реализацию хранения через PDO или ORM.

## Быстрый запуск

Понадобятся Docker с Compose v2 и свободные локальные порты `8080`, `3307` и `15672`.

```sh
cp -n .env.example .env
```

Заполните `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD` и `RABBITMQ_PASSWORD` в `.env`. Для каждого пароля можно отдельно выполнить `openssl rand -hex 24`. Файл `.env` исключён из Git.

```sh
docker compose up --build -d --wait
docker compose exec php php migrate.php --seed
curl -fsS 'http://127.0.0.1:8080/products?page=1&limit=5'
```

Compose применяет миграции и запускает RabbitMQ. Очередь создаёт первый запущенный PHP-скрипт. Команду с `--seed` выполните один раз на пустой базе, чтобы получить демонстрационные товары и категории.

После загрузки демоданных можно оформить гостевой заказ. При успехе API вернёт `201 Created` с полями `id` и `total`.

```sh
curl -i http://127.0.0.1:8080/orders \
  -H 'Content-Type: application/json' \
  --data '{"currency":"BYN","items":[{"sku":"MUG-01","qty":1}]}'
```

Для остановки стека используйте `docker compose stop`. Для повторного запуска используйте `docker compose up -d --wait`. При переходе со старой схемы RabbitMQ добавьте к запуску `--remove-orphans`, чтобы Compose убрал контейнеры прежних фоновых сервисов. Учебный брокер инициализируется в новом томе `rabbitmq-simple-data`.

### Настройки

| Переменная | Назначение |
| --- | --- |
| `SHOP_HTTP_PORT` | Локальный порт API, по умолчанию `8080`. |
| `SHOP_MYSQL_PORT` | Локальный порт MySQL, по умолчанию `3307`. |
| `SHOP_RABBITMQ_MANAGEMENT_PORT` | Локальный порт панели RabbitMQ, по умолчанию `15672`. Для входа используйте `RABBITMQ_USER` и `RABBITMQ_PASSWORD` из `.env`. |
| `DB_NAME`, `DB_USER` | Имя базы и пользователь приложения, по умолчанию `shop_day5` и `shop`. |
| `ORDER_STORAGE` | Реализация хранения при оформлении заказа. Значение по умолчанию `pdo`, второе допустимое значение `orm`. |
| `RABBITMQ_VHOST` | Виртуальный хост, по умолчанию `/shop`. |
| `RABBITMQ_WORK_QUEUE` | Имя учебной очереди, по умолчанию `shop.receipts`. |

Порты API, MySQL и панели RabbitMQ публикуются на `127.0.0.1`. AMQP и Redis доступны внутри сети Compose как `rabbitmq:5672` и `redis:6379`.

## API

| Метод и путь | Назначение |
| --- | --- |
| `GET /products` | Список активных товаров. Поддерживает `page`, `limit` и фильтр `category` по slug. |
| `GET /products/{sku}` | Карточка активного товара. Для отсутствующего, архивного товара или черновика возвращает `404`. |
| `GET /categories` | Список категорий с именами и slug. |
| `PUT /products/{sku}/price` | Изменение цены администратором. Поле `price` передаётся десятичной строкой. |
| `PUT /products/{sku}/stock` | Изменение остатка администратором. Поле `stock` принимает целое число от нуля. |
| `POST /orders` | Оформление заказа. Принимает `currency` (`BYN` или `USD`), непустой список `items` с полями `sku` и `qty`, а также необязательный `promoCode`. |
| `POST /auth/register`, `POST /auth/login` | Регистрация и вход. Принимают JSON с полями `email` и `password`. |
| `GET /auth/csrf` | Получение CSRF-токена текущей сессии, в том числе гостевой. |
| `GET /auth/me` | Данные авторизованного пользователя и актуальный CSRF-токен. |
| `POST /auth/logout` | Завершение сессии. |

Для JSON-запросов передавайте заголовок `Content-Type: application/json`. Известный путь с неподдерживаемым HTTP-методом возвращает `405` и заголовок `Allow`.

Перед входом вызовите `GET /auth/csrf`. Сохраните cookie сессии и отправьте её вместе с заголовком `X-CSRF-Token` в запросе на вход. После входа используйте обновлённые cookie и токен. Запросы на изменение с cookie сессии требуют токен. Гостевой заказ можно отправить без cookie, как в примере выше. После превышения лимита попыток входа API возвращает `429` с заголовком `Retry-After`.

Цена товара возвращается десятичной строкой `price` с отдельным кодом `currency`. В заказе сохраняется цена, взятая при формировании корзины. Валюта, статус товара и остаток проверяются повторно под транзакционной блокировкой. Например, промокод `WELCOME5` вычитает 5 BYN из суммы заказа в BYN.

## RabbitMQ

Producer отправляет текст через стандартный exchange, используя имя очереди как ключ маршрутизации. Consumer принимает текст, дописывает его в `/tmp/shop-orders.log` и отправляет ACK после полной записи. Оба скрипта объявляют одну и ту же очередь, поэтому их можно запускать в любом порядке. HTTP API сохраняет заказы напрямую в MySQL. Учебные сообщения отправляются вручную из командной строки.

После запуска стека в первом терминале откройте consumer.

```sh
docker compose exec php php scripts/rabbitmq/simple_consumer.php
```

Во втором терминале отправьте сообщение.

```sh
docker compose exec php php scripts/rabbitmq/simple_producer.php 123
```

Когда consumer выведет `Получено: Создан заказ #123`, проверьте файл внутри PHP-контейнера.

```sh
docker compose exec php cat /tmp/shop-orders.log
```

Consumer можно остановить через Ctrl+C. Состояние очереди видно в панели RabbitMQ на `http://127.0.0.1:15672`.

## Структура проекта

| Путь | Содержимое |
| --- | --- |
| [public/index.php](public/index.php), [config/routes.php](config/routes.php) | Точка входа HTTP и маршруты. |
| [src/Domain](src/Domain), [src/Cart](src/Cart), [src/Discount](src/Discount) | Деньги, товары, корзина и скидки. |
| [src/Service](src/Service), [src/Repository](src/Repository), [src/Database](src/Database) | Оформление заказа, авторизация, хранилища и транзакции. |
| [scripts/rabbitmq](scripts/rabbitmq) | Учебные producer и consumer. |
| [sql](sql), [tests](tests) | Миграции, демоданные и тесты. |

Карточка товара кешируется в Redis на 60 секунд. При ошибке Redis приложение читает данные из MySQL. При изменении цены или остатка ключ удаляется, а при заказе это происходит после коммита.

В Compose сессии хранятся в файлах внутри PHP-контейнера. При запуске PHP вручную путь можно задать через `SESSION_SAVE_PATH`. Если HTTPS завершается на reverse proxy, задайте его IP в `TRUSTED_PROXIES` и настройте прокси на перезапись `X-Forwarded-For` и `X-Forwarded-Proto`. Для HTTPS можно принудительно включить флаг `Secure` для cookie через `SESSION_COOKIE_SECURE=1`.

## Проверки

```sh
docker compose exec -T php php vendor/bin/phpunit --do-not-record-test-run-history
docker compose exec -T php composer dump-autoload --optimize --strict-psr
```

CI запускает PHPUnit и HTTP-тесты в режимах `pdo` и `orm`. [GitHub Actions](.github/workflows/ci.yml) Тест `tests/http.php` загружает собственные данные в отдельную пустую базу `shop_test_*` и ждёт адрес API в `TEST_BASE_URL` вида `http://127.0.0.1:8080`.

# Shop API на PHP и Phalcon

Учебный JSON API магазина. Каталог читается через Phalcon ORM. Для записи заказов можно переключаться между PDO и ORM и запускать одни и те же проверки.

## Запуск

Создайте `.env` из образца и задайте разные пароли для MySQL, пользователя приложения и администратора RabbitMQ. Пароли можно сгенерировать командой `openssl rand -hex 24`. Файл `.env` исключён из Git.

```sh
cp -n .env.example .env
# Заполните пустые значения в .env.
docker compose up --build -d --wait
curl http://127.0.0.1:8080/categories
```

Compose ждёт готовности MySQL, применяет миграции и запускает PHP-FPM. Настройки подключения задаются через `DB_NAME`, `DB_USER` и `DB_PASSWORD`. Публикуемые порты задаются через `SHOP_HTTP_PORT` и `SHOP_MYSQL_PORT`. По умолчанию они доступны на локальном интерфейсе.

Для пустой учебной базы можно загрузить демонстрационные товары и категории.

```sh
docker compose exec php php migrate.php --seed
```

Для локального PHP нужны 64-битный PHP ≥ 8.4.1, Phalcon 5.23, PDO MySQL и созданная база. `php migrate.php` обновляет схему и сохраняет записи. Параметры локального подключения берутся из `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` и `DB_PASSWORD`. Команда `php reset.php` удаляет таблицы и пересоздаёт демонстрационные данные. Используйте её в отдельном учебном стеке вместе со своим vhost RabbitMQ.

```sh
php -S 127.0.0.1:8080 -t public public/index.php
```

## Кеш товаров

В Docker PHP подключается к сервису `redis:6379`. Карточки товаров кешируются в JSON на 60 секунд. После записи в MySQL ключ удаляется, а при оформлении заказа удаление выполняется после коммита транзакции. При сбое Redis приложение читает товары из MySQL. Для локального PHP адрес Redis задают `REDIS_HOST` и `REDIS_PORT`, по умолчанию `127.0.0.1:6379`.

```sh
docker compose exec redis redis-cli PING
docker compose exec php php -r 'require "vendor/autoload.php"; $di = new Phalcon\Di\FactoryDefault(); (require "config/services.php")($di); $redis = $di->get("redis"); $redis->set("test", "hello", 60); echo $redis->get("test"), PHP_EOL;'
```

Проверки выводят `PONG` и `hello`.

## Контракт API

| Запрос | Поведение |
| --- | --- |
| `GET /products` | Активные товары. Поддерживает `page`, `limit` и `category`. |
| `GET /products/{sku}` | Активный товар. Черновики и архивные товары возвращают `404`. |
| `GET /categories` | Категории с именем и slug. |
| `PUT /products/{sku}/price` | Изменение цены администратором. JSON принимает строку `price`. |
| `PUT /products/{sku}/stock` | Изменение остатка администратором. JSON принимает целое число `stock`. |
| `POST /orders` | Создание заказа. JSON принимает `currency`, список `items` с полями `sku` и `qty`, а также необязательный `promoCode`. |
| `POST /auth/register`, `POST /auth/login` | Принимают JSON с `email` и `password`. |
| `GET /auth/csrf` | Возвращает `csrfToken` текущей сессии, включая гостевую. |
| `GET /auth/me`, `POST /auth/logout` | Возвращают текущего пользователя и завершают сессию соответственно. |

В запросах с JSON передавайте `Content-Type: application/json`. Известный путь с неподдерживаемым методом отвечает `405` с заголовком `Allow`. Цена товара в списке, карточке и ответе на изменение представлена десятичной строкой `price` и отдельным кодом `currency`. Предельная цена и сумма заказа составляют 42 949 672,95 единицы валюты.

Заказ фиксирует цену, прочитанную при формировании корзины в этом запросе. Под блокировкой повторно проверяются валюта, статус и остаток. Например, `WELCOME5` вычитает 5 BYN из итога BYN-заказа. В `order_items` хранится цена единицы до скидки, в `orders.total_amount` — итог после скидки.

Перед входом вызовите `GET /auth/csrf`. В `POST /auth/login` передайте cookie из этого ответа и токен в заголовке `X-CSRF-Token`. После входа ID сессии и токен меняются. Для изменяющих запросов с активной сессией используйте новый токен из ответа на вход или из `GET /auth/me`. Гость может создать заказ без авторизованной сессии. После пяти попыток входа с одного IP за минутное окно API отвечает `429` и сообщает время до следующего окна через `Retry-After`.

API возвращает JSON с `X-Content-Type-Options: nosniff`. При отображении названий из API в браузере используйте `element.textContent = product.name`.

## Сессии и доверенный прокси

При локальном запуске и в Docker PHP хранит сессии в файлах во временном каталоге. При необходимости задайте путь через `SESSION_SAVE_PATH` в окружении PHP. Текущая конфигурация рассчитана на один экземпляр PHP-FPM.

Если HTTPS завершается на reverse proxy, укажите фактические IP-адреса доверенных прокси в `TRUSTED_PROXIES` через запятую. Прокси должен перезаписывать оба заголовка. Для пограничного Nginx, который сам принимает HTTPS, подходят следующие настройки.

```nginx
proxy_set_header X-Forwarded-For $remote_addr;
proxy_set_header X-Forwarded-Proto $scheme;
```

Приложение принимает от доверенного узла один IP клиента и один протокол. Для прямого запроса используются адрес TCP-подключения и признак HTTPS от веб-сервера. Ограничьте прямой доступ к внутреннему приложению в конфигурации сети. При обслуживании только HTTPS можно дополнительно принудительно выставить `Secure` через `SESSION_COOKIE_SECURE=1`.

## Проверки

```sh
php vendor/bin/phpunit --do-not-record-test-run-history
composer dump-autoload --optimize --strict-psr
```

Сквозной тест `php tests/http.php` принимает `TEST_BASE_URL` с адресом вида `http://127.0.0.1:8080` и параметры подключения к отдельной пустой базе `shop_test_*`. Тест загружает свои данные и оставляет их для диагностики. Запустите сервер с `ORDER_STORAGE=pdo` для PDO или с `ORDER_STORAGE=orm` для ORM. CI проверяет оба режима через Nginx, PHP-FPM и MySQL.

## Упражнение на ссылки и память

Создайте большой массив и присвойте его второй переменной. Зафиксируйте `memory_get_usage()` до и после первого изменения копии и проверьте исходный элемент. Повторите с присваиванием через `&` и сравните, какая переменная видит изменение. В магазине этими же проверками удобно объяснить, почему корзина сохраняет объект `Money` позиции сразу, до изменения объекта товара.

## Чеки и RabbitMQ

`POST /orders` сохраняет заказ, позиции, остатки и запись в `order_outbox` в одной транзакции MySQL. Это работает при `ORDER_STORAGE=pdo` и `ORDER_STORAGE=orm`. Сервис `outbox` забирает неопубликованные записи с помощью `FOR UPDATE SKIP LOCKED` и заполняет `published_at` после подтверждения RabbitMQ. Публикация использует `delivery_mode=2` и флаг `mandatory`. NACK, возврат сообщения без маршрута, тайм-аут и потеря подключения оставляют запись для повторной отправки.

Сообщение имеет поля `messageId` (32 шестнадцатеричных символа), `type` (`order.receipt.generate`), `orderId` (целое число), `occurredAt` (UTC, `YYYY-MM-DDTHH:MM:SSZ`) и `version` (1). Старые сообщения с полем `attempt` тоже обрабатываются.

| Маршрут | Назначение |
| --- | --- |
| `shop.receipts` | Задачи на создание чека |
| `shop.failed` | Ошибки, доступные для ручного повтора |

Приложение публикует через стандартный exchange RabbitMQ, используя имя очереди. Обе очереди имеют тип durable quorum. Exchange `shop.dlx` нужен брокеру для переноса в `shop.failed` задач, которые превысили лимит повторных доставок, например после нескольких аварийных остановок worker. Docker сохраняет данные RabbitMQ в `rabbitmq-data`. [Стандартный exchange](https://www.rabbitmq.com/docs/exchanges#default-exchange) · [Quorum queues](https://www.rabbitmq.com/docs/4.2/quorum-queues#dead-lettering)

Worker сохраняет учебный чек в `order_receipts`. JSON содержит валюту, позиции, цену и сумму каждой позиции, скидку и итог. Денежные суммы хранятся в минимальных единицах валюты. Worker отправляет ACK после коммита или после проверки, что чек уже существует. При повторной доставке, включая сбой после коммита чека или после confirm до обновления outbox, первичный ключ `order_receipts.order_id` и блокировка заказа защищают от создания второго чека. Для `SIGTERM` и `SIGINT` worker заканчивает текущую обработку и закрывает AMQP. После аварийной остановки RabbitMQ повторно доставляет неподтверждённые сообщения.

При ошибке обработки, включая временную недоступность MySQL, worker публикует сообщение в `shop.failed` с заголовками `failure-type` и `failure-detail` и отправляет ACK исходной доставки после подтверждения публикации. После устранения причины запустите задачу повторно через `replay.php`.

### Настройки RabbitMQ

| Переменные | Значения по умолчанию |
| --- | --- |
| `RABBITMQ_HOST`, `RABBITMQ_PORT`, `RABBITMQ_VHOST` | `rabbitmq` в Compose или `127.0.0.1` вне Compose, `5672`, `/shop` |
| `RABBITMQ_USER`, `RABBITMQ_PASSWORD` | Учётная запись приложения из `.env` |
| `RABBITMQ_ADMIN_USER`, `RABBITMQ_ADMIN_PASSWORD` | Отдельная учётная запись для настройки и диагностики |
| `RABBITMQ_WORK_QUEUE`, `RABBITMQ_FAILED_QUEUE` | `shop.receipts`, `shop.failed` |
| `RABBITMQ_DLX`, `RABBITMQ_ROUTING_KEY` | `shop.dlx`, `order.receipt`. Exchange и ключ для переноса сообщений брокером |
| `RABBITMQ_PREFETCH` | `1` |
| `RABBITMQ_MANAGEMENT_URL`, `SHOP_RABBITMQ_MANAGEMENT_PORT` | Внутренний HTTP endpoint брокера на порту `15672`, локальный порт интерфейса `15672` |

При запуске `rabbitmq-setup` создаёт vhost, пользователя приложения, права и очереди. Пользователь приложения читает рабочую очередь и DLQ и публикует через стандартный exchange в vhost магазина. AMQP доступен внутри сети Compose, а Management UI доступен с локального интерфейса. Повторный запуск команды с теми же настройками безопасен.

```sh
docker compose run --rm rabbitmq-setup
docker compose up -d --wait
```

При обновлении сохраните тома, действующие учётные данные, имена очередей и настройки `RABBITMQ_DLX` и `RABBITMQ_ROUTING_KEY`. Остановите старые `worker` и `outbox` командой `docker compose stop worker outbox`, затем выполните команды выше для обновления прав и запуска новых процессов. Сообщения из старой `shop.retry` вернутся в рабочую очередь по прежним привязкам после истечения TTL. Старую очередь и exchange `shop.tasks` можно удалить вручную после опустошения `shop.retry`. Если задачи остались в отдельном vhost `/`, обработайте их там или перенесите в `/shop` с преобразованием в формат версии 1.

### Диагностика и ручной повтор

```sh
docker compose ps
docker compose run --rm rabbitmq-setup php scripts/rabbitmq/status.php
docker compose logs -f worker outbox
docker compose exec php php scripts/rabbitmq/producer.php ORDER_ID
docker compose exec php php scripts/rabbitmq/replay.php MESSAGE_ID
docker compose exec php php scripts/rabbitmq/replay.php MESSAGE_ID CORRECTED_ORDER_ID
```

`producer.php` публикует тестовое сообщение для существующего заказа. Для `replay.php` возьмите ID из события `worker.dlq` или Management UI. Команда проверяет ID первого сообщения DLQ и наличие позиций заказа, затем возвращает задачу в рабочую очередь. Исходное сообщение удаляется из DLQ после confirm. Если нужно исправить повреждённое тело или неверный номер заказа, передайте `CORRECTED_ORDER_ID`.

Контролируйте Ready и Unacked рабочей очереди, число сообщений в DLQ и события `worker.error`, `worker.dlq`, `broker.publish_failed` и `outbox.error`. Логи содержат идентификаторы и коды ошибок. Число и возраст неопубликованных записей можно проверить в MySQL.

```sh
docker compose exec mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT COUNT(*) AS pending, MIN(created_at) AS oldest FROM order_outbox WHERE published_at IS NULL"'
```

### Интеграционные проверки

CI запускает проверки API и RabbitMQ для PDO и ORM. Для ручного прогона используйте отдельный **пустой** стек с уникальным именем проекта и локальными портами. Установите `DB_NAME=shop_test_local`, `RABBITMQ_VHOST=/shop_test_local`, `RABBITMQ_PREFETCH=1` и отдельные пароли в тестовом env-файле. После создания стека загрузите демонстрационные товары командой `php migrate.php --seed` внутри PHP-контейнера или выполните `tests/http.php`, который сам загружает их в пустую БД.

```sh
docker compose --env-file .env.test -p shop-tests up --build -d --wait
docker compose --env-file .env.test -p shop-tests exec php php migrate.php --seed
TEST_BASE_URL=http://127.0.0.1:18080 bash tests/rabbitmq-stack.sh --env-file .env.test -p shop-tests
```

Задайте `SHOP_HTTP_PORT=18080` в `.env.test` для этого примера. Скрипт проверяет повторную настройку топологии, confirm и возврат немаршрутизированного сообщения, TTL, DLQ, ручной повтор, два consumer, дубли, отказ MySQL, SIGTERM/SIGKILL и восстановление из постоянного тома RabbitMQ после пересоздания контейнера. Он останавливает сервисы тестового проекта в ходе проверки.

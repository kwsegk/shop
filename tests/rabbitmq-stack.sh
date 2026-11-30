#!/usr/bin/env bash
set -euo pipefail

: "${TEST_BASE_URL:?Set TEST_BASE_URL to the address of the dedicated test stack}"
[[ "$TEST_BASE_URL" =~ ^http://127\.0\.0\.1:[0-9]+$ ]]
compose_args=("$@")

dc() {
    docker compose "${compose_args[@]}" "$@"
}

app() {
    dc exec -T php php tests/rabbitmq.php "$@"
}

broker_test() {
    dc run --rm --no-deps rabbitmq-setup php tests/rabbitmq.php "$@"
}

await() {
    local deadline=$((SECONDS + 40))
    until "$@" >/dev/null 2>&1; do
        if ((SECONDS >= deadline)); then
            "$@"
            return
        fi
        sleep 0.2
    done
}

make_order() {
    curl --fail --silent --show-error "$TEST_BASE_URL/orders" \
        -H 'Content-Type: application/json' \
        --data '{"currency":"BYN","items":[{"sku":"MUG-01","qty":1}]}' |
        php -r '$order = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR); echo $order["id"];'
}

worker_log() {
    dc logs --no-color worker | grep -E "$1" >/dev/null
}

app verify-environment
dc stop worker outbox
dc run --rm --no-deps rabbitmq-setup
dc run --rm --no-deps rabbitmq-setup
broker_test queues
broker_test routes

echo 'Checking committed orders, multiple workers, and duplicate receipts'
dc up -d --wait --scale worker=2 worker outbox
order=$(make_order)
await app outbox "$order" published
await app receipt "$order"

first_order=$(app fixture)
second_order=$(app fixture)
dc exec -T php php tests/rabbitmq.php lock "$first_order" &
locker=$!
await dc exec -T php test -f "/tmp/shop-test-lock-$first_order"
first_task=$(app send-one "$first_order" | tail -n 1)
await worker_log '"event":"worker.received","messageId":"'"$first_task"'"'
second_task=$(app send-one "$second_order" | tail -n 1)
await app receipt "$second_order"
first_worker=$(dc logs --no-color worker | awk -v id="$first_task" '/worker.received/ && index($0,id) && !found { print $1; found=1 }')
second_worker=$(dc logs --no-color worker | awk -v id="$second_task" '/worker.received/ && index($0,id) && !found { print $1; found=1 }')
[[ -n "$first_worker" && -n "$second_worker" && "$first_worker" != "$second_worker" ]]
dc exec -T php rm "/tmp/shop-test-lock-$first_order"
wait "$locker"
await app receipt "$first_order"
duplicate=$(app send "$first_order" | tail -n 1)
await worker_log '"event":"worker.ack","messageId":"'"$duplicate"'".*"receiptCreated":false'

echo 'Checking malformed messages, MySQL outage, and manual replay'
invalid_task=$(app invalid | tail -n 1)
app assert-failed "$invalid_task" invalid_message '^invalid_json$'
dc exec -T php php scripts/rabbitmq/replay.php "$invalid_task" "$first_order"
await worker_log '"event":"worker.ack","messageId":"'"$invalid_task"'".*"receiptCreated":false'
failed_order=$(app fixture)
dc stop mysql
failed_task=$(app send-one "$failed_order" | tail -n 1)
app assert-failed "$failed_task" temporary '^(sqlstate_HY000_|database_)2002$'
dc up -d --wait mysql
dc exec -T php php scripts/rabbitmq/replay.php "$failed_task"
await app receipt "$failed_order"

echo 'Checking SIGTERM finishes in-flight work and SIGKILL triggers redelivery'
dc up -d --wait --scale worker=1 worker
order=$(app fixture)
dc exec -T php php tests/rabbitmq.php lock "$order" &
locker=$!
await dc exec -T php test -f "/tmp/shop-test-lock-$order"
task=$(app send-one "$order" | tail -n 1)
await worker_log '"event":"worker.received","messageId":"'"$task"'"'
(sleep 0.4; dc exec -T php rm "/tmp/shop-test-lock-$order") &
release=$!
dc stop worker
wait "$locker" "$release"
app receipt "$order"
worker_log '"event":"worker.ack","messageId":"'"$task"'".*"receiptCreated":true'
worker_log '"event":"worker.stopped"'
dc up -d --wait worker

order=$(app fixture)
dc exec -T php php tests/rabbitmq.php lock "$order" &
locker=$!
await dc exec -T php test -f "/tmp/shop-test-lock-$order"
task=$(app send-one "$order" | tail -n 1)
await worker_log '"event":"worker.received","messageId":"'"$task"'","redelivered":false'
dc kill -s SIGKILL worker
dc exec -T php rm "/tmp/shop-test-lock-$order"
wait "$locker"
dc up -d --wait worker
await worker_log '"event":"worker.received","messageId":"'"$task"'","redelivered":true'
await app receipt "$order"

echo 'Checking broker volume persistence and outbox recovery after broker downtime'
dc stop worker
saved_order=$(app fixture)
app send-one "$saved_order"
dc stop rabbitmq
pending_order=$(make_order)
app outbox "$pending_order" pending
dc up -d --no-deps --force-recreate --wait rabbitmq
dc up -d --wait worker outbox
await app outbox "$pending_order" published
await app receipt "$pending_order"
await app receipt "$saved_order"

echo 'RabbitMQ stack integration tests passed.'

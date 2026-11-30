CREATE TABLE IF NOT EXISTS order_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    order_id INT UNSIGNED NOT NULL,
    payload JSON NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    published_at DATETIME(6) NULL,
    UNIQUE KEY uq_outbox_message (message_id),
    UNIQUE KEY uq_outbox_order (order_id),
    KEY idx_outbox_pending (published_at, id),
    FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_receipts (
    order_id INT UNSIGNED PRIMARY KEY,
    message_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    document JSON NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

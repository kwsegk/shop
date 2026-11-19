DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS products;

CREATE TABLE products (
                          id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                          sku          VARCHAR(32)  NOT NULL,
                          name         VARCHAR(255) NOT NULL,
                          price_amount INT UNSIGNED NOT NULL,
                          currency     CHAR(3)      NOT NULL,
                          stock        INT UNSIGNED NOT NULL DEFAULT 0,
                          status       VARCHAR(16)  NOT NULL DEFAULT 'draft',
                          UNIQUE KEY uq_products_sku (sku)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
                        id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        total_amount INT UNSIGNED NOT NULL,
                        currency     CHAR(3)      NOT NULL,
                        created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
                             order_id     INT UNSIGNED NOT NULL,
                             product_id   INT UNSIGNED NOT NULL,
                             sku          VARCHAR(32)  NOT NULL,
                             qty          INT UNSIGNED NOT NULL,
                             price_amount INT UNSIGNED NOT NULL,
                             PRIMARY KEY (order_id, product_id),
                             FOREIGN KEY (order_id)   REFERENCES orders (id),
                             FOREIGN KEY (product_id) REFERENCES products (id)
);
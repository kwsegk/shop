ALTER TABLE products
    ADD COLUMN category_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id);

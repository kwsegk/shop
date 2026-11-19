CREATE TABLE categories (
                            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                            name VARCHAR(100) NOT NULL,
                            slug VARCHAR(100) NOT NULL,
                            UNIQUE KEY uq_categories_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE products
    ADD COLUMN category_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_products_category
        FOREIGN KEY (category_id)
        REFERENCES categories(id);

INSERT INTO categories (name, slug) VALUES
                                        ('Посуда', 'dishes'),
                                        ('Одежда', 'clothes'),
                                        ('Канцелярия', 'stationery');

UPDATE products
SET category_id = (
    SELECT id FROM categories WHERE slug = 'dishes'
)
WHERE sku = 'MUG-01';

UPDATE products
SET category_id = (
    SELECT id FROM categories WHERE slug = 'clothes'
)
WHERE sku IN ('TEE-01', 'CAP-01');

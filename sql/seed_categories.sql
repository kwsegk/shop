INSERT INTO categories (name, slug) VALUES
    ('Посуда', 'dishes'),
    ('Одежда', 'clothes'),
    ('Канцелярия', 'stationery');

UPDATE products SET category_id = (SELECT id FROM categories WHERE slug = 'dishes')
WHERE sku = 'MUG-01';

UPDATE products SET category_id = (SELECT id FROM categories WHERE slug = 'clothes')
WHERE sku IN ('TEE-01', 'CAP-01');

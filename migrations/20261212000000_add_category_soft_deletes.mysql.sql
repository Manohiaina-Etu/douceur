ALTER TABLE categories ADD COLUMN deleted_at DATETIME NULL;
CREATE INDEX idx_customers_deleted_at ON customers (deleted_at);
CREATE INDEX idx_categories_deleted_at ON categories (deleted_at);
CREATE INDEX idx_products_deleted_at ON products (deleted_at);

PRAGMA foreign_keys = OFF;

ALTER TABLE orders RENAME TO orders_status_migration_old;

CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    order_type TEXT NOT NULL CHECK (order_type IN ('boutique', 'commande_speciale')),
    status TEXT NOT NULL CHECK (status IN ('draft', 'en_attente', 'en_preparation', 'prete', 'livree', 'annulee')),
    pickup_date TEXT NOT NULL,
    total_amount REAL NOT NULL DEFAULT 0 CHECK (total_amount >= 0),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
);

INSERT INTO orders (
    id, customer_id, user_id, order_type, status, pickup_date, total_amount, notes, created_at
)
SELECT
    id, customer_id, user_id, order_type, status, pickup_date, total_amount, notes, created_at
FROM orders_status_migration_old;

DROP TABLE orders_status_migration_old;

ALTER TABLE order_lines RENAME TO order_lines_status_migration_old;

CREATE TABLE IF NOT EXISTS order_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL CHECK (quantity > 0),
    unit_price REAL NOT NULL CHECK (unit_price >= 0),
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
);

INSERT INTO order_lines (id, order_id, product_id, quantity, unit_price)
SELECT id, order_id, product_id, quantity, unit_price
FROM order_lines_status_migration_old;

DROP TABLE order_lines_status_migration_old;

CREATE TABLE IF NOT EXISTS orders_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    old_status TEXT NULL,
    new_status TEXT NOT NULL,
    user_id INTEGER,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (old_status IS NULL OR old_status IN ('draft', 'en_attente', 'en_preparation', 'prete', 'livree', 'annulee')),
    CHECK (new_status IN ('draft', 'en_attente', 'en_preparation', 'prete', 'livree', 'annulee')),
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_orders_status_history_order_id_created_at
ON orders_status_history(order_id, created_at, id);

PRAGMA foreign_keys = ON;

PRAGMA defer_foreign_keys = ON;

CREATE TABLE orders_new (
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

CREATE TABLE order_lines_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL CHECK (quantity > 0),
    unit_price REAL NOT NULL CHECK (unit_price >= 0),
    FOREIGN KEY (order_id) REFERENCES orders_new(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
);

INSERT INTO orders_new (id, customer_id, user_id, order_type, status, pickup_date, total_amount, notes, created_at)
SELECT id, customer_id, user_id, order_type, status, pickup_date, total_amount, notes, created_at FROM orders;

INSERT INTO order_lines_new (id, order_id, product_id, quantity, unit_price)
SELECT id, order_id, product_id, quantity, unit_price FROM order_lines;

DROP TABLE order_lines;
DROP TABLE orders;
ALTER TABLE orders_new RENAME TO orders;
ALTER TABLE order_lines_new RENAME TO order_lines;

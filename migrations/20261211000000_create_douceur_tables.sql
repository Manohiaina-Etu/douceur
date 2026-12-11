CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('visitor', 'user', 'manager', 'admin')),
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    phone TEXT,
    email TEXT,
    notes TEXT,
    deleted_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    description TEXT
);

CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    unit_price REAL NOT NULL CHECK (unit_price >= 0),
    stock_qty INTEGER NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
    is_available INTEGER NOT NULL DEFAULT 1 CHECK (is_available IN (0, 1)),
    deleted_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    order_type TEXT NOT NULL CHECK (order_type IN ('boutique', 'commande_speciale')),
    status TEXT NOT NULL CHECK (status IN ('en_attente', 'en_preparation', 'prete', 'livree', 'annulee')),
    pickup_date TEXT NOT NULL,
    total_amount REAL NOT NULL DEFAULT 0 CHECK (total_amount >= 0),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS order_lines (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    quantity INTEGER NOT NULL CHECK (quantity > 0),
    unit_price REAL NOT NULL CHECK (unit_price >= 0),
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    action TEXT NOT NULL,
    entity_type TEXT NOT NULL,
    entity_id INTEGER,
    details TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

INSERT OR IGNORE INTO users (id, full_name, email, password_hash, role, is_active) VALUES
(1, 'Admin Douceur', 'admin@douceur.local', '$2y$10$Dk9ujiaJrUE/0Y2fRghao.w4UPq8lg0c8V2rJgreAych1tkmd4KKC', 'admin', 1),
(2, 'Chef Pâtissier', 'gestionnaire@douceur.local', '$2y$10$0Q0so82/KNbbfaXHrxqRbOx5/ebtyMFQoW0IObeJ2OUtHQpSIzB2C', 'manager', 1),
(3, 'Employé Vente', 'vente@douceur.local', '$2y$10$Q1hNFVbrdAGUEVFXn32gU.Xs2oY26z1N2LArnKjbhDji3TntnJN5C', 'user', 1);

INSERT OR IGNORE INTO customers (id, full_name, phone, email, notes) VALUES
(1, 'Passage Boutique', NULL, NULL, 'Client générique pour ventes directes au comptoir'),
(2, 'Ravo Rakoto', '034 12 345 67', 'ravo.rakoto@example.local', 'Commande souvent des tartes aux fruits le week-end'),
(3, 'Miora Andria', '032 98 765 43', 'miora.andria@example.local', 'Évite les fruits à coque si précisé'),
(4, 'Hery Razafy', '033 45 678 90', NULL, 'Commandes d''anniversaire et viennoiseries matinales');

INSERT OR IGNORE INTO categories (id, name, description) VALUES
(1, 'Viennoiseries', 'Croissants, pains au chocolat, brioches du matin'),
(2, 'Pâtisseries individuelles', 'Éclairs, tartelettes, choux à la crème'),
(3, 'Gâteaux & Entremets', 'Gâteaux sur commande, entremets à partager'),
(4, 'Boissons', 'Cafés, thés, jus frais en accompagnement');

INSERT OR IGNORE INTO products (id, category_id, name, unit_price, stock_qty, is_available) VALUES
(1, 1, 'Croissant au beurre', 2500, 35, 1),
(2, 1, 'Pain au chocolat', 3000, 28, 1),
(3, 2, 'Éclair au chocolat', 4500, 16, 1),
(4, 2, 'Tartelette aux fraises', 5500, 12, 1),
(5, 3, 'Gâteau chocolat-framboise (6 parts)', 38000, 5, 1),
(6, 4, 'Café allongé', 3500, 100, 1);

INSERT OR IGNORE INTO orders (id, customer_id, user_id, order_type, status, pickup_date, total_amount, notes) VALUES
(1, 1, 3, 'boutique', 'livree', '2026-12-08 08:30', 8500, 'Achat au comptoir'),
(2, 2, 3, 'commande_speciale', 'en_preparation', '2026-12-08 16:00', 49000, 'Préparer avec message joyeux anniversaire'),
(3, 4, 2, 'commande_speciale', 'en_attente', '2026-12-09 07:30', 27500, 'Livraison matinale avant ouverture');

INSERT OR IGNORE INTO order_lines (id, order_id, product_id, quantity, unit_price) VALUES
(1, 1, 1, 2, 2500),
(2, 1, 6, 1, 3500),
(3, 2, 5, 1, 38000),
(4, 2, 4, 2, 5500),
(5, 3, 1, 5, 2500),
(6, 3, 2, 5, 3000);

INSERT OR IGNORE INTO audit_logs (id, user_id, action, entity_type, entity_id, details) VALUES
(1, 2, 'CREATE', 'order', 3, 'Création d''une commande spéciale matinale');

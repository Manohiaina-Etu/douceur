CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT chk_users_role CHECK (role IN ('visitor', 'user', 'manager', 'admin')),
    CONSTRAINT chk_users_is_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(255) NOT NULL,
    phone VARCHAR(50) NULL,
    email VARCHAR(255) NULL,
    notes TEXT NULL,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL UNIQUE,
    description TEXT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    stock_qty INT UNSIGNED NOT NULL DEFAULT 0,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    deleted_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    CONSTRAINT chk_products_is_available CHECK (is_available IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    order_type VARCHAR(30) NOT NULL,
    status VARCHAR(30) NOT NULL,
    pickup_date DATETIME NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_orders_type CHECK (order_type IN ('boutique', 'commande_speciale')),
    CONSTRAINT chk_orders_status CHECK (status IN ('en_attente', 'en_preparation', 'prete', 'livree', 'annulee'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_lines (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(12,2) NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_order_lines_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_order_lines_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT chk_order_lines_quantity CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id INT UNSIGNED NULL,
    details TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO users (id, full_name, email, password_hash, role, is_active) VALUES
(1, 'Admin Douceur', 'admin@douceur.local', '$2y$10$Dk9ujiaJrUE/0Y2fRghao.w4UPq8lg0c8V2rJgreAych1tkmd4KKC', 'admin', 1),
(2, 'Chef Pâtissier', 'gestionnaire@douceur.local', '$2y$10$0Q0so82/KNbbfaXHrxqRbOx5/ebtyMFQoW0IObeJ2OUtHQpSIzB2C', 'manager', 1),
(3, 'Employé Vente', 'vente@douceur.local', '$2y$10$Q1hNFVbrdAGUEVFXn32gU.Xs2oY26z1N2LArnKjbhDji3TntnJN5C', 'user', 1);

INSERT IGNORE INTO customers (id, full_name, phone, email, notes) VALUES
(1, 'Passage Boutique', NULL, NULL, 'Client générique pour ventes directes au comptoir'),
(2, 'Ravo Rakoto', '034 12 345 67', 'ravo.rakoto@example.local', 'Commande souvent des tartes aux fruits le week-end'),
(3, 'Miora Andria', '032 98 765 43', 'miora.andria@example.local', 'Évite les fruits à coque si précisé'),
(4, 'Hery Razafy', '033 45 678 90', NULL, 'Commandes d''anniversaire et viennoiseries matinales');

INSERT IGNORE INTO categories (id, name, description) VALUES
(1, 'Viennoiseries', 'Croissants, pains au chocolat, brioches du matin'),
(2, 'Pâtisseries individuelles', 'Éclairs, tartelettes, choux à la crème'),
(3, 'Gâteaux & Entremets', 'Gâteaux sur commande, entremets à partager'),
(4, 'Boissons', 'Cafés, thés, jus frais en accompagnement');

INSERT IGNORE INTO products (id, category_id, name, unit_price, stock_qty, is_available) VALUES
(1, 1, 'Croissant au beurre', 2500, 35, 1),
(2, 1, 'Pain au chocolat', 3000, 28, 1),
(3, 2, 'Éclair au chocolat', 4500, 16, 1),
(4, 2, 'Tartelette aux fraises', 5500, 12, 1),
(5, 3, 'Gâteau chocolat-framboise (6 parts)', 38000, 5, 1),
(6, 4, 'Café allongé', 3500, 100, 1);

INSERT IGNORE INTO orders (id, customer_id, user_id, order_type, status, pickup_date, total_amount, notes) VALUES
(1, 1, 3, 'boutique', 'livree', '2026-12-08 08:30', 8500, 'Achat au comptoir'),
(2, 2, 3, 'commande_speciale', 'en_preparation', '2026-12-08 16:00', 49000, 'Préparer avec message joyeux anniversaire'),
(3, 4, 2, 'commande_speciale', 'en_attente', '2026-12-09 07:30', 27500, 'Livraison matinale avant ouverture');

INSERT IGNORE INTO order_lines (id, order_id, product_id, quantity, unit_price) VALUES
(1, 1, 1, 2, 2500),
(2, 1, 6, 1, 3500),
(3, 2, 5, 1, 38000),
(4, 2, 4, 2, 5500),
(5, 3, 1, 5, 2500),
(6, 3, 2, 5, 3000);

INSERT IGNORE INTO audit_logs (id, user_id, action, entity_type, entity_id, details) VALUES
(1, 2, 'CREATE', 'order', 3, 'Création d''une commande spéciale matinale');
